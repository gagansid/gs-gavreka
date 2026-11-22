<?php

namespace App\Filament\Resources\WebsiteVisitHandlers;

use App\Filament\Resources\WebsiteVisitResource;
use App\Filament\Widgets\VisitorStats;
use Filament\Pages\Concerns\ExposesTableToWidgets;

class ListRecords extends \App\Filament\Shared\ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = WebsiteVisitResource::class;

    public function getSubheading(): ?string
    {
        return __('analytics.explanation');
    }

    protected function getHeaderWidgets(): array
    {
        return [VisitorStats::class];
    }
}
