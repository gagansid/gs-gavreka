<?php

namespace App\Filament\Shared;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\Concerns\PersistsActiveTab;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Shared list page. Table state (search, filters, sort, tab, grouping, page) lives in Livewire only:
 * the properties are redeclared without Filament's #[Url] attributes, so nothing reaches the address bar.
 */
class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    use HasIconBreadcrumbs;
    use PersistsActiveTab;

    public ?array $tableFilters = null;

    public ?string $tableGrouping = null;

    public $tableSearch = '';

    public ?string $tableSort = null;

    public ?string $activeTab = null;

    /** Livewire would otherwise mirror ?page= into the URL. */
    public function queryStringHandlesPagination(): array
    {
        return [];
    }

    public function table(Table $table): Table
    {
        $resource = static::getResource();
        $configured = parent::table($table);

        if ($configured->getEmptyStateDescription() === null && $resource::canCreate()) {
            $configured->emptyStateDescription(__('admin.empty_create_hint', ['label' => AdminDefaults::singular($resource::getModel())]));
        }

        return $configured
            ->headerActions($resource::canCreate() ? [
                CreateAction::make()
                    ->authorize(fn () => $resource::canCreate())
                    ->modalWidth(in_array(class_basename($resource::getModel()), ['Category', 'Tag'], true) ? '2xl' : '3xl'),
            ] : []);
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

    /** After deleting the last row of the final page, fall back to the last page that still has rows. */
    protected function paginateTableQuery(Builder $query): Paginator|CursorPaginator
    {
        $records = parent::paginateTableQuery($query);

        if ($records instanceof LengthAwarePaginator && $records->total() > 0 && $records->currentPage() > $records->lastPage()) {
            $this->setPage($records->lastPage(), $this->getTablePaginationPageName());

            return parent::paginateTableQuery($query);
        }

        return $records;
    }
}
