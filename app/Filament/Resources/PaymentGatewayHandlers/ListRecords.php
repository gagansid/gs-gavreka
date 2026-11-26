<?php

namespace App\Filament\Resources\PaymentGatewayHandlers;

use App\Filament\Resources\PaymentGatewayResource;
use App\Filament\Shared\ListRecords as BaseListRecords;

class ListRecords extends BaseListRecords
{
    protected static string $resource = PaymentGatewayResource::class;
}
