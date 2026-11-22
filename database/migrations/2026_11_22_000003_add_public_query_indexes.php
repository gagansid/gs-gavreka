<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive indexes for public listings (published() + locale + date ordering) and the publish scheduler.
 * Parent lookups are already covered by the unique (parent_id, locale) index.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['post_translations', 'project_translations'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->index(['locale', 'publication_status_id', 'published_at'], $t->getTable().'_public_index');
                $t->index(['locale', 'first_published_at'], $t->getTable().'_public_order_index');
                $t->index(['publication_status_id', 'scheduled_at'], $t->getTable().'_schedule_index');
            });
        }
    }

    public function down(): void
    {
        foreach (['post_translations', 'project_translations'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex($table.'_public_index');
                $t->dropIndex($table.'_public_order_index');
                $t->dropIndex($table.'_schedule_index');
            });
        }
    }
};
