<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\NavigationItem;

class NavigationItemResource extends RecordResource
{
    protected static ?string $model = NavigationItem::class;

    public static function getPages(): array
    {
        return [
            'index' => NavigationItemHandlers\ListRecords::route('/'),
            'create' => NavigationItemHandlers\CreateRecord::route('/create'),
            'edit' => NavigationItemHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
