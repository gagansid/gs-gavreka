<?php

namespace App\Http\Controllers;

use App\Filament\Shared\Theme;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\LegalPages;
use App\Support\Locales;
use App\Support\Money;
use App\Support\PrintableDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Renders clean, print-ready bilingual HTML Invoices & Receipts (K12: @media print, no heavy PDF dependency).
 * Enforces strict anti-IDOR (404 for unauthorized buyers) and K4 financial segregation (403 for Developers).
 */
class PaymentDocumentController extends Controller
{
    public function invoice(Request $request, string $term): Response
    {
        return $this->renderDocument($request, $term, 'invoice');
    }

    public function receipt(Request $request, string $term): Response
    {
        return $this->renderDocument($request, $term, 'receipt');
    }

    private function renderDocument(Request $request, string $termId, string $type): Response
    {
        $user = $request->user();
        $isBuyerSurface = $request->routeIs('client.payments.*');

        $term = ClientPaymentTerm::query()
            ->with([
                'status',
                'project.buyerProfile.user',
                'project.items',
                'project.addendums',
                'project.paymentTerms.status',
                'milestone',
                'paymentGateway',
                'verifier',
                'transactions.gateway',
                'submissions.gateway',
            ])
            ->find($termId);

        if (! $term instanceof ClientPaymentTerm || ! $term->project) {
            abort(404);
        }

        if ($isBuyerSurface) {
            if (! $user instanceof User || ! Gate::forUser($user)->allows('accessAsBuyer', $term)) {
                abort(404);
            }
        } else {
            if (! $user instanceof User || ! $user->is_active || $user->trashed() || ! $user->can('dashboard.access')) {
                abort(403);
            }
            if (! Gate::forUser($user)->allows('view', $term)) {
                abort(403);
            }
        }

        if ($type === 'receipt' && (! in_array($term->statusCode(), ['paid', 'refunded'], true) || blank($term->receipt_number))) {
            abort(404);
        }

        $requestedLang = strtolower(trim((string) $request->query('lang', '')));
        $locale = Locales::supports($requestedLang)
            ? $requestedLang
            : (Locales::supports($user->locale ?? null) ? (string) $user->locale : app()->getLocale());

        app()->setLocale($locale);

        $settings = app(SiteSettings::class);
        $zone = (string) $settings->get('timezone', 'Asia/Jakarta');
        $dateFormat = (string) $settings->get('date_format', 'd M Y');
        $dateTimeFormat = $dateFormat.' '.(string) $settings->get('time_format', 'H:i');

        $manualGateways = $type === 'invoice' && ! $term->isPaid()
            ? PaymentGateway::query()
                ->active()
                ->where('driver', PaymentGateway::DRIVER_MANUAL)
                ->get()
                ->filter(fn (PaymentGateway $gw): bool => $gw->supportsCurrency($term->currency))
                ->values()
            : collect();

        $routeName = $isBuyerSurface
            ? ($type === 'receipt' ? 'client.payments.receipt' : 'client.payments.invoice')
            : ($type === 'receipt' ? 'admin.client-payments.receipt' : 'admin.client-payments.invoice');

        $project = $term->project;
        $projectSummary = $project->paymentSummary();
        $taxPercent = (float) ($project->tax_percent ?? 0);
        $taxMode = Money::normalizeTaxMode($project->tax_mode);
        $termTaxBreakdown = $taxPercent > 0.0
            ? Money::calculateTax((int) $term->amount, $taxPercent, Money::TAX_MODE_INCLUDE)
            : null;

        $settledTransaction = $term->transactions
            ->first(fn (ClientPaymentTransaction $tx): bool => in_array($tx->status, [
                ClientPaymentTransaction::STATUS_PAID,
                ClientPaymentTransaction::STATUS_REFUNDED,
            ], true));

        $approvedSubmission = $term->submissions
            ->first(fn (ClientPaymentSubmission $sub): bool => $sub->review_status === ClientPaymentSubmission::STATUS_APPROVED);

        $siteName = (string) $settings->get('site_name', 'Gavreka');
        $billingCompanyName = trim((string) ($settings->get('client_billing_company_name') ?? ''));
        $logoPath = trim((string) ($settings->get('logo') ?? ''));

        $docKindLabel = $type === 'receipt' ? __('client.doc_receipt_title') : __('client.doc_invoice_title');
        $docNumValue = $type === 'receipt' ? (string) $term->receipt_number : (string) $term->invoice_number;
        $issuedDisplay = $term->issued_at?->timezone($zone)->translatedFormat($dateFormat) ?? now('UTC')->timezone($zone)->translatedFormat($dateFormat);
        $resolvedCompany = $billingCompanyName !== '' ? $billingCompanyName : $siteName;
        $verificationUrl = PrintableDocument::signedVerificationUrl(
            kind: $docKindLabel,
            number: $docNumValue,
            issuedDate: $issuedDisplay,
            issuer: $resolvedCompany,
            status: strtoupper($term->statusCode()),
        );

        return response()
            ->view('payments.document', [
                'type' => $type,
                'locale' => $locale,
                'term' => $term,
                'project' => $project,
                'projectSummary' => $projectSummary,
                'taxPercent' => $taxPercent,
                'taxMode' => $taxMode,
                'termTaxBreakdown' => $termTaxBreakdown,
                'settledTransaction' => $settledTransaction,
                'approvedSubmission' => $approvedSubmission,
                'buyerProfile' => $project->buyerProfile,
                'buyerUser' => $project->buyerProfile?->user,
                'manualGateways' => $manualGateways,
                'siteName' => $siteName,
                'billingCompanyName' => $resolvedCompany,
                'billingAddress' => trim((string) ($settings->get('client_billing_address') ?? '')),
                'billingPhone' => trim((string) ($settings->get('client_billing_phone') ?? '')),
                'billingTaxId' => trim((string) ($settings->get('client_billing_tax_id') ?? '')),
                'billingFooterNote' => trim((string) ($settings->get('client_billing_footer_note_'.$locale) ?? '')),
                'logoUrl' => $logoPath !== '' ? asset('storage/'.$logoPath) : asset('brand/logo.svg'),
                'contactEmail' => (string) $settings->get('contact_email', ''),
                'termsUrl' => LegalPages::url('terms', $locale),
                'refundUrl' => LegalPages::url('refund', $locale),
                'primaryColor' => Theme::hex('primary_color', '#2d4282'),
                'zone' => $zone,
                'dateFormat' => $dateFormat,
                'dateTimeFormat' => $dateTimeFormat,
                'idUrl' => route($routeName, ['term' => $term->id, 'lang' => 'id']),
                'enUrl' => route($routeName, ['term' => $term->id, 'lang' => 'en']),
                'verificationQrSvg' => PrintableDocument::qrSvg($verificationUrl),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
