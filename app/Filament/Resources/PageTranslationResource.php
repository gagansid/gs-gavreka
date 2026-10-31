<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\PageTranslation;

class PageTranslationResource extends RecordResource
{
    protected static ?string $model = PageTranslation::class;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => PageTranslationHandlers\ListRecords::route('/'),
            'create' => PageTranslationHandlers\CreateRecord::route('/create'),
            'edit' => PageTranslationHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
