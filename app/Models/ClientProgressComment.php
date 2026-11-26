<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Validation\ValidationException;

class ClientProgressComment extends BusinessModel
{
    /** K11: Authors may edit their own unresolved comments within 15 minutes of posting. */
    public const EDIT_WINDOW_MINUTES = 15;

    protected function casts(): array
    {
        return [
            'is_internal' => 'boolean',
            'is_revision_request' => 'boolean',
            'resolved_at' => 'datetime',
            'edited_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $comment): void {
            if ($comment->is_internal && filled($comment->author_id)) {
                $author = User::withTrashed()->find($comment->author_id);
                if ($author && ($author->can('client_portal.access') && ! $author->can('dashboard.access'))) {
                    throw ValidationException::withMessages(['is_internal' => __('client.buyer_internal_note_forbidden')]);
                }
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(ClientAttachment::class, 'attachable')
            ->orderBy('created_at');
    }

    public function revision(): HasOne
    {
        return $this->hasOne(ClientProjectRevision::class, 'source_comment_id');
    }

    public function scopeVisibleToBuyer(Builder $query): Builder
    {
        return $query->where('is_internal', false);
    }

    public function scopeInternalOnly(Builder $query): Builder
    {
        return $query->where('is_internal', true);
    }

    public function isWithinEditWindow(): bool
    {
        if ($this->created_at === null) {
            return false;
        }

        return $this->created_at->diffInSeconds(now('UTC'), false) <= self::EDIT_WINDOW_MINUTES * 60;
    }

    public function canBeEditedBy(?User $actor): bool
    {
        if (! $actor || $this->trashed() || $this->resolved_at !== null) {
            return false;
        }

        return $this->author_id === $actor->id && $this->isWithinEditWindow();
    }
}
