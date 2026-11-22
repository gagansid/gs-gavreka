<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Additive: contact follow-up statuses become a managed master like publication/project statuses. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_statuses', function (Blueprint $t) {
            $t->text('description')->nullable();
            $t->string('color')->default('gray');
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
        });
        foreach (['new' => ['info', 0], 'in_progress' => ['warning', 1], 'resolved' => ['success', 2]] as $code => [$color, $order]) {
            DB::table('contact_statuses')->where('code', $code)->update(['color' => $color, 'sort_order' => $order]);
        }
    }

    public function down(): void
    {
        Schema::table('contact_statuses', function (Blueprint $t) {
            $t->dropColumn(['description', 'color', 'sort_order', 'is_active']);
        });
    }
};
