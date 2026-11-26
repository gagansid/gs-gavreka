<?php

namespace App\Mail;

use App\Services\SiteSettings;
use App\Support\Locales;
use App\Support\Seo;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Standardized bilingual HTML + plain-text email for all client project lifecycle events,
 * extending resources/views/mail/layout.blade.php with the recipient's preferred locale.
 */
class ClientEventMail extends Mailable
{
    public string $mailLocale;

    public string $brand;

    public string $siteUrl;

    public ?string $contactEmail;

    /**
     * @param  array<string, string>  $meta
     */
    public function __construct(
        public string $eventCode,
        string $locale,
        public string $recipientName,
        public string $categoryLabel,
        public string $subjectLine,
        public string $headingLine,
        public string $bodyText,
        public ?string $ctaLabel = null,
        public ?string $ctaUrl = null,
        public array $meta = [],
        public string $tone = 'info',
    ) {
        $this->mailLocale = Locales::supports($locale) ? $locale : Locales::default();
        $this->brand = Seo::siteName();
        $this->siteUrl = url('/');
        $contact = app(SiteSettings::class)->get('contact_email');
        $this->contactEmail = filled($contact) ? (string) $contact : null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
            replyTo: $this->contactEmail ? [new Address($this->contactEmail)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.client-event-html',
            text: 'mail.client-event-text',
        );
    }
}
