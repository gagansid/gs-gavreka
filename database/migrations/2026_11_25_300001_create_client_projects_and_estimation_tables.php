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
        Schema::create('client_projects', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('code', 32)->unique();
            $t->foreignUuid('buyer_profile_id')->constrained('buyer_profiles')->restrictOnDelete();
            $t->foreignUuid('portfolio_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->string('title');
            $t->text('summary')->nullable();
            $t->longText('scope_markdown')->nullable();
            $t->string('currency', 3)->default('IDR');
            $t->bigInteger('initial_amount')->default(0);
            $t->bigInteger('discount_amount')->default(0);
            $t->decimal('tax_percent', 5, 2)->default(0);
            $t->bigInteger('active_total_amount')->default(0);
            $t->foreignUuid('client_project_status_id')->constrained('client_project_statuses')->restrictOnDelete();
            $t->date('estimated_start_date')->nullable();
            $t->date('estimated_end_date')->nullable();
            $t->unsignedSmallInteger('revision_limit')->nullable();
            $t->unsignedSmallInteger('revision_count')->default(0);
            $t->timestamp('estimation_sent_at')->nullable();
            $t->timestamp('estimation_approved_at')->nullable();
            $t->foreignUuid('estimation_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('estimation_adjustment_note')->nullable();
            $t->text('status_reason')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->text('internal_notes')->nullable();
            $this->audit($t);

            $t->index(['client_project_status_id', 'deleted_at']);
            $t->index(['buyer_profile_id', 'deleted_at']);
        });

        Schema::create('client_project_assignees', function (Blueprint $t): void {
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $t->boolean('is_primary')->default(false);
            $t->string('project_role_label', 60)->nullable();
            $t->timestamps();

            $t->unique(['client_project_id', 'user_id']);
            $t->index('user_id');
        });

        Schema::create('client_project_items', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->string('title');
            $t->text('description')->nullable();
            $t->decimal('quantity', 10, 2)->default(1);
            $t->string('unit', 30)->nullable();
            $t->bigInteger('unit_price')->default(0);
            $t->bigInteger('subtotal')->default(0);
            $t->integer('sort_order')->default(0);
            $this->audit($t);

            $t->index(['client_project_id', 'sort_order']);
        });

        Schema::create('client_project_addendums', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->string('title');
            $t->text('description');
            $t->bigInteger('amount_delta')->default(0);
            $t->integer('days_delta')->default(0);
            $t->string('status', 20)->default('proposed');
            $t->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->text('decision_note')->nullable();
            $this->audit($t);

            $t->index(['client_project_id', 'status']);
        });

        Schema::table('client_invitations', function (Blueprint $t): void {
            $t->foreign('client_project_id')->references('id')->on('client_projects')->nullOnDelete();
        });

        Schema::table('client_project_buyers', function (Blueprint $t): void {
            $t->foreign('client_project_id')->references('id')->on('client_projects')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('client_project_buyers', function (Blueprint $t): void {
            $t->dropForeign(['client_project_id']);
        });

        Schema::table('client_invitations', function (Blueprint $t): void {
            $t->dropForeign(['client_project_id']);
        });

        Schema::dropIfExists('client_project_addendums');
        Schema::dropIfExists('client_project_items');
        Schema::dropIfExists('client_project_assignees');
        Schema::dropIfExists('client_projects');
    }
};
