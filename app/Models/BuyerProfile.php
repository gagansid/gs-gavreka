<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class BuyerProfile extends BusinessModel
{
    protected static function booted(): void
    {
        static::deleting(function (self $profile): void {
            if ($profile->isForceDeleting() && $profile->clientProjects()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['buyer' => __('workflow.record_used')]);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function handlers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'buyer_handlers', 'buyer_profile_id', 'user_id')
            ->withPivot(['is_primary'])
            ->withTimestamps();
    }

    public function clientProjects(): HasMany
    {
        return $this->hasMany(ClientProject::class, 'buyer_profile_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(ClientInvitation::class, 'buyer_profile_id');
    }

    public function projectBuyers(): HasMany
    {
        return $this->hasMany(ClientProjectBuyer::class, 'user_id', 'user_id');
    }

    public function primaryHandler(): ?User
    {
        $handlers = $this->relationLoaded('handlers') ? $this->handlers : $this->handlers()->get();

        return $handlers->first(fn (User $handler): bool => (bool) ($handler->pivot?->is_primary ?? false));
    }

    public function getDisplayNameAttribute(): string
    {
        $name = $this->user?->name ?? $this->id;

        return filled($this->company_name) ? $name.' ('.$this->company_name.')' : $name;
    }
}
