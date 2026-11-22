<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Additive: keeps the original publication date (UTC) when content is archived and republished. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['post_translations', 'project_translations'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->timestamp('first_published_at')->nullable()->after('published_at');
            });
            DB::table($table)->whereNotNull('published_at')->whereNull('first_published_at')->update(['first_published_at' => DB::raw('published_at')]);
        }
    }

    public function down(): void
    {
        foreach (['post_translations', 'project_translations'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('first_published_at');
            });
        }
    }
};
