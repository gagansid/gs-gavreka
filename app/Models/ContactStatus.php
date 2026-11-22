<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class ContactStatus extends BusinessModel
{
    /** Follow-up codes the contact workflow relies on (resolved_at is derived from them). */
    public const CORE = ['new', 'in_progress', 'resolved'];

    protected static function booted(): void
    {
        static::updating(function (self $status) {
            if (in_array($status->getOriginal('code'), self::CORE, true) && ($status->isDirty('code') || ! $status->is_active)) {
                throw ValidationException::withMessages(['code' => __('workflow.status_locked')]);
            }
        });
        static::deleting(function (self $status) {
            if (in_array($status->code, self::CORE, true)) {
                throw ValidationException::withMessages(['status' => __('workflow.status_delete')]);
            }
            if (ContactMessage::withTrashed()->where('contact_status_id', $status->id)->exists()) {
                throw ValidationException::withMessages(['status' => __('workflow.status_used')]);
            }
        });
    }

    protected function casts(): array
    {
        return ['name' => 'array', 'is_active' => 'boolean'];
    }

    /** Core statuses behave like system statuses (policy blocks delete/force delete). */
    public function getIsSystemAttribute(): bool
    {
        return in_array($this->getOriginal('code') ?? $this->code, self::CORE, true);
    }

    public function getLabelAttribute(): string
    {
        return $this->name[app()->getLocale()] ?? $this->name['id'] ?? $this->code;
    }
}
