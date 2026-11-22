<?php

namespace App\Models;

use App\Models\Concerns\HasAudit;
use App\Services\UserReferences;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    use HasAudit, HasFactory, HasRoles, HasUuids, Notifiable, SoftDeletes;

    protected $attributes = ['is_active' => true, 'locale' => 'id'];

    protected $fillable = ['name', 'email', 'password', 'locale', 'is_active', 'bio', 'avatar', 'website', 'github', 'linkedin'];

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_active' => 'boolean', 'app_authentication_secret' => 'encrypted', 'app_authentication_recovery_codes' => 'encrypted:array'];
    }

    protected static function booted(): void
    {
        static::updating(function ($user) {
            if ($user->isDirty('is_active') && ! $user->is_active && $user->isLastActiveOwner()) {
                throw ValidationException::withMessages(['data.is_active' => __('workflow.owner_required')]);
            }
        });
        static::deleting(function ($user) {
            if ($user->getRawOriginal('is_active') && $user->isLastActiveOwner()) {
                throw ValidationException::withMessages(['user' => __('workflow.owner_required')]);
            }
            if (! $user->isForceDeleting()) {
                return;
            }
            if ($references = UserReferences::for($user)) {
                throw ValidationException::withMessages(['user' => UserReferences::message($references)]);
            }
            // Private per-account working copies cannot be opened by anyone else; remove them explicitly.
            EditorDraft::where('user_id', $user->id)->delete();
        });
    }

    /** The recovery Owner cannot be deactivated, deleted or lose the role (see RoleAssignments). */
    public function isLastActiveOwner(): bool
    {
        return $this->hasRole('Owner') && ! static::role('Owner')->where('is_active', true)->whereKeyNot($this->getKey())->exists();
    }

    public function authoredPosts()
    {
        return $this->hasMany(Post::class, 'author_id');
    }

    public function authoredProjects()
    {
        return $this->hasMany(Project::class, 'author_id');
    }

    public function memberProjects()
    {
        return $this->belongsToMany(Project::class);
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(?string $secret): void
    {
        $this->forceFill(['app_authentication_secret' => $secret])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(?array $codes): void
    {
        $this->forceFill(['app_authentication_recovery_codes' => $codes])->save();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && ! $this->trashed() && $this->can('dashboard.access');
    }
}
