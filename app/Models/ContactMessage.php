<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class ContactMessage extends BusinessModel
{
    public function status()
    {
        return $this->belongsTo(ContactStatus::class, 'contact_status_id');
    }

    public function replies()
    {
        return $this->hasMany(ContactReply::class)->latest('created_at');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    protected static function booted(): void
    {
        static::saving(function ($message) {
            $message->contact_status_id ??= ContactStatus::where('code', 'new')->value('id');
            $status = ContactStatus::find($message->contact_status_id);
            if (! $status) {
                throw ValidationException::withMessages(['contact_status_id' => __('editor.invalid_status')]);
            }
            if ($message->assigned_to && (! $message->exists || $message->isDirty('assigned_to'))) {
                $user = User::find($message->assigned_to);
                if (! $user?->is_active || ! $user->can('dashboard.access') || ! $user->can('messages.update') || ! $user->can('messages.view')) {
                    throw ValidationException::withMessages(['assigned_to' => __('editor.invalid_assignee')]);
                }
            }
            $message->resolved_at = $status->code === 'resolved' ? ($message->resolved_at ?? now()) : null;
        });

        static::deleting(function (self $message): void {
            if ($message->isForceDeleting()) {
                foreach ($message->replies()->withTrashed()->get() as $reply) {
                    $reply->forceDelete();
                }
            }
        });
    }

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
