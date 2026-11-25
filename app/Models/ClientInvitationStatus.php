<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ClientInvitationStatus extends BusinessModel
{
    protected function casts(): array
    {
        return ['name' => 'array', 'is_active' => 'boolean', 'is_system' => 'boolean'];
    }

    public function getLabelAttribute(): string
    {
        return $this->name[app()->getLocale()] ?? $this->name['id'] ?? $this->code;
    }

    protected static function booted(): void
    {
        static::updating(function (self $status): void {
            if ($status->getOriginal('is_system') && ($status->isDirty('code') || ! $status->is_system || ! $status->is_active)) {
                throw ValidationException::withMessages(['code' => __('workflow.status_locked')]);
            }
        });

        static::deleting(function (self $status): void {
            if ($status->is_system) {
                throw ValidationException::withMessages(['status' => __('workflow.status_delete')]);
            }
            if (Schema::hasTable('client_invitations') && DB::table('client_invitations')->where('invitation_status_id', $status->id)->exists()) {
                throw ValidationException::withMessages(['status' => __('workflow.status_used')]);
            }
        });
    }
}
