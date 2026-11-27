<?php

use Database\Seeders\QueueMastersSeeder;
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
        Schema::create('queue_channels', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('code', 32)->unique();
            $t->string('queue_name', 48)->index();
            $t->json('name');
            $t->json('description')->nullable();
            $t->string('color', 24)->default('gray');
            $t->string('icon', 80)->default('heroicon-o-queue-list');
            $t->unsignedSmallInteger('priority')->default(50)->index();
            $t->unsignedSmallInteger('default_max_tries')->default(3);
            $t->unsignedInteger('default_timeout_seconds')->default(120);
            $t->json('backoff_seconds')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_system')->default(false);
            $this->audit($t);
        });

        Schema::create('queue_statuses', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('code', 32)->unique();
            $t->json('name');
            $t->json('description')->nullable();
            $t->string('color', 24)->default('gray');
            $t->string('icon', 80)->default('heroicon-o-clock');
            $t->boolean('is_terminal')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_system')->default(false);
            $this->audit($t);
        });

        Schema::create('queue_job_runs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('reference_code', 32)->unique();
            $t->foreignUuid('queue_channel_id')->constrained('queue_channels')->restrictOnDelete();
            $t->foreignUuid('queue_status_id')->constrained('queue_statuses')->restrictOnDelete();
            $t->string('connection', 48)->default('database');
            $t->string('queue_name', 48)->default('default')->index();
            $t->string('laravel_job_id', 64)->nullable()->index();
            $t->string('laravel_job_uuid', 64)->nullable()->index();
            $t->string('batch_id', 64)->nullable()->index();
            $t->uuid('parent_run_id')->nullable()->index();
            $t->string('job_class', 255)->index();
            $t->string('display_name', 255);
            $t->string('subject_type', 120)->nullable();
            $t->string('subject_id', 64)->nullable();
            $t->string('subject_label', 255)->nullable();
            $t->unsignedSmallInteger('priority')->default(50);
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedSmallInteger('max_tries')->default(3);
            $t->unsignedInteger('timeout_seconds')->default(120);
            $t->unsignedTinyInteger('progress_percent')->default(0);
            $t->unsignedInteger('processed_items')->default(0);
            $t->unsignedInteger('total_items')->nullable();
            $t->string('current_step', 255)->nullable();
            $t->json('payload_summary')->nullable();
            $t->json('result_summary')->nullable();
            $t->longText('retry_spec')->nullable();
            $t->string('error_class', 255)->nullable();
            $t->text('error_message')->nullable();
            $t->longText('error_trace')->nullable();
            $t->string('failed_job_uuid', 64)->nullable()->index();
            $t->foreignUuid('system_error_log_id')->nullable()->constrained('system_error_logs')->nullOnDelete();
            $t->boolean('is_cancellation_requested')->default(false);
            $t->string('worker_host', 120)->nullable();
            $t->unsignedBigInteger('duration_ms')->nullable();
            $t->foreignUuid('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('triggered_by_name', 255)->nullable();
            $t->timestamp('queued_at')->index();
            $t->timestamp('available_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->text('cancellation_reason')->nullable();
            $t->timestamp('last_heartbeat_at')->nullable()->index();
            $t->timestamp('last_notified_at')->nullable();
            $this->audit($t);

            $t->index(['queue_status_id', 'queued_at'], 'qjr_status_queued_idx');
            $t->index(['queue_channel_id', 'queue_status_id', 'queued_at'], 'qjr_chan_status_queued_idx');
            $t->index(['batch_id', 'queued_at'], 'qjr_batch_queued_idx');
            $t->index(['deleted_at', 'queued_at'], 'qjr_deleted_queued_idx');
        });

        Schema::create('queue_job_events', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('queue_job_run_id')->constrained('queue_job_runs')->cascadeOnDelete();
            $t->string('event_type', 32)->index();
            $t->unsignedSmallInteger('attempt')->default(0);
            $t->unsignedTinyInteger('progress_percent')->default(0);
            $t->string('message', 500);
            $t->json('context')->nullable();
            $t->timestamp('occurred_at')->index();

            $t->index(['queue_job_run_id', 'occurred_at'], 'qje_run_occurred_idx');
        });

        (new QueueMastersSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_job_events');
        Schema::dropIfExists('queue_job_runs');
        Schema::dropIfExists('queue_statuses');
        Schema::dropIfExists('queue_channels');
    }
};
