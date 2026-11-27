<?php

use Database\Seeders\ErrorLogMastersSeeder;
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
        Schema::create('error_severities', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('code', 32)->unique();
            $t->json('name');
            $t->json('description')->nullable();
            $t->string('color', 24)->default('gray');
            $t->string('icon', 80)->default('heroicon-o-exclamation-circle');
            $t->unsignedSmallInteger('weight')->default(100)->index();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_system')->default(false);
            $this->audit($t);
        });

        Schema::create('error_statuses', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('code', 32)->unique();
            $t->json('name');
            $t->json('description')->nullable();
            $t->string('color', 24)->default('gray');
            $t->string('icon', 80)->default('heroicon-o-exclamation-circle');
            $t->boolean('is_closed')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_system')->default(false);
            $this->audit($t);
        });

        Schema::create('system_error_logs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('reference_code', 32)->unique();
            $t->string('fingerprint', 64)->index();
            $t->foreignUuid('error_severity_id')->constrained('error_severities')->restrictOnDelete();
            $t->foreignUuid('error_status_id')->constrained('error_statuses')->restrictOnDelete();
            $t->unsignedSmallInteger('severity_weight')->default(100)->index();
            $t->string('source', 32)->default('system')->index();
            $t->string('category', 32)->default('unknown')->index();
            $t->string('exception_class', 255)->nullable();
            $t->string('error_code', 64)->nullable();
            $t->unsignedSmallInteger('http_status')->nullable()->index();
            $t->string('title', 255);
            $t->text('message');
            $t->string('file_path', 500)->nullable();
            $t->unsignedInteger('file_line')->nullable();
            $t->longText('stack_trace')->nullable();
            $t->string('request_method', 16)->nullable();
            $t->text('request_url')->nullable();
            $t->string('route_name', 255)->nullable();
            $t->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('user_name_snapshot', 255)->nullable();
            $t->text('ip_address')->nullable();
            $t->string('ip_hash', 64)->nullable()->index();
            $t->string('user_agent', 512)->nullable();
            $t->json('context')->nullable();
            $t->string('environment', 32)->default('production');
            $t->string('php_version', 32)->nullable();
            $t->string('laravel_version', 32)->nullable();
            $t->string('suggestion_rule', 64)->nullable();
            $t->string('suggestion_confidence', 16)->nullable();
            $t->json('suggestion_params')->nullable();
            $t->unsignedBigInteger('occurrence_count')->default(1);
            $t->timestamp('first_occurred_at')->index();
            $t->timestamp('last_occurred_at')->index();
            $t->boolean('is_regressed')->default(false)->index();
            $t->unsignedInteger('reopened_count')->default(0);
            $t->timestamp('reopened_at')->nullable();
            $t->timestamp('last_notified_at')->nullable();
            $t->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->text('resolution_notes')->nullable();
            $this->audit($t);

            $t->index(['error_status_id', 'severity_weight', 'last_occurred_at'], 'sel_status_sev_last_idx');
            $t->index(['source', 'last_occurred_at'], 'sel_source_last_idx');
            $t->index(['fingerprint', 'deleted_at'], 'sel_fingerprint_deleted_idx');
        });

        Schema::create('system_error_occurrences', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('system_error_log_id')->constrained('system_error_logs')->cascadeOnDelete();
            $t->timestamp('occurred_at')->index();
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->string('request_method', 16)->nullable();
            $t->text('request_url')->nullable();
            $t->string('route_name', 255)->nullable();
            $t->uuid('user_id')->nullable()->index();
            $t->string('user_name_snapshot', 255)->nullable();
            $t->text('ip_address')->nullable();
            $t->string('user_agent', 512)->nullable();
            $t->text('message_excerpt')->nullable();
            $t->json('context')->nullable();

            $t->index(['system_error_log_id', 'occurred_at'], 'seo_log_occurred_idx');
        });

        (new ErrorLogMastersSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('system_error_occurrences');
        Schema::dropIfExists('system_error_logs');
        Schema::dropIfExists('error_statuses');
        Schema::dropIfExists('error_severities');
    }
};
