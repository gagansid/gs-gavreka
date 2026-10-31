<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\Media;

class MediaResource extends RecordResource
{
    protected static ?string $model = Media::class;

    public static function getPages(): array
    {
        return [
            'index' => MediaHandlers\ListRecords::route('/'),
            'create' => MediaHandlers\CreateRecord::route('/create'),
            'edit' => MediaHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
