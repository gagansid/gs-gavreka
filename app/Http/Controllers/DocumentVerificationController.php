<?php

namespace App\Http\Controllers;

use App\Services\SiteSettings;
use App\Support\Brand;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Verifies cryptographically signed QR codes printed on A4 corporate documents
 * (Invoices, Receipts, Purchase Orders, Delivery Notes, Work Orders, BAST).
 *
 * Allows switching UI language (`?lang=id|en`) while strictly validating HMAC-SHA256
 * signature integrity over all document metadata fields.
 */
class DocumentVerificationController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $requestedLang = strtolower(trim((string) $request->query('lang', '')));
        $locale = Locales::supports($requestedLang)
            ? $requestedLang
            : (Locales::supports($request->user()?->locale ?? null) ? (string) $request->user()->locale : Locales::default());

        app()->setLocale($locale);

        $isValid = $request->hasValidSignatureWhileIgnoring(['lang'])
            && filled($request->query('kind'))
            && filled($request->query('number'))
            && filled($request->query('issued'));

        $settings = app(SiteSettings::class);
        $companyName = trim((string) ($settings->get('client_billing_company_name') ?? '')) ?: Brand::name();
        $logoPath = Brand::logoPath();
        $logoUrl = $logoPath !== null
            ? asset('storage/'.$logoPath)
            : (Brand::isDefaultIdentity($companyName) ? asset('brand/logo.svg') : null);

        $baseQuery = $request->query();
        $idUrl = $request->url().'?'.http_build_query(array_merge($baseQuery, ['lang' => 'id']));
        $enUrl = $request->url().'?'.http_build_query(array_merge($baseQuery, ['lang' => 'en']));

        return response()
            ->view('documents.verify', [
                'locale' => $locale,
                'isValid' => $isValid,
                'companyName' => $companyName,
                'logoUrl' => $logoUrl,
                'primaryColor' => Brand::primaryColor(),
                'kind' => mb_substr(trim((string) $request->query('kind', '')), 0, 80),
                'number' => mb_substr(trim((string) $request->query('number', '')), 0, 80),
                'issued' => mb_substr(trim((string) $request->query('issued', '')), 0, 60),
                'issuer' => mb_substr(trim((string) ($request->query('issuer') ?: $companyName)), 0, 120),
                'status' => mb_substr(trim((string) $request->query('status', '')), 0, 48),
                'idUrl' => $idUrl,
                'enUrl' => $enUrl,
            ], $isValid ? 200 : 403)
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
