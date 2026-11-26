<?php

namespace App\Filament\Resources\ClientPaymentTermHandlers;

use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Shared\ListRecords as BaseListRecords;

class ListRecords extends BaseListRecords
{
    protected static string $resource = ClientPaymentTermResource::class;
}
