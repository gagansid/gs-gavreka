<?php

namespace App\Filament\Resources\PaymentGatewayHandlers;

use App\Filament\Resources\PaymentGatewayResource;
use App\Filament\Shared\CreateRecord as BaseCreateRecord;
use App\Models\PaymentGateway;

class CreateRecord extends BaseCreateRecord
{
    protected static string $resource = PaymentGatewayResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = parent::mutateFormDataBeforeCreate($data);

        if (($data['driver'] ?? null) !== PaymentGateway::DRIVER_MANUAL) {
            $data['sandbox_extra_config'] = null;
            $data['production_extra_config'] = null;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
