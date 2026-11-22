<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive and portable (SQLite/MySQL/MariaDB): trashed_key is '' for active translations and the row id
 * while the translation or its parent sits in Trash. The unique index (locale, slug, trashed_key) therefore
 * only blocks duplicate slugs among active records; restoring resolves any conflict (TrashedSlugs).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['post' => 'posts', 'project' => 'projects'] as $type => $parents) {
            $table = $type.'_translations';
            Schema::table($table, function (Blueprint $t) {
                $t->string('trashed_key', 36)->default('')->after('slug');
            });
            DB::table($table)->whereNotNull('deleted_at')->update(['trashed_key' => DB::raw('id')]);
            DB::table($table)->whereIn($type.'_id', DB::table($parents)->whereNotNull('deleted_at')->select('id'))->update(['trashed_key' => DB::raw('id')]);
            Schema::table($table, function (Blueprint $t) {
                $t->unique(['locale', 'slug', 'trashed_key']);
            });
            Schema::table($table, function (Blueprint $t) {
                $t->dropUnique(['locale', 'slug']);
            });
        }
    }

    public function down(): void
    {
        // Restoring the global unique index fails while active and trashed rows share a slug; resolve those first.
        foreach (['post', 'project'] as $type) {
            Schema::table($type.'_translations', function (Blueprint $t) {
                $t->unique(['locale', 'slug']);
                $t->dropUnique(['locale', 'slug', 'trashed_key']);
                $t->dropColumn('trashed_key');
            });
        }
    }
};
