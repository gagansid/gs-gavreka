<?php

use Database\Seeders\ClientProjectMastersSeeder;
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
        foreach (['client_invitation_statuses', 'client_milestone_statuses', 'client_payment_statuses'] as $table) {
            Schema::create($table, function (Blueprint $t): void {
                $t->uuid('id')->primary();
                $t->string('code')->unique();
                $t->json('name');
                $t->string('color')->default('gray');
                $t->unsignedInteger('sort_order')->default(0);
                $t->boolean('is_active')->default(true);
                $t->boolean('is_system')->default(false);
                $this->audit($t);
            });
        }

        Schema::create('client_project_statuses', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('code')->unique();
            $t->json('name');
            $t->json('description')->nullable();
            $t->string('color')->default('gray');
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_system')->default(false);
            $t->boolean('is_visible_to_buyer')->default(true);
            $this->audit($t);
        });

        Schema::create('client_project_status_transitions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('from_status_id')->constrained('client_project_statuses')->restrictOnDelete();
            $t->foreignUuid('to_status_id')->constrained('client_project_statuses')->restrictOnDelete();
            $t->string('permission');
            $t->string('allowed_actor', 20)->default('internal');
            $this->audit($t);
            // Explicit name: the generated one exceeds MySQL's 64-character identifier limit.
            $t->unique(['from_status_id', 'to_status_id'], 'client_status_transitions_from_to_unique');
        });

        (new ClientProjectMastersSeeder)->run();
    }

    public function down(): void
    {
        foreach ([
            'client_payment_statuses',
            'client_milestone_statuses',
            'client_project_status_transitions',
            'client_project_statuses',
            'client_invitation_statuses',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
