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
    public static function available(): bool
    {
        return filled(app(SiteSettings::class)->get('smtp_host'));
    }

    public static function send(ContactMessage $message, string $subject, string $body): ContactReply
    {
        Gate::authorize('update', $message);
        abort_unless(auth()->user()?->is_active && auth()->user()->can('messages.reply'), 403);
        abort_unless(self::available(), 422, __('editor.reply_unavailable'));

        $settings = app(SiteSettings::class);
        if ((bool) $settings->get('queue_async_mail', false)) {
            $reply = ContactReply::create([
                'contact_message_id' => $message->id,
                'subject' => $subject,
                'body' => $body,
                'delivered' => false,
                'sent_at' => null,
            ]);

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
            );

            return $reply->fresh();
        }

        $delivered = true;
        try {
            MailRuntimeConfig::apply($settings);
            Mail::to($message->email)->send(new ContactReplyMail($message, $subject, $body, $settings->get('contact_email') ?: null));
        } catch (\Throwable $e) {
            $delivered = false;
            app(ErrorRecorder::class)->captureThrowable($e, ['contact_message_id' => $message->id], 'mail', true);
            Log::channel('operations')->warning('Contact reply delivery failed', ['_error_tracker_internal' => true, 'contact_message_id' => $message->id, 'error' => class_basename($e)]);
        }

        return ContactReply::create(['contact_message_id' => $message->id, 'subject' => $subject, 'body' => $body, 'delivered' => $delivered, 'sent_at' => $delivered ? now() : null]);
    }
}
