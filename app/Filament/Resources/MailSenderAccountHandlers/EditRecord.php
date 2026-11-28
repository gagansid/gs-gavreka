<?php

namespace App\Filament\Resources\MailSenderAccountHandlers;

use App\Filament\Resources\MailSenderAccountResource;
use App\Filament\Shared\EditRecord as BaseEditRecord;

class EditRecord extends BaseEditRecord
{
    protected static string $resource = MailSenderAccountResource::class;

    /**
     * Never hydrate encrypted SMTP password into Livewire payload.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['smtp_password'] = null;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = parent::mutateFormDataBeforeSave($data);

        if (! array_key_exists('smtp_password', $data) || blank($data['smtp_password'])) {
            unset($data['smtp_password']);
        }

        if (! ($data['use_custom_smtp'] ?? false)) {
            $data['smtp_host'] = null;
            $data['smtp_port'] = null;
            $data['smtp_username'] = null;
            $data['smtp_password'] = null;
        }

        return $data;
    }
}
