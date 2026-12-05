<?php

namespace App\Http\Controllers;

use App\Filament\Shared\Theme;
use App\Models\ClientPaymentTerm;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Locales;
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
                'milestone',
                'paymentGateway',
                'verifier',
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

        return response()
            ->view('payments.document', [
                'type' => $type,
                'locale' => $locale,
                'term' => $term,
                'project' => $term->project,
                'buyerProfile' => $term->project->buyerProfile,
                'buyerUser' => $term->project->buyerProfile?->user,
                'manualGateways' => $manualGateways,
                'siteName' => (string) $settings->get('site_name', 'Gavreka'),
                'contactEmail' => (string) $settings->get('contact_email', ''),
                'primaryColor' => Theme::hex('primary_color', '#2d4282'),
                'zone' => $zone,
                'dateFormat' => $dateFormat,
                'dateTimeFormat' => $dateTimeFormat,
                'idUrl' => route($routeName, ['term' => $term->id, 'lang' => 'id']),
                'enUrl' => route($routeName, ['term' => $term->id, 'lang' => 'en']),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
