<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\Category;

class CategoryResource extends RecordResource
{
    protected static ?string $model = Category::class;

    public static function getPages(): array
    {
        return [
            'index' => CategoryHandlers\ListRecords::route('/'),
            'create' => CategoryHandlers\CreateRecord::route('/create'),
            'edit' => CategoryHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
