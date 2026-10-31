<?php

namespace App\Filament\Resources\ProjectTranslationHandlers;

use App\Filament\Resources\ProjectTranslationResource;
use Filament\Actions\CreateAction;

class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    protected static string $resource = ProjectTranslationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
