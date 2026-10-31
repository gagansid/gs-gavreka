<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\ProjectTranslation;

class ProjectTranslationResource extends RecordResource
{
    protected static ?string $model = ProjectTranslation::class;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ProjectTranslationHandlers\ListRecords::route('/'),
            'create' => ProjectTranslationHandlers\CreateRecord::route('/create'),
            'edit' => ProjectTranslationHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
