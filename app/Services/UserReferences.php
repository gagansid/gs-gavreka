<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lists the records that still point at a user. Physical deletion is blocked while any remain so
 * authorship, project credit, assignments, revision actors and audit columns never dangle or get
 * silently nulled. Private working copies (editor_drafts) are the only rows removed with the user.
 */
class UserReferences
{
    /** Tables carrying created_by/updated_by/deleted_by audit columns. */
    public const AUDIT_TABLES = [
        'users', 'roles', 'permissions', 'publication_statuses', 'project_statuses', 'publication_status_transitions',
        'client_invitation_statuses', 'client_project_statuses', 'client_project_status_transitions', 'client_milestone_statuses', 'client_payment_statuses',
        'categories', 'tags', 'posts', 'projects', 'post_translations', 'project_translations', 'pages', 'page_translations',
        'media', 'settings', 'contact_messages', 'contact_statuses', 'contact_replies', 'navigation_items',
    ];

    /** @return array<int, string> reference kinds, e.g. ['content', 'project_membership'] */
    public static function for(User $user): array
    {
        $id = $user->getKey();
        $checks = [
            'content' => fn () => DB::table('posts')->where('author_id', $id)->exists() || DB::table('projects')->where('author_id', $id)->exists(),
            'media' => fn () => DB::table('media')->where('owner_id', $id)->exists(),
            'project_membership' => fn () => DB::table('project_user')->where('user_id', $id)->exists(),
            'contact_assignment' => fn () => DB::table('contact_messages')->where('assigned_to', $id)->exists(),
            'revisions' => fn () => DB::table('content_revisions')->where('actor_id', $id)->exists(),
            'audit' => fn () => self::auditReferenced($id),
        ];

        return array_keys(array_filter(array_map(fn ($check) => $check(), $checks)));
    }

    private static function auditReferenced(string $id): bool
    {
        foreach (self::AUDIT_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $query = DB::table($table)->where(fn ($q) => $q->where('created_by', $id)->orWhere('updated_by', $id)->orWhere('deleted_by', $id));
            if ($table === 'users') {
                $query->where('id', '!=', $id);
            }
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    public static function message(array $kinds): string
    {
        return __('workflow.user_referenced', ['references' => collect($kinds)->map(fn ($kind) => __('workflow.user_references.'.$kind))->join(', ')]);
    }
}
