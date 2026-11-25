<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->index();
            $table->timestamp('phone_verified_at')->nullable();
            $table->text('account_recovery_codes')->nullable();
            $table->timestamp('account_recovery_codes_generated_at')->nullable();
        });

        Schema::create('account_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 16);
            $table->string('target', 255);
            $table->string('code_hash');
            $table->string('token_hash', 64)->nullable()->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'channel', 'consumed_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_verifications');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['phone']);
            $table->dropColumn([
                'phone',
                'phone_verified_at',
                'account_recovery_codes',
                'account_recovery_codes_generated_at',
            ]);
        });
    }
};
