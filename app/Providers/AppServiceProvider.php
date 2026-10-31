<?php

namespace App\Providers;

use App\Filament\Shared\Icons;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use App\Observers\PublishingObserver;
use App\Policies\RecordPolicy;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\BasePage;
use Filament\Schemas\Components\Form;
use Filament\Support\Enums\Alignment;
use Filament\Support\Facades\FilamentIcon;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Enums\FiltersResetActionPosition;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        FilamentIcon::register(Icons::aliases());
        BasePage::stickyFormActions(false);
        Form::configureUsing(fn ($form) => $form->extraAttributes(['novalidate' => true]));
        Select::configureUsing(fn ($field) => $field->native(false));
        DateTimePicker::configureUsing(fn ($field) => $field->native(false)->suffixIcon('heroicon-o-calendar-days'));
        Table::configureUsing(fn ($table) => $table->filtersLayout(FiltersLayout::AboveContentCollapsible)->deferFilters()->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 3])->filtersResetActionPosition(FiltersResetActionPosition::Footer)->paginated([5, 10, 25, 50, 100])->extremePaginationLinks()->searchPlaceholder(__('ui.search')));
        Action::configureUsing(function ($action) {
            $action->modalFooterActionsAlignment(Alignment::End);
            if ($action instanceof CreateAction) {
                $action->label(__('ui.add'))->icon('heroicon-o-plus');
            }
        });
        PostTranslation::observe(PublishingObserver::class);
        ProjectTranslation::observe(PublishingObserver::class);

        foreach (['User', 'Post', 'PostTranslation', 'Project', 'ProjectTranslation', 'Category', 'Tag', 'PublicationStatus', 'ProjectStatus', 'PublicationStatusTransition', 'Page', 'PageTranslation', 'Media', 'ContactMessage', 'Role', 'Permission', 'Setting', 'Activity'] as $model) {
            Gate::policy('App\\Models\\'.$model, RecordPolicy::class);
        }
    }
}
