<?php

namespace App\Filament\Resources\ClientPaymentTermHandlers;

use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Shared\EditRecord as BaseEditRecord;
use App\Models\ClientPaymentTerm;
use App\Models\User;
use App\Services\ClientPaymentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditRecord extends BaseEditRecord
{
    protected static string $resource = ClientPaymentTermResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ClientPaymentTerm $record */
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(ClientPaymentService::class)->updateTerm($record, $actor, $data);
        } catch (ValidationException $e) {
            $mapped = [];
            foreach ($e->errors() as $key => $messages) {
                $mapped[str_starts_with($key, 'data.') ? $key : 'data.'.$key] = $messages;
            }

            throw ValidationException::withMessages($mapped);
        }
    }
}
