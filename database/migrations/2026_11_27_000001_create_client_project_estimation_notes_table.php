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
        Schema::create('client_project_estimation_notes', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $t->foreignUuid('author_id')->constrained('users')->restrictOnDelete();
            $t->string('kind', 32)->default('buyer_request');
            $t->text('body');
            $t->bigInteger('amount_snapshot')->default(0);
            $t->string('currency', 3)->default('IDR');
            $this->audit($t);

            $t->index(['client_project_id', 'created_at'], 'cpen_project_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_project_estimation_notes');
    }
};
