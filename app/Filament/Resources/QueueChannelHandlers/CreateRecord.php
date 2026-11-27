<?php

namespace App\Filament\Resources\QueueChannelHandlers;

use App\Filament\Resources\QueueChannelResource;

class CreateRecord extends \App\Filament\Shared\CreateRecord
{
    protected static string $resource = QueueChannelResource::class;
}
