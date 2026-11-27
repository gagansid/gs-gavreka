<?php

namespace App\Mail;

use App\Filament\Shared\ResourceTable;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Seo;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Secret-free bilingual alert email for critical/emergency or regressed system errors.
 * Never includes raw stack traces, tokens, or request payloads in the email body.
 */
class SystemErrorAlertMail extends Mailable
{
    public string $mailLocale;

    public string $brand;

    public string $severityLabel;

    public string $sourceLabel;

    public string $occurredAtDisplay;

    public string $timezone;

    public string $siteUrl;

    public ?string $contactEmail;

    public function __construct(
        public SystemErrorLog $errorLog,
        public User $recipient,
        public bool $isRegression = false,
        public ?string $detailUrl = null,
    ) {
        $locales = array_keys(config('gavreka.locales', ['id' => 'Indonesia', 'en' => 'English']));
        $this->mailLocale = in_array($recipient->locale, $locales, true) ? $recipient->locale : (string) config('app.locale', 'id');
        $this->brand = Seo::siteName();
        $this->timezone = ResourceTable::zone();
        $this->severityLabel = (string) ($errorLog->severity?->name[$this->mailLocale] ?? $errorLog->severity?->code ?? 'Critical');
        $this->sourceLabel = __('error_logs.sources.'.($errorLog->source ?: 'system'), [], $this->mailLocale);
        $this->occurredAtDisplay = ($errorLog->last_occurred_at ?? now('UTC'))
            ->copy()
            ->timezone($this->timezone)
            ->format(ResourceTable::dateTimeFormat().':s');
        $this->siteUrl = url('/');
        $contact = app(SiteSettings::class)->get('contact_email');
        $this->contactEmail = filled($contact) ? (string) $contact : null;
    }

    public function envelope(): Envelope
    {
        $key = $this->isRegression ? 'error_logs.mail_subject_regressed' : 'error_logs.mail_subject_critical';

        return new Envelope(
            subject: __($key, [
                'brand' => $this->brand,
                'severity' => $this->severityLabel,
                'code' => $this->errorLog->reference_code,
            ], $this->mailLocale),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.system-error-alert',
            text: 'mail.system-error-alert-text',
        );
    }
}
