<?php

namespace App\Services;

use App\Models\User;
use App\Support\ModelRegistry;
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
        'buyer_profiles', 'client_invitations', 'client_project_buyers',
        'client_projects', 'client_project_items', 'client_project_addendums', 'client_project_estimation_notes',
        'client_milestones', 'client_checklist_items', 'client_progress_updates', 'client_progress_comments', 'client_project_revisions', 'client_attachments',
        'payment_gateways', 'client_payment_terms', 'client_payment_transactions', 'client_payment_submissions', 'client_project_reviews',
        'categories', 'tags', 'posts', 'projects', 'post_translations', 'project_translations', 'pages', 'page_translations',
        'media', 'settings', 'contact_messages', 'contact_statuses', 'contact_replies', 'navigation_items',
        'error_severities', 'error_statuses', 'system_error_logs',
        'queue_channels', 'queue_statuses', 'queue_job_runs',
        'mail_sender_accounts',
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
            'buyer_profile' => fn () => Schema::hasTable('buyer_profiles') && DB::table('buyer_profiles')->where('user_id', $id)->exists(),
            'buyer_handler' => fn () => Schema::hasTable('buyer_handlers') && DB::table('buyer_handlers')->where('user_id', $id)->exists(),
            'client_invitations' => fn () => Schema::hasTable('client_invitations') && DB::table('client_invitations')->where(fn ($q) => $q->where('invited_by', $id)->orWhere('revoked_by', $id))->exists(),
            'client_project_buyers' => fn () => Schema::hasTable('client_project_buyers') && DB::table('client_project_buyers')->where(fn ($q) => $q->where('user_id', $id)->orWhere('invited_by', $id)->orWhere('revoked_by', $id))->exists(),
            'client_project_assignees' => fn () => Schema::hasTable('client_project_assignees') && DB::table('client_project_assignees')->where('user_id', $id)->exists(),
            'client_project_approvals' => fn () => Schema::hasTable('client_projects') && DB::table('client_projects')->where('estimation_approved_by', $id)->exists(),
            'client_addendum_decisions' => fn () => Schema::hasTable('client_project_addendums') && DB::table('client_project_addendums')->where('decided_by', $id)->exists(),
            'client_estimation_notes' => fn () => Schema::hasTable('client_project_estimation_notes') && DB::table('client_project_estimation_notes')->where('author_id', $id)->exists(),
            'client_milestones' => fn () => Schema::hasTable('client_milestones') && DB::table('client_milestones')->where('assignee_id', $id)->exists(),
            'client_checklist_items' => fn () => Schema::hasTable('client_checklist_items') && DB::table('client_checklist_items')->where(fn ($q) => $q->where('assignee_id', $id)->orWhere('completed_by', $id)->orWhere('buyer_checked_by', $id))->exists(),
            'client_progress_updates' => fn () => Schema::hasTable('client_progress_updates') && DB::table('client_progress_updates')->where('author_id', $id)->exists(),
            'client_progress_comments' => fn () => Schema::hasTable('client_progress_comments') && DB::table('client_progress_comments')->where(fn ($q) => $q->where('author_id', $id)->orWhere('resolved_by', $id))->exists(),
            'client_project_revisions' => fn () => Schema::hasTable('client_project_revisions') && DB::table('client_project_revisions')->where(fn ($q) => $q->where('requested_by', $id)->orWhere('resolved_by', $id))->exists(),
            'client_attachments' => fn () => Schema::hasTable('client_attachments') && DB::table('client_attachments')->where('uploaded_by', $id)->exists(),
            'client_payment_terms' => fn () => Schema::hasTable('client_payment_terms') && DB::table('client_payment_terms')->where('verified_by', $id)->exists(),
            'client_payment_transactions' => fn () => Schema::hasTable('client_payment_transactions') && DB::table('client_payment_transactions')->where('initiated_by', $id)->exists(),
            'client_payment_submissions' => fn () => Schema::hasTable('client_payment_submissions') && DB::table('client_payment_submissions')->where(fn ($q) => $q->where('submitted_by', $id)->orWhere('reviewed_by', $id))->exists(),
            'client_project_reviews' => fn () => Schema::hasTable('client_project_reviews') && DB::table('client_project_reviews')->where(fn ($q) => $q->where('user_id', $id)->orWhere('approved_by', $id)->orWhere('admin_replied_by', $id))->exists(),
            'error_log_assignments' => fn () => Schema::hasTable('system_error_logs') && DB::table('system_error_logs')->where(fn ($q) => $q->where('assigned_to', $id)->orWhere('resolved_by', $id))->exists(),
            'queue_job_runs' => fn () => Schema::hasTable('queue_job_runs') && DB::table('queue_job_runs')->where('triggered_by', $id)->exists(),
            'mail_sender_accounts' => fn () => Schema::hasTable('mail_sender_accounts') && DB::table('mail_sender_accounts')->where('user_id', $id)->exists(),
            'audit' => fn () => self::auditReferenced($id),
        ];

        return array_keys(array_filter(array_map(fn ($check) => $check(), $checks)));
    }

    private static function auditReferenced(string $id): bool
    {
        foreach (ModelRegistry::auditTables() as $table) {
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
