<?php

namespace App\Filament\Resources\PublicationStatusHandlers;

use App\Filament\Resources\PublicationStatusResource;
use Filament\Actions\CreateAction;

class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    protected static string $resource = PublicationStatusResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
