<?php

namespace App\Filament\Shared;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Tables\Table;

class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    use HasIconBreadcrumbs;

    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        return parent::table($table)->headerActions(static::getResource()::canCreate() ? [CreateAction::make()->label(__('ui.add'))->authorize(fn () => static::getResource()::canCreate())->createAnother(false)->modalSubmitActionLabel(__('filament-panels::resources/pages/edit-record.form.actions.save.label'))->icon('heroicon-o-plus')->modalWidth('3xl')] : []);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function getDefaultActionUrl(Action $action): ?string
    {
        if (in_array(class_basename(static::getResource()::getModel()), ['Category', 'Tag']) && ($action instanceof CreateAction || $action instanceof EditAction)) {
            return null;
        }

        return parent::getDefaultActionUrl($action);
    }
}
