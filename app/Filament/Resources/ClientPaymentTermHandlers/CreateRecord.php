<?php

namespace App\Filament\Resources\ClientPaymentTermHandlers;

use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Shared\CreateRecord as BaseCreateRecord;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\ClientPaymentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateRecord extends BaseCreateRecord
{
    protected static string $resource = ClientPaymentTermResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();
        $project = ClientProject::query()->findOrFail($data['client_project_id']);

        try {
            return app(ClientPaymentService::class)->createTerm($project, $actor, $data);
        } catch (ValidationException $e) {
            $mapped = [];
            foreach ($e->errors() as $key => $messages) {
                $mapped[str_starts_with($key, 'data.') ? $key : 'data.'.$key] = $messages;
            }

            throw ValidationException::withMessages($mapped);
        }
    }
}
