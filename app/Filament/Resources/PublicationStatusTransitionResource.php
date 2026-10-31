<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\PublicationStatusTransition;

class PublicationStatusTransitionResource extends RecordResource
{
    protected static ?string $model = PublicationStatusTransition::class;

    public static function getPages(): array
    {
        return [
            'index' => PublicationStatusTransitionHandlers\ListRecords::route('/'),
            'create' => PublicationStatusTransitionHandlers\CreateRecord::route('/create'),
            'edit' => PublicationStatusTransitionHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
