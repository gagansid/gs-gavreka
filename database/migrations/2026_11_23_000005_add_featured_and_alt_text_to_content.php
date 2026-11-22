<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive: manual featured order (1–3 per type) and per-locale alt text for cover and gallery images. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts', 'projects'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->unsignedTinyInteger('featured_order')->nullable();
                $t->json('cover_alt')->nullable();
                if ($table === 'projects') {
                    $t->json('gallery_alt')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn(['featured_order', 'cover_alt']));
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['featured_order', 'cover_alt', 'gallery_alt']));
    }
};
