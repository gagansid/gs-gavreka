<?php

namespace App\Support;

use App\Services\SiteSettings;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Universal A4 corporate document print builder & local SVG QR verification helper.
 *
 * Designed for cloned business modules (Purchase Orders, Delivery Notes / Surat Jalan,
 * Quotations, Work Orders / SPK, Handover Minutes / BAST, Receipts) with automatic
 * company letterhead from SiteSettings/Brand and cryptographic HMAC verification URLs.
 */
final class PrintableDocument
{
    private string $locale;

    private ?string $stampLabel = null;

    private string $stampTone = 'info';

    private ?string $bannerWarning = null;

    private ?string $recipientHeading = null;

    private ?string $recipientName = null;

    /** @var list<string> */
    private array $recipientLines = [];

    private ?string $metadataHeading = null;

    /** @var array<string, string> */
    private array $metadata = [];

    /** @var list<array{key: string, label: string, align: string}> */
    private array $columns = [];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    /** @var list<array{label: string, value: string, emphasis: bool}> */
    private array $totals = [];

    private ?string $infoHeading = null;

    /** @var array<string, string> */
    private array $infoItems = [];

    private ?string $notes = null;

    /** @var list<array{role: string, name: string, title: ?string}> */
    private array $signatures = [];

    private ?string $verificationUrl = null;

    private ?string $verificationCaption = null;

    private ?string $backUrl = null;

    /** @var array{id?: string, en?: string} */
    private array $localeUrls = [];

    public function __construct(
        private string $documentType,
        private string $documentNumber,
    ) {
        $this->locale = Locales::supports(app()->getLocale()) ? app()->getLocale() : Locales::default();
    }

    public static function make(string $documentType, string $documentNumber): self
    {
        if (trim($documentType) === '' || trim($documentNumber) === '') {
            throw new InvalidArgumentException('Document type and document number are required.');
        }

        return new self(trim($documentType), trim($documentNumber));
    }

    /**
     * Generates a clean, zero-network inline SVG QR code locally via chillerlan/php-qrcode.
     */
    public static function qrSvg(string $payload): string
    {
        $clean = trim($payload);
        if ($clean === '' || strlen($clean) > 1024) {
            throw new InvalidArgumentException('QR payload must be between 1 and 1024 bytes.');
        }

        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'svgAddXmlHeader' => false,
        ]);

        $svg = (string) (new QRCode($options))->render($clean);

        // Strip any XML declaration if emitted by minor library versions so inline HTML embedding stays valid.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>\s*/i', '', $svg));
    }

    /**
     * Builds an APP_KEY HMAC-signed verification URL containing only non-confidential authenticity metadata.
     */
    public static function signedVerificationUrl(
        string $kind,
        string $number,
        string $issuedDate,
        ?string $issuer = null,
        ?string $status = null,
    ): string {
        $settings = app(SiteSettings::class);
        $resolvedIssuer = $issuer !== null && trim($issuer) !== ''
            ? trim($issuer)
            : (trim((string) ($settings->get('client_billing_company_name') ?? '')) ?: Brand::name());

        $params = array_filter([
            'kind' => mb_substr(trim($kind), 0, 80),
            'number' => mb_substr(trim($number), 0, 80),
            'issued' => mb_substr(trim($issuedDate), 0, 60),
            'issuer' => mb_substr($resolvedIssuer, 0, 120),
            'status' => $status !== null && trim($status) !== '' ? mb_substr(trim($status), 0, 48) : null,
        ], static fn (?string $v): bool => $v !== null && $v !== '');

        return URL::signedRoute('documents.verify', $params);
    }

    public function locale(string $locale): self
    {
        if (Locales::supports($locale)) {
            $this->locale = $locale;
        }

        return $this;
    }

    /**
     * @param  array{id?: string, en?: string}  $urls
     */
    public function localeUrls(array $urls): self
    {
        $this->localeUrls = $urls;

        return $this;
    }

    public function backUrl(?string $url): self
    {
        $this->backUrl = $url;

        return $this;
    }

    public function stamp(string $label, string $tone = 'info'): self
    {
        $this->stampLabel = trim($label);
        $this->stampTone = in_array($tone, ['success', 'warning', 'danger', 'info', 'sandbox'], true) ? $tone : 'info';

        return $this;
    }

    public function sandboxBanner(?string $text): self
    {
        $this->bannerWarning = $text !== null && trim($text) !== '' ? trim($text) : null;

        return $this;
    }

    /**
     * @param  list<string>  $lines
     */
    public function recipient(string $heading, string $name, array $lines = []): self
    {
        $this->recipientHeading = trim($heading);
        $this->recipientName = trim($name);
        $this->recipientLines = array_values(array_filter(
            array_map(static fn (mixed $line): string => trim((string) $line), $lines),
            static fn (string $line): bool => $line !== '',
        ));

        return $this;
    }

    /**
     * @param  array<string, string>  $items
     */
    public function metadata(string $heading, array $items): self
    {
        $this->metadataHeading = trim($heading);
        $this->metadata = $items;

        return $this;
    }

    /**
     * @param  list<array{key: string, label: string, align?: string}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array{label: string, value: string, emphasis?: bool}>  $totals
     */
    public function table(array $columns, array $rows, array $totals = []): self
    {
        $this->columns = array_map(static fn (array $col): array => [
            'key' => (string) $col['key'],
            'label' => (string) $col['label'],
            'align' => ($col['align'] ?? 'left') === 'right' ? 'right' : 'left',
        ], $columns);

        $this->rows = $rows;

        $this->totals = array_map(static fn (array $tot): array => [
            'label' => (string) $tot['label'],
            'value' => (string) $tot['value'],
            'emphasis' => (bool) ($tot['emphasis'] ?? false),
        ], $totals);

        return $this;
    }

    /**
     * @param  array<string, string>  $items
     */
    public function infoSection(string $heading, array $items): self
    {
        $this->infoHeading = trim($heading);
        $this->infoItems = $items;

        return $this;
    }

    public function notes(?string $notes): self
    {
        $this->notes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        return $this;
    }

    /**
     * @param  list<array{role: string, name: string, title?: ?string}>  $slots
     */
    public function signatures(array $slots): self
    {
        $this->signatures = array_map(static fn (array $slot): array => [
            'role' => trim((string) $slot['role']),
            'name' => trim((string) $slot['name']),
            'title' => isset($slot['title']) && trim((string) $slot['title']) !== '' ? trim((string) $slot['title']) : null,
        ], $slots);

        return $this;
    }

    public function verificationQr(string $url, ?string $caption = null): self
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Verification QR URL must use http or https scheme.');
        }

        $this->verificationUrl = trim($url);
        $this->verificationCaption = $caption !== null && trim($caption) !== '' ? trim($caption) : null;

        return $this;
    }

    public function withSignedVerification(string $issuedDate, ?string $statusLabel = null): self
    {
        $url = self::signedVerificationUrl(
            kind: $this->documentType,
            number: $this->documentNumber,
            issuedDate: $issuedDate,
            status: $statusLabel ?? $this->stampLabel,
        );

        return $this->verificationQr($url, __('documents.qr_scan_caption'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toViewData(): array
    {
        $settings = app(SiteSettings::class);
        $zone = (string) ($settings->get('timezone', 'Asia/Jakarta') ?: 'Asia/Jakarta');
        $dateFormat = (string) ($settings->get('date_format', 'd M Y') ?: 'd M Y');
        $timeFormat = (string) ($settings->get('time_format', 'H:i') ?: 'H:i');

        $companyName = trim((string) ($settings->get('client_billing_company_name') ?? '')) ?: Brand::name();
        $logoPath = Brand::logoPath();
        $logoUrl = $logoPath !== null
            ? asset('storage/'.$logoPath)
            : (Brand::isDefaultIdentity($companyName) ? asset('brand/logo.svg') : null);

        return [
            'locale' => $this->locale,
            'documentType' => $this->documentType,
            'documentNumber' => $this->documentNumber,
            'companyName' => $companyName,
            'companyAddress' => trim((string) ($settings->get('client_billing_address') ?? '')),
            'companyPhone' => trim((string) ($settings->get('client_billing_phone') ?? '')),
            'companyTaxId' => trim((string) ($settings->get('client_billing_tax_id') ?? '')),
            'companyEmail' => trim((string) ($settings->get('contact_email') ?? '')),
            'logoUrl' => $logoUrl,
            'primaryColor' => Brand::primaryColor(),
            'stampLabel' => $this->stampLabel,
            'stampTone' => $this->stampTone,
            'bannerWarning' => $this->bannerWarning,
            'recipientHeading' => $this->recipientHeading,
            'recipientName' => $this->recipientName,
            'recipientLines' => $this->recipientLines,
            'metadataHeading' => $this->metadataHeading,
            'metadata' => $this->metadata,
            'columns' => $this->columns,
            'rows' => $this->rows,
            'totals' => $this->totals,
            'infoHeading' => $this->infoHeading,
            'infoItems' => $this->infoItems,
            'notes' => $this->notes ?? trim((string) ($settings->get('client_billing_footer_note_'.$this->locale) ?? '')),
            'signatures' => $this->signatures,
            'verificationUrl' => $this->verificationUrl,
            'verificationQrSvg' => $this->verificationUrl !== null ? self::qrSvg($this->verificationUrl) : null,
            'verificationCaption' => $this->verificationCaption ?? __('documents.qr_scan_caption'),
            'backUrl' => $this->backUrl,
            'localeUrls' => $this->localeUrls,
            'termsUrl' => LegalPages::url('terms', $this->locale),
            'zone' => $zone,
            'printedAt' => now('UTC')->setTimezone($zone)->translatedFormat($dateFormat.' '.$timeFormat),
        ];
    }

    public function toResponse(): Response
    {
        app()->setLocale($this->locale);

        return response()
            ->view('documents.printable', $this->toViewData())
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
