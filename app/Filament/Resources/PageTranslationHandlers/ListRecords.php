<?php

namespace App\Filament\Resources\PageTranslationHandlers;

use App\Filament\Resources\PageTranslationResource;
use Filament\Actions\CreateAction;

class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    protected static string $resource = PageTranslationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
