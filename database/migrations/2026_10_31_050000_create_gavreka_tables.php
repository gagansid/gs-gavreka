<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function audit(Blueprint $t): void
    {
        $t->timestamps();
        $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignUuid('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        $t->softDeletes();
    }

    public function up(): void
    {
        foreach (['publication_statuses', 'project_statuses'] as $name) {
            Schema::create($name, function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('code')->unique();
                $t->json('name');
                $t->text('description')->nullable();
                $t->string('color')->default('gray');
                $t->unsignedInteger('sort_order')->default(0);
                $t->boolean('is_active')->default(true);
                $t->boolean('is_system')->default(false);
                $this->audit($t);
            });
        }
        Schema::create('publication_status_transitions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('from_status_id')->constrained('publication_statuses')->restrictOnDelete();
            $t->foreignUuid('to_status_id')->constrained('publication_statuses')->restrictOnDelete();
            $t->string('permission');
            $this->audit($t);
            // Explicit name: the generated one exceeds MySQL's 64-character identifier limit.
            $t->unique(['from_status_id', 'to_status_id'], 'pub_status_transitions_from_to_unique');
        });
        Schema::create('categories', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->json('name');
            $t->string('slug');
            $this->audit($t);
            $t->unique(['type', 'slug']);
        });
        Schema::create('tags', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->json('name');
            $t->string('slug')->unique();
            $this->audit($t);
        });
        Schema::create('posts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('author_id')->constrained('users')->restrictOnDelete();
            $t->foreignUuid('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $t->string('cover_image')->nullable();
            $this->audit($t);
        });
        Schema::create('projects', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('author_id')->constrained('users')->restrictOnDelete();
            $t->foreignUuid('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $t->foreignUuid('project_status_id')->constrained('project_statuses')->restrictOnDelete();
            $t->string('cover_image')->nullable();
            $t->string('demo_url')->nullable();
            $t->string('repository_url')->nullable();
            $t->json('technologies')->nullable();
            $this->audit($t);
        });
        foreach (['post', 'project'] as $type) {
            Schema::create($type.'_translations', function (Blueprint $t) use ($type) {
                $t->uuid('id')->primary();
                $t->foreignUuid($type.'_id')->constrained($type.'s')->cascadeOnDelete();
                $t->string('locale', 5);
                $t->string('title');
                $t->string('slug');
                $t->text('excerpt')->nullable();
                $t->longText('body')->nullable();
                $t->foreignUuid('publication_status_id')->constrained('publication_statuses')->restrictOnDelete();
                $t->timestamp('scheduled_at')->nullable()->index();
                $t->timestamp('published_at')->nullable();
                $t->text('review_notes')->nullable();
                $t->string('seo_title')->nullable();
                $t->text('seo_description')->nullable();
                $this->audit($t);
                $t->unique([$type.'_id', 'locale']);
                $t->unique(['locale', 'slug']);
            });
        }
        Schema::create('taggables', function (Blueprint $t) {
            $t->foreignUuid('tag_id')->constrained()->cascadeOnDelete();
            $t->uuidMorphs('taggable');
            $t->unique(['tag_id', 'taggable_id', 'taggable_type']);
        });
        Schema::create('project_user', function (Blueprint $t) {
            $t->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['project_id', 'user_id']);
        });
        Schema::create('pages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code')->unique();
            $this->audit($t);
        });
        Schema::create('page_translations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('page_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 5);
            $t->string('title');
            $t->longText('body')->nullable();
            $this->audit($t);
            $t->unique(['page_id', 'locale']);
        });
        Schema::create('media', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('name');
            $t->string('path');
            $t->string('alt')->nullable();
            $this->audit($t);
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('group');
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->boolean('is_secret')->default(false);
            $this->audit($t);
        });
        Schema::create('contact_messages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('email');
            $t->string('subject');
            $t->text('message');
            $t->timestamp('read_at')->nullable();
            $this->audit($t);
        });
    }

    public function down(): void
    {
        foreach (['contact_messages', 'settings', 'media', 'page_translations', 'pages', 'project_user', 'taggables', 'project_translations', 'post_translations', 'projects', 'posts', 'tags', 'categories', 'publication_status_transitions', 'project_statuses', 'publication_statuses'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
