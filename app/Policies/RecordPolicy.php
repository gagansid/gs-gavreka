<?php

namespace App\Policies;

use App\Filament\Shared\RoleAssignments;
use App\Models\Activity;
use App\Models\BusinessModel;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RecordPolicy
{
    public static function prefix(string $class): string
    {
        if (is_subclass_of($class, BusinessModel::class)) {
            $declared = $class::permissionPrefix();
            if (is_string($declared) && $declared !== '') {
                return $declared;
            }
        }

        return match (class_basename($class)) {
            'Post','PostTranslation' => 'posts', 'Project','ProjectTranslation' => 'projects',
            'Category','Tag' => 'taxonomy','PublicationStatus','ProjectStatus','ContactStatus','ErrorSeverity','ErrorStatus','PublicationStatusTransition','ClientInvitationStatus','ClientProjectStatus','ClientProjectStatusTransition','ClientMilestoneStatus','ClientPaymentStatus' => 'statuses',
            'Page','PageTranslation','NavigationItem' => 'pages','ContactMessage','ContactReply' => 'messages','Activity' => 'audit',
            'BuyerProfile' => 'buyers','ClientInvitation' => 'client_invitations',
            'ClientProject','ClientProjectItem','ClientProjectAddendum' => 'client_projects',
            'ClientPaymentTerm','ClientPaymentTransaction','ClientPaymentSubmission' => 'client_payments',
            'ClientProjectReview' => 'client_reviews',
            'PaymentGateway' => 'settings.payment',
            'Role','Permission' => 'access','Setting' => 'settings','Media' => 'media','User' => 'users', default => 'restricted',
        };
    }

    public function before(User $user, string $ability, mixed $model = null): ?bool
    {
        if ($ability === 'create' && is_string($model)) {
            return $this->create($user, $model);
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('dashboard.access');
    }

    public function view(User $u, Model $m): bool
    {
        return $u->can(self::prefix($m::class).'.view') && $this->owns($u, $m);
    }

    public function create(User $u, ?string $model = null): bool
    {
        if ($model === null || ! $u->is_active || $u->trashed() || ! $u->can('dashboard.access')) {
            return false;
        }
        if (in_array(class_basename($model), ['ContactMessage', 'Activity', 'Setting', 'Permission'], true)) {
            return false;
        }

        return $u->can(self::prefix($model).'.create');
    }

    public function update(User $u, Model $m): bool
    {
        $prefix = self::prefix($m::class);
        if (! $u->can($prefix.'.update') || ! $this->owns($u, $m)) {
            return false;
        }
        if ($m instanceof User) {
            if ($m->hasRole('Owner') && ! $u->hasRole('Owner')) {
                return false;
            }
            if (! RoleAssignments::canManageUser($u, $m) && ! $u->can('access.update')) {
                return false;
            }
        }
        if (($m instanceof Post || $m instanceof Project) && ! $u->can('publication.publish') && $m->translations()->whereHas('publicationStatus', fn ($q) => $q->whereIn('code', ['published', 'scheduled']))->exists()) {
            return false;
        }
        if (method_exists($m, 'publicationStatus') && in_array($m->publicationStatus?->code, ['published', 'scheduled'], true) && ! $u->can('publication.publish')) {
            return false;
        }

        return ! $m instanceof Activity && ! $m instanceof Setting;
    }

    public function delete(User $u, Model $m): bool
    {
        if ($m instanceof Activity || $m instanceof Setting) {
            return false;
        }
        if ($m instanceof Role && $m->name === 'Owner') {
            return false;
        }
        if ($m instanceof User && ($m->id === $u->id || ! RoleAssignments::canManageUser($u, $m))) {
            return false;
        }
        if (($m->is_system ?? false)) {
            return false;
        }

        return $u->can(self::prefix($m::class).'.delete') && $this->owns($u, $m);
    }

    public function restore(User $u, Model $m): bool
    {
        if ($m instanceof User && ! RoleAssignments::canManageUser($u, $m)) {
            return false;
        }

        return $u->can(self::prefix($m::class).'.restore') && $this->owns($u, $m);
    }

    public function forceDelete(User $u, Model $m): bool
    {
        if ($m instanceof Activity || $m instanceof Setting || ($m->is_system ?? false) || ($m instanceof Role && $m->name === 'Owner') || ($m instanceof User && ($m->id === $u->id || ! RoleAssignments::canManageUser($u, $m)))) {
            return false;
        }

        return $m->trashed() && $u->can(self::prefix($m::class).'.force_delete') && $this->owns($u, $m);
    }

    public function owns(User $u, Model $m): bool
    {
        $prefix = self::prefix($m::class);
        if ($u->can($prefix.'.view_all')) {
            return true;
        }
        if ($m instanceof PostTranslation || $m instanceof ProjectTranslation) {
            return $m->content && $this->owns($u, $m->content);
        }
        if ($m instanceof Project) {
            return $m->author_id === $u->id || $m->members()->whereKey($u->id)->exists();
        }
        if ($m instanceof Post) {
            return $m->author_id === $u->id;
        }
        if ($m instanceof Media) {
            return $m->owner_id === $u->id;
        }

        return ! in_array($prefix, ['posts', 'projects', 'media']);
    }
}
