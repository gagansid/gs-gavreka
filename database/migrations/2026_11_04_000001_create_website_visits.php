<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamp('visited_at')->index();
            $table->string('path', 1024);
            $table->string('route_name', 64);
            $table->string('locale', 2);
            $table->string('content_type', 12)->nullable();
            $table->uuid('content_id')->nullable();
            $table->uuid('translation_id')->nullable();
            $table->string('title')->nullable();
            $table->text('ip_address');
            $table->char('ip_hash', 64)->index();
            $table->char('visitor_hash', 64)->index();
            $table->char('counted_key', 64)->nullable()->unique();
            $table->boolean('is_counted')->default(false);
            $table->boolean('is_bot')->default(false);
            $table->boolean('is_local')->default(false);
            $table->string('browser', 64);
            $table->string('browser_version', 32)->nullable();
            $table->string('os', 64);
            $table->string('device', 16);
            $table->string('user_agent', 1024)->nullable();
            $table->string('accept_language', 255)->nullable();
            $table->string('referrer_host', 255)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('country', 128)->nullable();
            $table->string('region', 128)->nullable();
            $table->string('city', 128)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->string('geo_status', 16)->default('unavailable');
            $table->index(['content_type', 'content_id', 'visited_at'], 'visits_content_date');
            $table->index(['is_bot', 'visited_at']);
        });
        foreach (['posts', 'projects'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('view_count')->default(0));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('website_visits');
        foreach (['posts', 'projects'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('view_count'));
        }
    }
};
