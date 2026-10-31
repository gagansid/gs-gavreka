<?php

namespace App\Filament\Resources\ContactMessageHandlers;

use App\Filament\Resources\ContactMessageResource;
use Filament\Actions\CreateAction;

class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    protected static string $resource = ContactMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
