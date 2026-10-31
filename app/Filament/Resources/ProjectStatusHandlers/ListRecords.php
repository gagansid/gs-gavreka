<?php

namespace App\Filament\Resources\ProjectStatusHandlers;

use App\Filament\Resources\ProjectStatusResource;
use Filament\Actions\CreateAction;

class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    protected static string $resource = ProjectStatusResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
