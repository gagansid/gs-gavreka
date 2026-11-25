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
        Schema::create('buyer_profiles', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('user_id')->unique()->constrained('users')->restrictOnDelete();
            $t->string('company_name', 180)->nullable();
            $t->string('job_title', 120)->nullable();
            $t->string('phone', 32)->nullable();
            $t->text('billing_address')->nullable();
            $t->string('tax_id', 64)->nullable();
            $t->text('internal_notes')->nullable();
            $this->audit($t);
        });

        Schema::create('buyer_handlers', function (Blueprint $t): void {
            $t->foreignUuid('buyer_profile_id')->constrained('buyer_profiles')->cascadeOnDelete();
            $t->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $t->boolean('is_primary')->default(false);
            $t->timestamps();

            $t->unique(['buyer_profile_id', 'user_id']);
            $t->index('user_id');
        });

        Schema::create('client_invitations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('email', 254)->index();
            $t->string('buyer_name', 150);
            $t->string('company_name', 180)->nullable();
            $t->string('job_title', 120)->nullable();
            $t->string('token_hash', 64)->unique();
            $t->uuid('client_project_id')->nullable()->index();
            $t->foreignUuid('buyer_profile_id')->nullable()->constrained('buyer_profiles')->nullOnDelete();
            $t->foreignUuid('invited_by')->constrained('users')->restrictOnDelete();
            $t->foreignUuid('invitation_status_id')->constrained('client_invitation_statuses')->restrictOnDelete();
            $t->string('locale', 5)->default('id');
            $t->boolean('is_existing_buyer')->default(false);
            $t->string('delivery_status', 24)->default('pending');
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->json('assigned_handler_ids')->nullable();
            $this->audit($t);

            $t->index(['invitation_status_id', 'expires_at']);
        });

        Schema::create('client_project_buyers', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('client_project_id')->index();
            $t->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignUuid('invitation_id')->nullable()->constrained('client_invitations')->nullOnDelete();
            $t->foreignUuid('invited_by')->constrained('users')->restrictOnDelete();
            $t->boolean('is_primary_buyer')->default(true);
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $this->audit($t);

            $t->unique(['client_project_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_project_buyers');
        Schema::dropIfExists('client_invitations');
        Schema::dropIfExists('buyer_handlers');
        Schema::dropIfExists('buyer_profiles');
    }
};
