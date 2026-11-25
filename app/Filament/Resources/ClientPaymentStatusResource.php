<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\ClientPaymentStatus;

class ClientPaymentStatusResource extends RecordResource
{
    protected static ?string $model = ClientPaymentStatus::class;

    public static function getPages(): array
    {
        return [
            'index' => ClientPaymentStatusHandlers\ListRecords::route('/'),
            'create' => ClientPaymentStatusHandlers\CreateRecord::route('/create'),
            'edit' => ClientPaymentStatusHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
