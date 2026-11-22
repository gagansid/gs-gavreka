<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Managed header/footer links. The backfill reproduces the links that were written in the template. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('navigation_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('location', 20);
            $t->string('link_type', 10);
            $t->string('route_name', 40)->nullable();
            $t->foreignUuid('page_id')->nullable()->constrained('pages')->nullOnDelete();
            $t->string('url', 255)->nullable();
            $t->json('label')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('new_tab')->default(false);
            $t->timestamps();
            foreach (['created_by', 'updated_by', 'deleted_by'] as $key) {
                $t->foreignUuid($key)->nullable()->constrained('users')->nullOnDelete();
            }
            $t->softDeletes();
            $t->index(['location', 'is_active', 'sort_order']);
        });
        // Fresh databases get the default menu from SiteSeeder; existing installations are backfilled here.
        $about = DB::table('pages')->where('code', 'about')->whereNull('deleted_at')->value('id');
        if (! $about) {
            return;
        }
        $aboutLabel = json_encode(['id' => 'Tentang', 'en' => 'About']);
        $rows = [
            ['header', 'route', 'home', null], ['header', 'page', null, $about], ['header', 'route', 'projects', null], ['header', 'route', 'blog', null],
            ['footer', 'page', null, $about], ['footer', 'route', 'projects', null], ['footer', 'route', 'blog', null], ['footer', 'route', 'search', null], ['footer', 'route', 'feed', null],
        ];
        $order = ['header' => 0, 'footer' => 0];
        foreach ($rows as [$location, $type, $route, $page]) {
            if ($type === 'page' && ! $page) {
                continue;
            }
            DB::table('navigation_items')->insert(['id' => (string) Str::uuid7(), 'location' => $location, 'link_type' => $type, 'route_name' => $route, 'page_id' => $page,
                'label' => $type === 'page' ? $aboutLabel : null, 'sort_order' => ($order[$location] += 10), 'is_active' => true, 'new_tab' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('navigation_items');
    }
};
