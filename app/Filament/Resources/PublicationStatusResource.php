<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\PublicationStatus;

class PublicationStatusResource extends RecordResource
{
    protected static ?string $model = PublicationStatus::class;

    public static function getPages(): array
    {
        return [
            'index' => PublicationStatusHandlers\ListRecords::route('/'),
            'create' => PublicationStatusHandlers\CreateRecord::route('/create'),
            'edit' => PublicationStatusHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
