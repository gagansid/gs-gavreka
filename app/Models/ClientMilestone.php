<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Validation\ValidationException;

class ClientMilestone extends BusinessModel
{
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'weight_percent' => 'integer',
            'due_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $milestone): void {
            if (blank($milestone->milestone_status_id)) {
                $milestone->milestone_status_id = ClientMilestoneStatus::query()
                    ->where('code', 'pending')
                    ->firstOrFail()
                    ->id;
            }

            if ($milestone->weight_percent !== null && ($milestone->weight_percent < 0 || $milestone->weight_percent > 100)) {
                throw ValidationException::withMessages(['weight_percent' => __('client.milestone_weight_range')]);
            }

            $milestone->sort_order = max(0, (int) ($milestone->sort_order ?? 0));
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id')->withTrashed();
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ClientMilestoneStatus::class, 'milestone_status_id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(ClientChecklistItem::class, 'client_milestone_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function progressUpdates(): HasMany
    {
        return $this->hasMany(ClientProgressUpdate::class, 'client_milestone_id')
            ->latest('published_at')
            ->latest('created_at');
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(ClientProgressComment::class, 'commentable')
            ->orderBy('created_at');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ClientProjectRevision::class, 'client_milestone_id')
            ->orderByDesc('round_number');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(ClientAttachment::class, 'attachable')
            ->orderBy('created_at');
    }
}
