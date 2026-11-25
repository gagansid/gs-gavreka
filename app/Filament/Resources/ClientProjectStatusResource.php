<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\ClientProjectStatus;

class ClientProjectStatusResource extends RecordResource
{
    protected static ?string $model = ClientProjectStatus::class;

    public static function getPages(): array
    {
        return [
            'index' => ClientProjectStatusHandlers\ListRecords::route('/'),
            'create' => ClientProjectStatusHandlers\CreateRecord::route('/create'),
            'edit' => ClientProjectStatusHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
