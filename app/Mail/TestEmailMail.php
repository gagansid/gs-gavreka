<?php

namespace App\Mail;

use App\Filament\Shared\ResourceTable;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Seo;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TestEmailMail extends Mailable
{
    public string $mailLocale;

    public string $brand;

    public string $sentAt;

    public string $timezone;

    public string $senderDisplay;

    public string $smtpSummary;

    public string $siteUrl;

    public ?string $contactEmail;

    public function __construct(public User $recipient)
    {
        $locales = array_keys(config('gavreka.locales', ['id' => 'Indonesia', 'en' => 'English']));
        $this->mailLocale = in_array($recipient->locale, $locales, true) ? $recipient->locale : (string) config('app.locale', 'id');
        $this->brand = Seo::siteName();
        $this->timezone = ResourceTable::zone();
        $this->sentAt = now()->timezone($this->timezone)->format(ResourceTable::dateTimeFormat());

        $settings = app(SiteSettings::class);
        $fromName = (string) ($settings->get('mail_from_name') ?: config('mail.from.name', $this->brand));
        $fromAddress = (string) ($settings->get('mail_from_address') ?: config('mail.from.address', ''));
        $this->senderDisplay = $fromAddress !== '' ? "{$fromName} <{$fromAddress}>" : $fromName;

        $host = (string) $settings->get('smtp_host', '');
        $port = (string) $settings->get('smtp_port', '');
        $scheme = strtoupper((string) $settings->get('smtp_scheme', 'smtp'));
        $this->smtpSummary = $host !== '' ? trim($host.($port !== '' ? ':'.$port : '').' · '.$scheme) : strtoupper((string) config('mail.default', 'log'));

        $this->siteUrl = url('/');
        $contact = $settings->get('contact_email');
        $this->contactEmail = filled($contact) ? (string) $contact : null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('security.mail_test_subject', ['brand' => $this->brand], $this->mailLocale),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.test-email',
            text: 'mail.test-email-text',
        );
    }
}
