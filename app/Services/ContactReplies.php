<?php

namespace App\Services;

use App\Jobs\Email\SendQueuedMailJob;
use App\Mail\ContactReplyMail;
use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Services\ErrorTracking\ErrorRecorder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Replies to a contact message by email through the SMTP configured in settings. Without SMTP the reply
 * is refused (never pretended). Every attempt is stored with its delivery result; credentials and the
 * recipient address are never written to logs.
 */
class ContactReplies
{
    public static function available(?string $senderKey = null): bool
    {
        return app(MailSenderResolver::class)->isAvailable($senderKey, 'contact_reply');
    }

    public static function send(ContactMessage $message, string $subject, string $body, ?string $senderKey = null): ContactReply
    {
        Gate::authorize('update', $message);
        abort_unless(auth()->user()?->is_active && auth()->user()->can('messages.reply'), 403);
        abort_unless(self::available($senderKey), 422, __('editor.reply_unavailable'));

        $reply = ContactReply::create([
            'contact_message_id' => $message->id,
            'subject' => $subject,
            'body' => $body,
            'delivered' => false,
            'sent_at' => null,
        ]);

        $settings = app(SiteSettings::class);
        if ((bool) $settings->get('queue_async_mail', true)) {
            try {
                SendQueuedMailJob::dispatch(
                    kind: SendQueuedMailJob::KIND_CONTACT_REPLY,
                    recipientEmail: (string) $message->email,
                    subjectLabel: $subject,
                    mailData: [
                        'contact_message_id' => $message->id,
                        'reply_subject' => $subject,
                        'reply_body' => $body,
                    ],
                    contactReplyId: $reply->id,
                    senderKey: filled($senderKey) ? $senderKey : null,
                    purpose: 'contact_reply',
                );
            } catch (\Throwable $e) {
                app(ErrorRecorder::class)->captureThrowable($e, ['contact_message_id' => $message->id], 'mail', true);
                Log::channel('operations')->warning('Contact reply delivery failed', ['_error_tracker_internal' => true, 'contact_message_id' => $message->id, 'error' => class_basename($e)]);
            }

            return $reply->fresh();
        }

        $delivered = true;
        try {
            $resolved = app(MailSenderResolver::class)->apply($senderKey, 'contact_reply');
            $replyTo = ($resolved && ($resolved['mode'] ?? 'global') !== 'global' && filled($resolved['reply_to'] ?? null))
                ? (string) $resolved['reply_to']
                : ($settings->get('contact_email') ?: null);
            $mail = new ContactReplyMail($message, $subject, $body, $replyTo);
            if ($resolved && filled($resolved['from_address'] ?? null)) {
                $mail->from((string) $resolved['from_address'], filled($resolved['from_name'] ?? null) ? (string) $resolved['from_name'] : null);
            }
            Mail::to($message->email)->send($mail);
        } catch (\Throwable $e) {
            $delivered = false;
            app(ErrorRecorder::class)->captureThrowable($e, ['contact_message_id' => $message->id], 'mail', true);
            Log::channel('operations')->warning('Contact reply delivery failed', ['_error_tracker_internal' => true, 'contact_message_id' => $message->id, 'error' => class_basename($e)]);
        }

        $reply->forceFill(['delivered' => $delivered, 'sent_at' => $delivered ? now() : null])->saveQuietly();

        return $reply->fresh();
    }
}
