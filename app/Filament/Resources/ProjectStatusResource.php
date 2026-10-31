<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\ProjectStatus;

class ProjectStatusResource extends RecordResource
{
    protected static ?string $model = ProjectStatus::class;

    public static function getPages(): array
    {
        return [
            'index' => ProjectStatusHandlers\ListRecords::route('/'),
            'create' => ProjectStatusHandlers\CreateRecord::route('/create'),
            'edit' => ProjectStatusHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
