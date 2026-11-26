<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Validation\ValidationException;

class ClientProgressUpdate extends BusinessModel
{
    protected function casts(): array
    {
        return [
            'requires_buyer_check' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $update): void {
            if ($update->published_at === null) {
                $update->published_at = now('UTC');
            }

            if (filled($update->preview_url)) {
                $trimmed = trim((string) $update->preview_url);
                if (! self::isSafePreviewUrl($trimmed)) {
                    throw ValidationException::withMessages(['preview_url' => __('client.preview_url_invalid')]);
                }
                $update->preview_url = $trimmed;
            } else {
                $update->preview_url = null;
            }
        });
    }

    public static function isSafePreviewUrl(?string $url): bool
    {
        if (! filled($url)) {
            return true;
        }

        $trimmed = trim((string) $url);
        if (mb_strlen($trimmed) > 500 || ! filter_var($trimmed, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($trimmed);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return in_array($scheme, ['http', 'https'], true) && filled($parts['host'] ?? null);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ClientMilestone::class, 'client_milestone_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(ClientProgressComment::class, 'commentable')
            ->orderBy('created_at');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(ClientAttachment::class, 'attachable')
            ->orderBy('created_at');
    }
}
