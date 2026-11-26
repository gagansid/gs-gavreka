<?php

namespace App\Filament\Resources\ClientPaymentTermHandlers;

use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Shared\EditRecord as BaseEditRecord;
use App\Models\ClientPaymentTerm;
use App\Models\User;
use App\Services\ClientPaymentService;
use Illuminate\Database\Eloquent\Model;

class EditRecord extends BaseEditRecord
{
    protected static string $resource = ClientPaymentTermResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ClientPaymentTerm $record */
        /** @var User $actor */
        $actor = auth()->user();

        return app(ClientPaymentService::class)->updateTerm($record, $actor, $data);
    }
}
