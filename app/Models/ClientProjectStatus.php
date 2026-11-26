<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ClientProjectStatus extends BusinessModel
{
    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
            'is_visible_to_buyer' => 'boolean',
        ];
    }

    public function getLabelAttribute(): string
    {
        return $this->labelFor(app()->getLocale());
    }

    public function labelFor(string $locale): string
    {
        return (string) ($this->name[$locale] ?? $this->name['id'] ?? $this->code);
    }

    public function getDescriptionTextAttribute(): ?string
    {
        if (! is_array($this->description)) {
            return null;
        }

        return $this->description[app()->getLocale()] ?? $this->description['id'] ?? $this->description['en'] ?? null;
    }

    protected static function booted(): void
    {
        static::updating(function (self $status): void {
            if ($status->getOriginal('is_system') && ($status->isDirty('code') || ! $status->is_system || ! $status->is_active)) {
                throw ValidationException::withMessages(['code' => __('workflow.status_locked')]);
            }
            if ($status->getOriginal('code') === 'draft' && $status->is_visible_to_buyer) {
                throw ValidationException::withMessages(['is_visible_to_buyer' => __('workflow.draft_hidden_from_buyer')]);
            }
        });

        static::deleting(function (self $status): void {
            if ($status->is_system) {
                throw ValidationException::withMessages(['status' => __('workflow.status_delete')]);
            }
            if (ClientProjectStatusTransition::withTrashed()
                ->where(fn ($q) => $q->where('from_status_id', $status->id)->orWhere('to_status_id', $status->id))
                ->exists()) {
                throw ValidationException::withMessages(['status' => __('workflow.status_used')]);
            }
            if (Schema::hasTable('client_projects') && DB::table('client_projects')->where('client_project_status_id', $status->id)->exists()) {
                throw ValidationException::withMessages(['status' => __('workflow.status_used')]);
            }
        });
    }
}
