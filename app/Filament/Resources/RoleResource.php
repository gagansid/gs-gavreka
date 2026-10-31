<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\Role;

class RoleResource extends RecordResource
{
    protected static ?string $model = Role::class;

    public static function getPages(): array
    {
        return [
            'index' => RoleHandlers\ListRecords::route('/'),
            'create' => RoleHandlers\CreateRecord::route('/create'),
            'edit' => RoleHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
