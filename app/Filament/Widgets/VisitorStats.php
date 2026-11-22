<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\WebsiteVisitHandlers\ListRecords;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class VisitorStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected function getTablePage(): string
    {
        return ListRecords::class;
    }

    protected function getStats(): array
    {
        abort_unless(auth()->user()?->can('analytics.view'), 403);
        $query = $this->getPageTableQuery();

        return [
            Stat::make(__('analytics.requests'), (clone $query)->count())->description(__('analytics.filtered')),
            Stat::make(__('analytics.unique'), (clone $query)->where('is_bot', false)->distinct()->count('visitor_hash'))->description(__('analytics.unique_help')),
            Stat::make(__('analytics.content_views'), (clone $query)->where('is_counted', true)->count())->description(__('analytics.window_help')),
        ];
    }
}
