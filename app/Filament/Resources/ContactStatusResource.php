<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\ContactStatus;

class ContactStatusResource extends RecordResource
{
    protected static ?string $model = ContactStatus::class;

    public static function getPages(): array
    {
        return [
            'index' => ContactStatusHandlers\ListRecords::route('/'),
            'create' => ContactStatusHandlers\CreateRecord::route('/create'),
            'edit' => ContactStatusHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
