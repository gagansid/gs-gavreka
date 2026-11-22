<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('editor_drafts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->string('content_type', 20);
            $t->string('record_key', 36);
            $t->longText('payload');
            $t->string('baseline', 64)->default('');
            $t->timestamps();
            $t->unique(['user_id', 'content_type', 'record_key']);
        });
        Schema::create('content_revisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('content_type', 20);
            $t->uuid('translation_id');
            $t->string('locale', 5);
            $t->longText('snapshot');
            $t->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
            $t->index(['content_type', 'translation_id', 'created_at']);
        });
        Schema::create('content_slug_aliases', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('content_type', 20);
            $t->uuid('translation_id');
            $t->string('locale', 5);
            $t->string('slug', 180);
            $t->timestamp('created_at');
            $t->unique(['content_type', 'locale', 'slug']);
        });
        Schema::create('contact_statuses', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code')->unique();
            $t->json('name');
            $t->timestamps();
            foreach (['created_by', 'updated_by', 'deleted_by'] as $key) {
                $t->foreignUuid($key)->nullable()->constrained('users')->nullOnDelete();
            }
            $t->softDeletes();
        });
        foreach (['new' => ['Baru', 'New'], 'in_progress' => ['Diproses', 'In progress'], 'resolved' => ['Selesai', 'Resolved']] as $code => $labels) {
            DB::table('contact_statuses')->insert(['id' => (string) Str::uuid7(), 'code' => $code, 'name' => json_encode(['id' => $labels[0], 'en' => $labels[1]]), 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::table('contact_messages', function (Blueprint $t) {
            $t->foreignUuid('contact_status_id')->nullable()->constrained('contact_statuses')->restrictOnDelete();
            $t->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->text('internal_notes')->nullable();
            $t->timestamp('resolved_at')->nullable();
        });
        DB::table('contact_messages')->update(['contact_status_id' => DB::table('contact_statuses')->where('code', 'new')->value('id')]);
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $t) {
            $t->dropConstrainedForeignId('contact_status_id');
            $t->dropConstrainedForeignId('assigned_to');
            $t->dropColumn(['internal_notes', 'resolved_at']);
        });
        Schema::dropIfExists('contact_statuses');
        Schema::dropIfExists('content_slug_aliases');
        Schema::dropIfExists('content_revisions');
        Schema::dropIfExists('editor_drafts');
    }
};
