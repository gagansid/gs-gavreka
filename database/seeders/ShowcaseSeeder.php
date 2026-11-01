<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ProjectTranslation;
use App\Models\PublicationStatus;
use App\Models\Tag;
use App\Models\User;
use App\Services\RelationAudit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Showcase projects describing the systems in ~/dev/project, with bilingual content, project
 * categories, shared tags, and illustrated cover/gallery images (database/seeders/showcase).
 *
 * Not part of DatabaseSeeder. Run explicitly:
 *   php artisan db:seed --class=ShowcaseSeeder
 * Idempotent: matches by slug, updates existing showcase records, never deletes anything.
 * Records found in the Trash are left untouched and reported.
 */
class ShowcaseSeeder extends Seeder
{
    private const IMAGE_SOURCE = __DIR__.'/showcase/images';

    private const IMAGE_TARGET = 'images/showcase';

    public function run(): void
    {
        $author = User::role('Owner')->where('is_active', true)->orderBy('created_at')->first()
            ?? throw new RuntimeException('Create an active Owner first (php artisan gavreka:create-owner).');

        DB::transaction(function () use ($author) {
            $categories = $this->categories();
            $tags = $this->tags();
            foreach (ShowcaseContent::projects() as $data) {
                $this->project($data, $author, $categories, $tags);
            }
        });
    }

    /** @return array<string, Category> */
    private function categories(): array
    {
        $out = [];
        foreach (ShowcaseContent::categories() as $slug => $name) {
            $existing = Category::withTrashed()->where('type', 'project')->where('slug', $slug)->first();
            if ($existing?->trashed()) {
                $this->command?->warn("Kategori [$slug] ada di Sampah; dilewati.");

                continue;
            }
            $out[$slug] = Category::updateOrCreate(['type' => 'project', 'slug' => $slug], ['name' => $name]);
        }

        return $out;
    }

    /** @return array<string, Tag> */
    private function tags(): array
    {
        $out = [];
        foreach (ShowcaseContent::tags() as $slug => $name) {
            $existing = Tag::withTrashed()->where('slug', $slug)->first();
            if ($existing?->trashed()) {
                $this->command?->warn("Tag [$slug] ada di Sampah; dilewati.");

                continue;
            }
            $out[$slug] = Tag::updateOrCreate(['slug' => $slug], ['name' => $name]);
        }

        return $out;
    }

    private function image(string $file): string
    {
        $source = self::IMAGE_SOURCE.'/'.$file.'.webp';
        if (! is_file($source)) {
            throw new RuntimeException("Missing showcase image: $source (run node database/seeders/showcase/render/render.mjs)");
        }
        $path = self::IMAGE_TARGET.'/'.$file.'.webp';
        Storage::disk('public')->put($path, file_get_contents($source), 'public');

        return $path;
    }

    private function project(array $data, User $author, array $categories, array $tags): void
    {
        $slugs = array_column($data['translations'], 'slug', 'locale');
        $existing = ProjectTranslation::withTrashed()
            ->where(fn ($q) => collect($slugs)->each(fn ($slug, $locale) => $q->orWhere(fn ($x) => $x->where('locale', $locale)->where('slug', $slug))))
            ->with(['content' => fn ($q) => $q->withTrashed()])->get();
        if ($existing->contains(fn ($t) => $t->trashed() || $t->content?->trashed())) {
            $this->command?->warn("Proyek [{$slugs['id']}] ada di Sampah; dilewati.");

            return;
        }
        $project = $existing->first()?->content ?? new Project(['author_id' => $author->id]);
        $before = $project->exists ? RelationAudit::snapshot($project) : [];

        $project->fill([
            'category_id' => ($categories[$data['category']] ?? null)?->id,
            'project_status_id' => ProjectStatus::where('code', $data['status'])->value('id'),
            'cover_image' => $this->image($data['image'].'-cover'),
            'gallery' => array_map(fn ($n) => $this->image($data['image'].'-'.$n), [1, 2, 3]),
            'technologies' => $data['technologies'],
            'demo_url' => $data['demo_url'] ?? null,
            'repository_url' => $data['repository_url'] ?? null,
        ])->save();

        $project->tags()->sync(collect($data['tags'])->map(fn ($slug) => ($tags[$slug] ?? null)?->id)->filter()->all());
        $project->members()->syncWithoutDetaching([$project->author_id]);

        $published = PublicationStatus::where('code', 'published')->value('id');
        foreach ($data['translations'] as $translation) {
            $record = $project->translations()->firstOrNew(['locale' => $translation['locale']]);
            $record->fill($translation);
            // New versions go straight to published; existing ones keep their current workflow status.
            if (! $record->exists) {
                $record->publication_status_id = $published;
            }
            $record->save();
        }

        RelationAudit::record($project->fresh(), $before);
        $this->command?->info("Proyek [{$slugs['id']}] siap.");
    }
}
