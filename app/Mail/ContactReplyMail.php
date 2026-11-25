<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ContactReplyMail extends Mailable
{
    public function __construct(public ContactMessage $contact, public string $replySubject, public string $replyBody, public ?string $replyAddress = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->replySubject, replyTo: $this->replyAddress ? [new Address($this->replyAddress)] : []);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.contact-reply-html',
            text: 'mail.contact-reply',
        );
    }
}
