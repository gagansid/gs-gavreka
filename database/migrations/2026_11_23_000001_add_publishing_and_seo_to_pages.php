<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: custom pages get a slug per locale (unique among active translations, see TrashedSlugs), the
 * same publication workflow as articles/projects, and SEO fields. Existing pages become Published with
 * slug = code, so /id/about and /id/privacy keep working unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $t) {
            $t->string('share_image')->nullable();
        });
        Schema::table('page_translations', function (Blueprint $t) {
            $t->string('slug', 180)->nullable()->after('title');
            $t->string('trashed_key', 36)->default('')->after('slug');
            $t->foreignUuid('publication_status_id')->nullable()->after('body')->constrained('publication_statuses')->restrictOnDelete();
            $t->timestamp('scheduled_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('first_published_at')->nullable();
            $t->string('seo_title')->nullable();
            $t->text('seo_description')->nullable();
        });
        $published = DB::table('publication_statuses')->where('code', 'published')->value('id');
        foreach (DB::table('page_translations')->join('pages', 'pages.id', '=', 'page_translations.page_id')
            ->select('page_translations.id', 'page_translations.created_at', 'page_translations.deleted_at', 'pages.code', 'pages.deleted_at as page_deleted_at')->get() as $row) {
            DB::table('page_translations')->where('id', $row->id)->update([
                'slug' => str_replace('_', '-', $row->code),
                'trashed_key' => $row->deleted_at || $row->page_deleted_at ? $row->id : '',
                'publication_status_id' => $published,
                'published_at' => $published ? ($row->created_at ?? now()) : null,
                'first_published_at' => $published ? ($row->created_at ?? now()) : null,
            ]);
        }
        Schema::table('page_translations', function (Blueprint $t) {
            $t->unique(['locale', 'slug', 'trashed_key']);
            $t->index(['locale', 'publication_status_id', 'published_at'], 'page_translations_public_index');
        });
    }

    public function down(): void
    {
        Schema::table('page_translations', function (Blueprint $t) {
            $t->dropUnique(['locale', 'slug', 'trashed_key']);
            $t->dropIndex('page_translations_public_index');
            $t->dropConstrainedForeignId('publication_status_id');
            $t->dropColumn(['slug', 'trashed_key', 'scheduled_at', 'published_at', 'first_published_at', 'seo_title', 'seo_description']);
        });
        Schema::table('pages', function (Blueprint $t) {
            $t->dropColumn('share_image');
        });
    }
};
