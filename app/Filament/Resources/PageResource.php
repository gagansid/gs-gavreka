<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\Page;

class PageResource extends RecordResource
{
    protected static ?string $model = Page::class;

    public static function getPages(): array
    {
        return [
            'index' => PageHandlers\ListRecords::route('/'),
            'create' => PageHandlers\CreateRecord::route('/create'),
            'edit' => PageHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
