<?php

namespace App\Filament\Resources\ClientPaymentTermHandlers;

use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Shared\CreateRecord as BaseCreateRecord;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\ClientPaymentService;
use Illuminate\Database\Eloquent\Model;

class CreateRecord extends BaseCreateRecord
{
    protected static string $resource = ClientPaymentTermResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();
        $project = ClientProject::query()->findOrFail($data['client_project_id']);

        return app(ClientPaymentService::class)->createTerm($project, $actor, $data);
    }
}
