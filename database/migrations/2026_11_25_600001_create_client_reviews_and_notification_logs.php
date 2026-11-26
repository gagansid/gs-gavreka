<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_project_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('overall_rating');
            $table->unsignedTinyInteger('quality_rating')->nullable();
            $table->unsignedTinyInteger('communication_rating')->nullable();
            $table->unsignedTinyInteger('timeliness_rating')->nullable();
            $table->unsignedTinyInteger('transparency_rating')->nullable();
            $table->text('public_comment')->nullable();
            $table->text('private_feedback')->nullable();
            $table->boolean('allow_public_display')->default(false);
            $table->string('display_name', 150)->nullable();
            $table->string('display_role', 150)->nullable();
            $table->boolean('is_approved_for_public')->default(false)->index();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('admin_reply')->nullable();
            $table->foreignUuid('admin_replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('admin_replied_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['client_project_id', 'user_id'], 'cpr_project_user_unique');
            $table->index(['overall_rating', 'created_at'], 'cpr_rating_created_idx');
        });

        // Technical append-only delivery log (no soft delete, no PII/email addresses, no secrets).
        Schema::create('client_notification_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('event', 64)->index();
            $table->string('channel', 20);
            $table->uuid('notifiable_id')->index();
            $table->uuid('client_project_id')->nullable()->index();
            $table->string('dedupe_key', 120)->nullable()->unique();
            $table->string('status', 20);
            $table->string('error_class', 120)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['event', 'channel', 'status'], 'cnl_event_channel_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_notification_logs');
        Schema::dropIfExists('client_project_reviews');
    }
};
