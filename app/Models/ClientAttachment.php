<?php

namespace App\Models;

use App\Services\ClientAttachmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

class ClientAttachment extends BusinessModel
{
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'is_internal' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $attachment): void {
            if ($attachment->is_internal && filled($attachment->uploaded_by)) {
                $uploader = User::withTrashed()->find($attachment->uploaded_by);
                if ($uploader && ($uploader->can('client_portal.access') && ! $uploader->can('dashboard.access'))) {
                    throw ValidationException::withMessages(['is_internal' => __('client.buyer_internal_note_forbidden')]);
                }
            }
        });

        static::forceDeleted(function (self $attachment): void {
            $disk = $attachment->disk;
            $path = $attachment->path;
            if (
                $disk === ClientAttachmentService::DISK
                && filled($path)
                && ! str_contains($path, '..')
            ) {
                DB::afterCommit(static function () use ($disk, $path): void {
                    if (Storage::disk($disk)->exists($path)) {
                        Storage::disk($disk)->delete($path);
                    }
                });
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function scopeVisibleToBuyer(Builder $query): Builder
    {
        return $query->where('is_internal', false);
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function isInlinePreviewable(): bool
    {
        return in_array($this->mime_type, ClientAttachmentService::INLINE_MIMES, true);
    }

    public function humanSize(): string
    {
        return Number::fileSize(max(0, (int) $this->size_bytes));
    }

    public function urlForPanel(string $panel = 'admin', bool $download = false): string
    {
        $routeName = $panel === 'client' ? 'client.attachments.show' : 'admin.client-attachments.show';
        $params = ['attachment' => $this->id];
        if ($download) {
            $params['download'] = 1;
        }

        return route($routeName, $params);
    }
}
