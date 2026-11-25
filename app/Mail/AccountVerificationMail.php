<?php

namespace App\Mail;

use App\Filament\Shared\ResourceTable;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Seo;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountVerificationMail extends Mailable
{
    public string $mailLocale;

    public string $brand;

    public string $requestedAt;

    public string $timezone;

    public string $siteUrl;

    public ?string $contactEmail;

    public function __construct(
        public User $user,
        public string $code,
        public string $verifyUrl,
        public int $ttlMinutes = 15,
    ) {
        $locales = array_keys(config('gavreka.locales', ['id' => 'Indonesia', 'en' => 'English']));
        $this->mailLocale = in_array($user->locale, $locales, true) ? $user->locale : (string) config('app.locale', 'id');
        $this->brand = Seo::siteName();
        $this->timezone = ResourceTable::zone();
        $this->requestedAt = now()->timezone($this->timezone)->format(ResourceTable::dateTimeFormat());
        $this->siteUrl = url('/');
        $contact = app(SiteSettings::class)->get('contact_email');
        $this->contactEmail = filled($contact) ? (string) $contact : null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('security.mail_verify_subject', ['brand' => $this->brand], $this->mailLocale),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.account-verification',
            text: 'mail.account-verification-text',
        );
    }
}
