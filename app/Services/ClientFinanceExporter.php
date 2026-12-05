<?php

namespace App\Services;

use App\Models\ClientPaymentTerm;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports permission-scoped client billing & payment records to RFC-4180 UTF-8 CSV
 * with OWASP formula-injection sanitization, chunked streaming, Sandbox separation, and audit logging.
 */
class ClientFinanceExporter
{
    public const MODE_PRODUCTION_MANUAL = 'production_manual';

    public const MODE_ALL = 'all';

    public function __construct(private SiteSettings $settings) {}

    /**
     * Neutralizes spreadsheet formula injection (OWASP CSV Injection) on arbitrary text cells.
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = str_replace("\0", '', (string) $value);
        if ($text === '') {
            return '';
        }

        $trimmedLeading = ltrim($text, " \x0B");
        $first = $trimmedLeading[0] ?? '';

        if (
            in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)
            || in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)
        ) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function buildQuery(User $actor, array $filters = []): Builder
    {
        abort_unless(Gate::forUser($actor)->allows('viewAny', ClientPaymentTerm::class), 403);

        $zone = (string) $this->settings->get('timezone', 'Asia/Jakarta');

        $query = ClientPaymentTerm::query()
            ->forInternalUser($actor)
            ->with([
                'status',
                'paymentGateway',
                'project.buyerProfile.user',
                'transactions',
            ])
            ->orderByDesc('issued_at')
            ->orderBy('invoice_number');

        $statusGroup = (string) ($filters['status_group'] ?? 'all');
        match ($statusGroup) {
            'paid' => $query->whereHas('status', fn (Builder $s) => $s->where('code', 'paid')),
            'unpaid_overdue' => $query->whereHas('status', fn (Builder $s) => $s->whereIn('code', ['unpaid', 'overdue', 'rejected'])),
            'pending_verification' => $query->whereHas('status', fn (Builder $s) => $s->where('code', 'pending_verification')),
            'refunded' => $query->whereHas('status', fn (Builder $s) => $s->where('code', 'refunded')),
            default => null,
        };

        $paymentMode = (string) ($filters['payment_mode'] ?? self::MODE_PRODUCTION_MANUAL);
        match ($paymentMode) {
            self::MODE_PRODUCTION_MANUAL => $query->where(function (Builder $q): void {
                $q->whereNull('paid_mode')
                    ->orWhereIn('paid_mode', [
                        ClientPaymentTerm::PAID_MODE_PRODUCTION,
                        ClientPaymentTerm::PAID_MODE_MANUAL,
                    ]);
            }),
            ClientPaymentTerm::PAID_MODE_PRODUCTION => $query->where('paid_mode', ClientPaymentTerm::PAID_MODE_PRODUCTION),
            ClientPaymentTerm::PAID_MODE_MANUAL => $query->where('paid_mode', ClientPaymentTerm::PAID_MODE_MANUAL),
            ClientPaymentTerm::PAID_MODE_SANDBOX => $query->where(function (Builder $q): void {
                $q->where('paid_mode', ClientPaymentTerm::PAID_MODE_SANDBOX)
                    ->orWhereHas('transactions', fn (Builder $t) => $t->where('mode', PaymentGateway::MODE_SANDBOX));
            }),
            default => null,
        };

        if (filled($filters['date_from'] ?? null)) {
            $fromUtc = Carbon::parse((string) $filters['date_from'], $zone)->startOfDay()->utc();
            $query->where('issued_at', '>=', $fromUtc);
        }

        if (filled($filters['date_until'] ?? null)) {
            $untilUtc = Carbon::parse((string) $filters['date_until'], $zone)->endOfDay()->utc();
            $query->where('issued_at', '<=', $untilUtc);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportCsv(User $actor, array $filters = []): StreamedResponse
    {
        $query = $this->buildQuery($actor, $filters);
        $zone = (string) $this->settings->get('timezone', 'Asia/Jakarta');
        $rowCount = (clone $query)->count();
        $statusGroup = (string) ($filters['status_group'] ?? 'all');
        $paymentMode = (string) ($filters['payment_mode'] ?? self::MODE_PRODUCTION_MANUAL);

        activity('gavreka')
            ->causedBy($actor)
            ->event('finance_report_exported')
            ->withProperties([
                'actor_name' => $actor->name,
                'attributes' => [
                    'format' => 'csv',
                    'status_group' => $statusGroup,
                    'payment_mode' => $paymentMode,
                    'date_from' => filled($filters['date_from'] ?? null) ? (string) $filters['date_from'] : null,
                    'date_until' => filled($filters['date_until'] ?? null) ? (string) $filters['date_until'] : null,
                    'row_count' => $rowCount,
                ],
            ])
            ->log('finance_report_exported');

        $filename = 'gavreka-finance-'.now($zone)->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query, $zone): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for clean spreadsheet encoding across Excel / LibreOffice / Google Sheets.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                __('client.invoice_number'),
                __('client.receipt_number'),
                __('client.project_code'),
                __('client.project_title'),
                __('client.buyer_label'),
                __('client.term_title'),
                __('admin.status'),
                __('client.payment_mode_label'),
                __('client.payment_gateway_label'),
                __('client.currency_label'),
                __('client.term_amount'),
                __('client.export_col_formatted_amount'),
                __('client.tax_mode'),
                __('client.tax_percent'),
                __('client.issued_at'),
                __('client.due_date'),
                __('client.paid_at'),
                __('client.refund_reason'),
            ]);

            $query->chunk(200, function ($terms) use ($handle, $zone): void {
                /** @var ClientPaymentTerm $term */
                foreach ($terms as $term) {
                    $project = $term->project;
                    $buyerLabel = $project?->buyerProfile?->display_name ?? '';
                    $currency = Money::normalizeCurrency($term->currency);
                    $amount = (int) $term->amount;
                    $taxMode = $project ? Money::normalizeTaxMode($project->tax_mode) : Money::TAX_MODE_EXCLUDE;
                    $taxPercent = $project ? number_format((float) ($project->tax_percent ?? 0), 2, '.', '') : '0.00';

                    fputcsv($handle, [
                        self::sanitizeCsvCell($term->invoice_number),
                        self::sanitizeCsvCell($term->receipt_number ?? ''),
                        self::sanitizeCsvCell($project?->code ?? ''),
                        self::sanitizeCsvCell($project?->title ?? ''),
                        self::sanitizeCsvCell($buyerLabel),
                        self::sanitizeCsvCell($term->title),
                        self::sanitizeCsvCell($term->status?->label ?? $term->statusCode()),
                        self::sanitizeCsvCell($term->paid_mode ? __('client.paid_mode_'.$term->paid_mode) : ''),
                        self::sanitizeCsvCell($term->paymentGateway?->label ?? ''),
                        $currency,
                        (string) $amount,
                        self::sanitizeCsvCell(Money::format($amount, $currency)),
                        self::sanitizeCsvCell(__('client.tax_mode_'.$taxMode)),
                        $taxPercent,
                        $term->issued_at?->timezone($zone)->format('Y-m-d H:i:s') ?? '',
                        $term->due_date?->format('Y-m-d') ?? '',
                        $term->paid_at?->timezone($zone)->format('Y-m-d H:i:s') ?? '',
                        self::sanitizeCsvCell($term->refund_reason ?? ''),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }
}
