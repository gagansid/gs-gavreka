<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function audit(Blueprint $t): void
    {
        $t->timestamps();
        $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        $t->softDeletes();
    }

    public function up(): void
    {
        Schema::create('client_milestones', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->string('title');
            $t->text('description')->nullable();
            $t->integer('sort_order')->default(0);
            $t->unsignedTinyInteger('weight_percent')->nullable();
            $t->date('due_date')->nullable();
            $t->foreignUuid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('milestone_status_id')->constrained('client_milestone_statuses')->restrictOnDelete();
            $this->audit($t);

            $t->index(['client_project_id', 'sort_order']);
        });

        Schema::create('client_checklist_items', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->foreignUuid('client_milestone_id')->nullable()->constrained('client_milestones')->nullOnDelete();
            $t->string('title');
            $t->text('description')->nullable();
            $t->integer('sort_order')->default(0);
            $t->foreignUuid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('is_completed')->default(false);
            $t->timestamp('completed_at')->nullable();
            $t->foreignUuid('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('buyer_check_status', 20)->default('pending');
            $t->timestamp('buyer_checked_at')->nullable();
            $t->foreignUuid('buyer_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('buyer_check_note')->nullable();
            $this->audit($t);

            $t->index(['client_project_id', 'client_milestone_id', 'sort_order'], 'cci_proj_mile_sort_idx');
        });

        Schema::create('client_progress_updates', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->foreignUuid('client_milestone_id')->nullable()->constrained('client_milestones')->nullOnDelete();
            $t->foreignUuid('author_id')->constrained('users')->restrictOnDelete();
            $t->string('title');
            $t->longText('body_markdown');
            $t->string('preview_url', 500)->nullable();
            $t->boolean('requires_buyer_check')->default(false);
            $t->timestamp('published_at');
            $this->audit($t);

            $t->index(['client_project_id', 'created_at']);
        });

        Schema::create('client_progress_comments', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->string('commentable_type', 80);
            $t->uuid('commentable_id');
            $t->foreignUuid('author_id')->constrained('users')->restrictOnDelete();
            $t->text('body');
            $t->boolean('is_internal')->default(false);
            $t->boolean('is_revision_request')->default(false);
            $t->timestamp('resolved_at')->nullable();
            $t->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('edited_at')->nullable();
            $this->audit($t);

            $t->index(['commentable_type', 'commentable_id', 'is_internal', 'created_at'], 'cpc_commentable_internal_created_idx');
            $t->index(['client_project_id', 'is_internal', 'created_at'], 'cpc_project_internal_created_idx');
        });

        Schema::create('client_project_revisions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->foreignUuid('client_milestone_id')->nullable()->constrained('client_milestones')->nullOnDelete();
            $t->foreignUuid('source_comment_id')->nullable()->constrained('client_progress_comments')->nullOnDelete();
            $t->unsignedSmallInteger('round_number');
            $t->text('summary');
            $t->foreignUuid('requested_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('resolution_note')->nullable();
            $this->audit($t);

            $t->index(['client_project_id', 'round_number']);
        });

        Schema::create('client_attachments', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->string('attachable_type', 80);
            $t->uuid('attachable_id');
            $t->string('disk', 32)->default('client_private');
            $t->string('path', 255);
            $t->string('original_name', 255);
            $t->string('mime_type', 120);
            $t->unsignedBigInteger('size_bytes');
            $t->string('sha256', 64);
            $t->boolean('is_internal')->default(false);
            $t->foreignUuid('uploaded_by')->constrained('users')->restrictOnDelete();
            $this->audit($t);

            $t->index(['attachable_type', 'attachable_id'], 'ca_attachable_idx');
            $t->index(['client_project_id', 'is_internal', 'created_at'], 'ca_project_internal_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_attachments');
        Schema::dropIfExists('client_project_revisions');
        Schema::dropIfExists('client_progress_comments');
        Schema::dropIfExists('client_progress_updates');
        Schema::dropIfExists('client_checklist_items');
        Schema::dropIfExists('client_milestones');
    }
};
