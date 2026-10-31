<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\User;

class UserResource extends RecordResource
{
    protected static ?string $model = User::class;

    public static function getPages(): array
    {
        return [
            'index' => UserHandlers\ListRecords::route('/'),
            'create' => UserHandlers\CreateRecord::route('/create'),
            'edit' => UserHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
