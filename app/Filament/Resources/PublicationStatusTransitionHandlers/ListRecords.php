<?php

namespace App\Filament\Resources\PublicationStatusTransitionHandlers;

use App\Filament\Resources\PublicationStatusTransitionResource;
use Filament\Actions\CreateAction;

class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    protected static string $resource = PublicationStatusTransitionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
