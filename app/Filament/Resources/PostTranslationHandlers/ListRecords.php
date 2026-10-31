<?php

namespace App\Filament\Resources\PostTranslationHandlers;

use App\Filament\Resources\PostTranslationResource;
use Filament\Actions\CreateAction;

class ListRecords extends \Filament\Resources\Pages\ListRecords
{
    protected static string $resource = PostTranslationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
