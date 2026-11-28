<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_sender_accounts', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('name', 120);
            $t->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('from_name', 150);
            $t->string('from_address', 254);
            $t->string('reply_to_address', 254)->nullable();
            $t->boolean('use_custom_smtp')->default(false);
            $t->string('smtp_host', 255)->nullable();
            $t->unsignedSmallInteger('smtp_port')->nullable();
            $t->string('smtp_scheme', 16)->nullable();
            $t->string('smtp_username', 255)->nullable();
            $t->text('smtp_password')->nullable();
            $t->json('purposes')->nullable();
            $t->boolean('is_default')->default(false)->index();
            $t->boolean('is_active')->default(true)->index();
            $t->unsignedInteger('sort_order')->default(10);
            $t->timestamps();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->softDeletes();

            $t->index(['is_active', 'is_default', 'sort_order'], 'msa_active_default_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_sender_accounts');
    }
};
