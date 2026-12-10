<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PageResource;
use App\Filament\Resources\PageTranslationResource;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\PostTranslationResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectTranslationResource;
use App\Filament\Shared\Concerns\HasAdminNavigation;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Services\OperationalHealth;
use App\Support\PlatformFeatures;
use Filament\Pages\Page;

/** Upcoming scheduled article/project translations, scoped by the same ownership rules as the resources. */
class ScheduledContent extends Page
{
    use HasAdminNavigation;
    use HasIconBreadcrumbs;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected string $view = 'filament.pages.scheduled-content';

    public static function canAccess(): bool
    {
        if (! PlatformFeatures::isAdminItemEnabled(static::class)) {
            return false;
        }

        $user = auth()->user();

        return (bool) ($user?->is_active && $user->can('dashboard.access') && ($user->can('posts.view') || $user->can('projects.view') || $user->can('pages.view')));
    }

    public static function getNavigationLabel(): string
    {
        return __('workspace.scheduled_title');
    }

    public function getTitle(): string
    {
        return __('workspace.scheduled_title');
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $overdueBefore = now()->subMinutes(OperationalHealth::SCHEDULE_OVERDUE_MINUTES);
        $rows = collect([
            ['kind' => 'blog', 'kind_label' => __('site.blog'), 'resource' => PostTranslationResource::class, 'parent' => PostResource::class, 'key' => 'post_id'],
            ['kind' => 'projects', 'kind_label' => __('site.projects'), 'resource' => ProjectTranslationResource::class, 'parent' => ProjectResource::class, 'key' => 'project_id'],
            ['kind' => 'pages', 'kind_label' => __('admin.models.Page'), 'resource' => PageTranslationResource::class, 'parent' => PageResource::class, 'key' => 'page_id'],
        ])->flatMap(fn ($type) => $type['resource']::canViewAny()
            ? $type['resource']::getEloquentQuery()->withoutTrashed()->whereHas('content')->whereHas('publicationStatus', fn ($q) => $q->where('code', 'scheduled'))
                ->with('content')->get()->map(fn ($t) => [
                    'title' => $t->title, 'locale' => $t->locale, 'kind' => $type['kind'], 'kind_label' => $type['kind_label'], 'scheduled_at' => $t->scheduled_at,
                    'overdue' => $t->scheduled_at?->lt($overdueBefore) ?? false,
                    'url' => $type['parent']::canEdit($t->content) ? $type['parent']::getUrl('edit', ['record' => $t->content]) : null,
                ])
            : collect())->sortBy('scheduled_at')->values();

        return ['rows' => $rows];
    }
}
