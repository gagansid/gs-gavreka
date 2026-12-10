<?php

namespace App\Models;

use App\Filament\Shared\RoleAssignments;
use App\Models\Concerns\HasAudit;
use App\Services\UserReferences;
use App\Support\PlatformFeatures;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasAvatar
{
    use HasAudit, HasFactory, HasRoles, HasUuids, Notifiable, SoftDeletes;

    protected $attributes = ['is_active' => true, 'locale' => 'id'];

    protected $fillable = ['name', 'email', 'phone', 'password', 'locale', 'is_active', 'bio', 'avatar', 'website', 'github', 'linkedin'];

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes', 'account_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'account_recovery_codes' => 'encrypted:array',
            'account_recovery_codes_generated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function ($user) {
            if ($user->isDirty('phone')) {
                $user->phone = filled($user->phone) ? (self::normalizePhone((string) $user->phone) ?? trim((string) $user->phone)) : null;
            }
        });
        static::updating(function ($user) {
            $actor = auth()->user();
            if (
                $actor instanceof self
                && (string) $actor->getKey() !== (string) $user->getKey()
                && ($user->isDirty('password') || $user->isDirty('email') || $user->isDirty('phone') || $user->isDirty('is_active'))
                && ! RoleAssignments::canManageUser($actor, $user)
            ) {
                throw ValidationException::withMessages(['user' => __('workflow.user_escalation_denied')]);
            }
            if ($user->isDirty('is_active') && ! $user->is_active && $user->isLastActiveOwner()) {
                throw ValidationException::withMessages(['data.is_active' => __('workflow.owner_required')]);
            }
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            if ($user->isDirty('phone')) {
                $user->phone_verified_at = null;
            }
            if (($user->isDirty('password') || $user->isDirty('email') || ($user->isDirty('is_active') && ! $user->is_active)) && ! $user->isDirty('remember_token')) {
                $user->remember_token = Str::random(60);
            }
        });
        static::updated(function (self $user): void {
            $deactivated = $user->wasChanged('is_active') && ! $user->is_active;
            $credentialsChanged = $user->wasChanged('password') || $user->wasChanged('email');
            if (! $deactivated && ! $credentialsChanged) {
                return;
            }

            $preserveCurrentSession = ! $deactivated
                && auth()->check()
                && (string) auth()->id() === (string) $user->getKey()
                && app()->bound('session.store');

            $user->evictDatabaseSessions($preserveCurrentSession ? session()->getId() : null);
        });
        static::deleted(function (self $user): void {
            $user->evictDatabaseSessions();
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

    /**
     * Excludes external client portal Buyer accounts from public/CMS queries.
     */
    public function scopeNotBuyer(Builder $query): Builder
    {
        return $query
            ->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', 'Buyer'))
            ->whereDoesntHave('roles.permissions', fn (Builder $p) => $p->where('name', 'client_portal.access'))
            ->whereDoesntHave('permissions', fn (Builder $p) => $p->where('name', 'client_portal.access'))
            ->whereDoesntHave('buyerProfile');
    }

    /**
     * Restricts queries strictly to internal dashboard staff accounts (never Buyer portal accounts).
     */
    public function scopeInternalStaff(Builder $query): Builder
    {
        return $query
            ->notBuyer()
            ->where(function (Builder $q): void {
                $q->whereHas('roles.permissions', fn (Builder $p) => $p->where('name', 'dashboard.access'))
                    ->orWhereHas('permissions', fn (Builder $p) => $p->where('name', 'dashboard.access'));
            });
    }

    public function isBuyerAccount(): bool
    {
        return $this->hasRole('Buyer')
            || $this->can('client_portal.access')
            || $this->buyerProfile()->withTrashed()->exists();
    }

    public function evictDatabaseSessions(?string $exceptSessionId = null): void
    {
        $sessionTable = (string) config('session.table', 'sessions');
        if (config('session.driver') !== 'database' || $sessionTable === '' || ! Schema::hasTable($sessionTable)) {
            return;
        }

        $query = DB::table($sessionTable)->where('user_id', $this->getKey());
        if (filled($exceptSessionId)) {
            $query->where('id', '!=', $exceptSessionId);
        }
        $query->delete();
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

    public function buyerProfile()
    {
        return $this->hasOne(BuyerProfile::class);
    }

    public function handledBuyers()
    {
        return $this->belongsToMany(BuyerProfile::class, 'buyer_handlers', 'user_id', 'buyer_profile_id')
            ->withPivot(['is_primary'])
            ->withTimestamps();
    }

    public function clientProjectMemberships()
    {
        return $this->hasMany(ClientProjectBuyer::class, 'user_id');
    }

    public function assignedClientProjects()
    {
        return $this->belongsToMany(ClientProject::class, 'client_project_assignees', 'user_id', 'client_project_id')
            ->withPivot(['is_primary', 'project_role_label'])
            ->withTimestamps();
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

    public function getFilamentAvatarUrl(): ?string
    {
        return filled($this->avatar) ? asset('storage/'.ltrim($this->avatar, '/')) : null;
    }

    public static function normalizePhone(?string $raw): ?string
    {
        $cleaned = preg_replace('/[\s\-\(\)\.]+/', '', trim((string) $raw));
        if ($cleaned === '' || $cleaned === null) {
            return null;
        }
        if (str_starts_with($cleaned, '00')) {
            $cleaned = '+'.substr($cleaned, 2);
        } elseif (str_starts_with($cleaned, '0')) {
            $cleaned = '+62'.substr($cleaned, 1);
        } elseif (! str_starts_with($cleaned, '+') && preg_match('/^[1-9]\d{7,14}$/', $cleaned)) {
            $cleaned = '+'.$cleaned;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $cleaned) ? $cleaned : null;
    }

    public function hasVerifiedEmailAddress(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function hasVerifiedPhone(): bool
    {
        return filled($this->phone) && $this->phone_verified_at !== null;
    }

    public function remainingAccountRecoveryCodesCount(): int
    {
        return count($this->account_recovery_codes ?? []);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active || $this->trashed()) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->can('dashboard.access'),
            'client' => PlatformFeatures::clientProjects() && $this->can('client_portal.access'),
            default => false,
        };
    }
}
