<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class PublicationStatus extends BusinessModel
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
        static::updating(function ($model) {
            if ($model->getOriginal('is_system') && ($model->isDirty('code') || ! $model->is_system || ! $model->is_active)) {
                throw ValidationException::withMessages(['code' => __('workflow.status_locked')]);
            }
        });
        static::deleting(function ($model) {
            if ($model->is_system) {
                throw ValidationException::withMessages(['status' => __('workflow.status_delete')]);
            }
            if (class_basename($model) === 'PublicationStatus') {
                $used = PostTranslation::withTrashed()->where('publication_status_id', $model->id)->exists() || ProjectTranslation::withTrashed()->where('publication_status_id', $model->id)->exists() || PublicationStatusTransition::withTrashed()->where(fn ($q) => $q->where('from_status_id', $model->id)->orWhere('to_status_id', $model->id))->exists();
            } else {
                $used = Project::withTrashed()->where('project_status_id', $model->id)->exists();
            }
            if ($used) {
                throw ValidationException::withMessages(['status' => __('workflow.status_used')]);
            }
        });
    }
}
