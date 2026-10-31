<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\PostTranslation;

class PostTranslationResource extends RecordResource
{
    protected static ?string $model = PostTranslation::class;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => PostTranslationHandlers\ListRecords::route('/'),
            'create' => PostTranslationHandlers\CreateRecord::route('/create'),
            'edit' => PostTranslationHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
