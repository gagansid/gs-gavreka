<?php

namespace App\Filament\Resources\MailSenderAccountHandlers;

use App\Filament\Resources\MailSenderAccountResource;
use App\Filament\Shared\CreateRecord as BaseCreateRecord;

class CreateRecord extends BaseCreateRecord
{
    protected static string $resource = MailSenderAccountResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = parent::mutateFormDataBeforeCreate($data);

        if (! ($data['use_custom_smtp'] ?? false)) {
            $data['smtp_host'] = null;
            $data['smtp_port'] = null;
            $data['smtp_username'] = null;
            $data['smtp_password'] = null;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
