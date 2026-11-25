<?php

namespace App\Filament\Resources\ClientProjectHandlers;

use App\Filament\Resources\ClientProjectResource;
use Filament\Actions\CreateAction;
use Filament\Tables\Table;

class ListRecords extends \App\Filament\Shared\ListRecords
{
    protected static string $resource = ClientProjectResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->headerActions(
            ClientProjectResource::canCreate()
                ? [CreateAction::make()->authorize(fn (): bool => ClientProjectResource::canCreate())]
                : [],
        );
    }
}
