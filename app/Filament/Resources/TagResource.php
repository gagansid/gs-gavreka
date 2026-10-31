<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\Tag;

class TagResource extends RecordResource
{
    protected static ?string $model = Tag::class;

    public static function getPages(): array
    {
        return [
            'index' => TagHandlers\ListRecords::route('/'),
            'create' => TagHandlers\CreateRecord::route('/create'),
            'edit' => TagHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
