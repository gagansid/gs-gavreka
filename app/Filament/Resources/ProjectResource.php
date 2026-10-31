<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\Project;

class ProjectResource extends RecordResource
{
    protected static ?string $model = Project::class;

    public static function getPages(): array
    {
        return [
            'index' => ProjectHandlers\ListRecords::route('/'),
            'create' => ProjectHandlers\CreateRecord::route('/create'),
            'edit' => ProjectHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
