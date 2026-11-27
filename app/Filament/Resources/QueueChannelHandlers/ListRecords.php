<?php

namespace App\Filament\Resources\QueueChannelHandlers;

use App\Filament\Resources\QueueChannelResource;

class ListRecords extends \App\Filament\Shared\ListRecords
{
    protected static string $resource = QueueChannelResource::class;
}
