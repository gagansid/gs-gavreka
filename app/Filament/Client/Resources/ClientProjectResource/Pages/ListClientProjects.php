<?php

namespace App\Filament\Client\Resources\ClientProjectResource\Pages;

use App\Filament\Client\Resources\ClientProjectResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\Concerns\PersistsActiveTab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListClientProjects extends ListRecords
{
    use HasIconBreadcrumbs;
    use PersistsActiveTab;

    protected static string $resource = ClientProjectResource::class;

    public ?array $tableFilters = null;

    public ?string $tableGrouping = null;

    public $tableSearch = '';

    public ?string $tableSort = null;

    public ?string $activeTab = null;

    public function queryStringHandlesPagination(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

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
