<?php

namespace App\Filament\Resources\MailSenderAccountHandlers;

use App\Filament\Resources\MailSenderAccountResource;
use App\Filament\Shared\ListRecords as BaseListRecords;

class ListRecords extends BaseListRecords
{
    protected static string $resource = MailSenderAccountResource::class;
}
