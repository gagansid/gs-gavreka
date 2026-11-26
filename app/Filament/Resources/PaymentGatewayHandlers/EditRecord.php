<?php

namespace App\Filament\Resources\PaymentGatewayHandlers;

use App\Filament\Resources\PaymentGatewayResource;
use App\Filament\Shared\EditRecord as BaseEditRecord;
use App\Filament\Shared\ResourceTable;
use App\Models\PaymentGateway;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

class EditRecord extends BaseEditRecord
{
    protected static string $resource = PaymentGatewayResource::class;

    /**
     * Never hydrate encrypted secrets into Livewire form payload.
     * Re-hydrate only manual transfer bank metadata when driver is manual_transfer.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (PaymentGateway::SECRET_COLUMNS as $secretCol) {
            $data[$secretCol] = null;
        }

        /** @var PaymentGateway $record */
        $record = $this->getRecord();
        if ($record->driver === PaymentGateway::DRIVER_MANUAL) {
            $data['sandbox_extra_config'] = is_array($record->sandbox_extra_config) ? $record->sandbox_extra_config : [];
            $data['production_extra_config'] = is_array($record->production_extra_config) ? $record->production_extra_config : [];
        } else {
            $data['sandbox_extra_config'] = null;
            $data['production_extra_config'] = null;
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = parent::mutateFormDataBeforeSave($data);

        foreach (PaymentGateway::SECRET_COLUMNS as $secretCol) {
            if (! array_key_exists($secretCol, $data) || blank($data[$secretCol])) {
                unset($data[$secretCol]);
            }
        }

        if (($data['driver'] ?? $this->getRecord()->driver) !== PaymentGateway::DRIVER_MANUAL) {
            unset($data['sandbox_extra_config'], $data['production_extra_config']);
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        /** @var PaymentGateway $record */
        $record = $this->getRecord();

        return array_merge(parent::getHeaderActions(), [
            Action::make('webhookLogs')
                ->label(__('client.webhook_logs_heading'))
                ->icon(Heroicon::OutlinedDocumentMagnifyingGlass)
                ->color('gray')
                ->modalHeading(__('client.webhook_logs_for', ['name' => $record->label]))
                ->modalWidth(Width::FourExtraLarge)
                ->modalContent(fn () => view('filament.admin.payment-gateway-webhook-logs', [
                    'gateway' => $record,
                    'logs' => $record->webhookLogs()->limit(25)->get(),
                    'zone' => ResourceTable::zone(),
                    'dateTimeFormat' => ResourceTable::dateTimeFormat(),
                ]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('admin.close')),
        ]);
    }
}
