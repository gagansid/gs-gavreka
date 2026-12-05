<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activity_log')) {
            Schema::table('activity_log', function (Blueprint $table): void {
                $table->index('created_at', 'al_created_at_idx');
                $table->index('event', 'al_event_idx');
            });
        }

        if (Schema::hasTable('client_project_buyers')) {
            Schema::table('client_project_buyers', function (Blueprint $table): void {
                $table->index(['user_id', 'accepted_at', 'revoked_at'], 'cpb_user_active_idx');
            });
        }

        if (Schema::hasTable('client_payment_transactions')) {
            Schema::table('client_payment_transactions', function (Blueprint $table): void {
                $table->index(['status', 'expires_at'], 'cptx_status_expires_idx');
            });
        }

        if (Schema::hasTable('client_payment_terms')) {
            Schema::table('client_payment_terms', function (Blueprint $table): void {
                $table->index(['payment_status_id', 'paid_mode', 'currency'], 'cpt_status_mode_curr_idx');
            });
        }

        if (Schema::hasTable('queue_job_runs')) {
            Schema::table('queue_job_runs', function (Blueprint $table): void {
                $table->index('finished_at', 'qjr_finished_at_idx');
                $table->index(['queue_status_id', 'last_heartbeat_at'], 'qjr_status_heartbeat_idx');
            });
        }

        if (Schema::hasTable('website_visits')) {
            Schema::table('website_visits', function (Blueprint $table): void {
                $table->index(['content_type', 'content_id', 'is_bot', 'visitor_hash'], 'wv_content_bot_visitor_idx');
            });
        }

        if (Schema::hasTable('page_translations')) {
            Schema::table('page_translations', function (Blueprint $table): void {
                $table->index(['publication_status_id', 'scheduled_at'], 'page_translations_schedule_index');
            });
        }

        if (Schema::hasTable('contact_messages')) {
            Schema::table('contact_messages', function (Blueprint $table): void {
                $table->index('read_at', 'cm_read_at_idx');
                $table->index('created_at', 'cm_created_at_idx');
            });
        }

        if (Schema::hasTable('content_slug_aliases')) {
            Schema::table('content_slug_aliases', function (Blueprint $table): void {
                $table->index(['content_type', 'translation_id'], 'csa_content_translation_idx');
            });
        }

        if (Schema::hasTable('client_project_revisions')) {
            Schema::table('client_project_revisions', function (Blueprint $table): void {
                $table->index(['client_project_id', 'resolved_at'], 'cprev_project_resolved_idx');
            });
        }

        if (Schema::hasTable('client_checklist_items')) {
            Schema::table('client_checklist_items', function (Blueprint $table): void {
                $table->index(['client_project_id', 'is_completed', 'buyer_check_status'], 'cci_proj_comp_check_idx');
            });
        }

        if (Schema::hasTable('jobs')) {
            Schema::table('jobs', function (Blueprint $table): void {
                $table->index(['queue', 'reserved_at', 'available_at'], 'jobs_queue_res_avail_idx');
            });
        }

        if (Schema::hasTable('client_notification_logs')) {
            Schema::table('client_notification_logs', function (Blueprint $table): void {
                $table->index('created_at', 'cnl_created_at_idx');
            });
        }

        if (Schema::hasTable('client_payment_webhook_logs')) {
            Schema::table('client_payment_webhook_logs', function (Blueprint $table): void {
                $table->index('received_at', 'cpwl_received_at_idx');
            });
        }
    }

    public function down(): void
    {
        $drops = [
            'activity_log' => ['al_created_at_idx', 'al_event_idx'],
            'client_project_buyers' => ['cpb_user_active_idx'],
            'client_payment_transactions' => ['cptx_status_expires_idx'],
            'client_payment_terms' => ['cpt_status_mode_curr_idx'],
            'queue_job_runs' => ['qjr_finished_at_idx', 'qjr_status_heartbeat_idx'],
            'website_visits' => ['wv_content_bot_visitor_idx'],
            'page_translations' => ['page_translations_schedule_index'],
            'contact_messages' => ['cm_read_at_idx', 'cm_created_at_idx'],
            'content_slug_aliases' => ['csa_content_translation_idx'],
            'client_project_revisions' => ['cprev_project_resolved_idx'],
            'client_checklist_items' => ['cci_proj_comp_check_idx'],
            'jobs' => ['jobs_queue_res_avail_idx'],
            'client_notification_logs' => ['cnl_created_at_idx'],
            'client_payment_webhook_logs' => ['cpwl_received_at_idx'],
        ];

        foreach ($drops as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($indexes): void {
                foreach ($indexes as $index) {
                    $table->dropIndex($index);
                }
            });
        }
    }
};
