<?php

namespace App\Providers;

use App\Filament\Shared\Icons;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use App\Observers\PublishingObserver;
use App\Policies\RecordPolicy;
use Filament\Pages\BasePage;
use Filament\Support\Facades\FilamentIcon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        FilamentIcon::register(Icons::aliases());
        BasePage::stickyFormActions();
        PostTranslation::observe(PublishingObserver::class);
        ProjectTranslation::observe(PublishingObserver::class);

        foreach (['User', 'Post', 'PostTranslation', 'Project', 'ProjectTranslation', 'Category', 'Tag', 'PublicationStatus', 'ProjectStatus', 'PublicationStatusTransition', 'Page', 'PageTranslation', 'Media', 'ContactMessage', 'Role', 'Permission', 'Setting', 'Activity'] as $model) {
            Gate::policy('App\\Models\\'.$model, RecordPolicy::class);
        }
    }
}
