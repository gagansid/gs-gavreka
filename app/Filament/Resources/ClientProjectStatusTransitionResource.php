<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\ClientProjectStatusTransition;

class ClientProjectStatusTransitionResource extends RecordResource
{
    protected static ?string $model = ClientProjectStatusTransition::class;

    public static function getPages(): array
    {
        return [
            'index' => ClientProjectStatusTransitionHandlers\ListRecords::route('/'),
            'create' => ClientProjectStatusTransitionHandlers\CreateRecord::route('/create'),
            'edit' => ClientProjectStatusTransitionHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
