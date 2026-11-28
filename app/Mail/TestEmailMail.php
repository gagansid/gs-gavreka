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

    /**
     * @param  array<string, mixed>|null  $resolvedSender
     */
    public function __construct(public User $recipient, ?array $resolvedSender = null)
    {
        $locales = array_keys(config('gavreka.locales', ['id' => 'Indonesia', 'en' => 'English']));
        $this->mailLocale = in_array($recipient->locale, $locales, true) ? $recipient->locale : (string) config('app.locale', 'id');
        $this->brand = Seo::siteName();
        $this->timezone = ResourceTable::zone();
        $this->sentAt = now()->timezone($this->timezone)->format(ResourceTable::dateTimeFormat());

        $settings = app(SiteSettings::class);
        $fromName = (string) (($resolvedSender['from_name'] ?? null) ?: ($settings->get('mail_from_name') ?: config('mail.from.name', $this->brand)));
        $fromAddress = (string) (($resolvedSender['from_address'] ?? null) ?: ($settings->get('mail_from_address') ?: config('mail.from.address', '')));
        $this->senderDisplay = $fromAddress !== '' ? "{$fromName} <{$fromAddress}>" : $fromName;

        $host = (string) (($resolvedSender['smtp_host'] ?? null) ?: $settings->get('smtp_host', ''));
        $port = (string) (($resolvedSender['smtp_port'] ?? null) ?: $settings->get('smtp_port', ''));
        $scheme = strtoupper((string) (($resolvedSender['smtp_scheme'] ?? null) ?: $settings->get('smtp_scheme', 'smtp')));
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
