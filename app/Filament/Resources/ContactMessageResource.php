<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\ContactMessage;

class ContactMessageResource extends RecordResource
{
    protected static ?string $model = ContactMessage::class;

    public static function getPages(): array
    {
        return [
            'index' => ContactMessageHandlers\ListRecords::route('/'),
            'create' => ContactMessageHandlers\CreateRecord::route('/create'),
            'edit' => ContactMessageHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
