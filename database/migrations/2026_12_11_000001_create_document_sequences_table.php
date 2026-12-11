<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('document_sequences')) {
            return;
        }

        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('scope_key', 96);
            $table->string('period_key', 32);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['scope_key', 'period_key'], 'document_sequences_scope_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
