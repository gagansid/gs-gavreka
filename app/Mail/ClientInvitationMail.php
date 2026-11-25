<?php

namespace App\Mail;

use App\Filament\Shared\ResourceTable;
use App\Models\ClientInvitation;
use App\Services\SiteSettings;
use App\Support\Locales;
use App\Support\Seo;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ClientInvitationMail extends Mailable
{
    public string $mailLocale;

    public string $brand;

    public string $siteUrl;

    public ?string $contactEmail;

    public string $expiresFormatted;

    public string $timezone;

    public string $inviterName;

    public function __construct(
        public ClientInvitation $invitation,
        public string $inviteUrl,
    ) {
        $this->mailLocale = Locales::supports($invitation->locale) ? $invitation->locale : Locales::default();
        $this->brand = Seo::siteName();
        $this->siteUrl = url('/');
        $contact = app(SiteSettings::class)->get('contact_email');
        $this->contactEmail = filled($contact) ? (string) $contact : null;
        $this->timezone = ResourceTable::zone();
        $this->expiresFormatted = $invitation->expires_at
            ->timezone($this->timezone)
            ->format(ResourceTable::dateTimeFormat());
        $this->inviterName = $invitation->inviter?->name ?? $this->brand;
    }

    public function envelope(): Envelope
    {
        $subjectKey = $this->invitation->is_existing_buyer
            ? 'client.mail_invite_existing_subject'
            : 'client.mail_invite_new_subject';

        return new Envelope(
            subject: __($subjectKey, ['brand' => $this->brand], $this->mailLocale),
            replyTo: $this->contactEmail ? [new Address($this->contactEmail)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.client-invitation',
            text: 'mail.client-invitation-text',
        );
    }
}
