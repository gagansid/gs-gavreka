<?php

namespace App\Filament\Resources;

use App\Filament\Shared\RecordResource;
use App\Models\Post;

class PostResource extends RecordResource
{
    protected static ?string $model = Post::class;

    public static function getPages(): array
    {
        return [
            'index' => PostHandlers\ListRecords::route('/'),
            'create' => PostHandlers\CreateRecord::route('/create'),
            'edit' => PostHandlers\EditRecord::route('/{record}/edit'),
        ];
    }
}
