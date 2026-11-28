<?php

namespace App\Filament\Resources\ClientProjectHandlers;

use App\Filament\Resources\ClientProjectResource;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\ClientProjectWorkflow;
use Illuminate\Database\Eloquent\Model;

class CreateRecord extends \App\Filament\Shared\CreateRecord
{
    protected static string $resource = ClientProjectResource::class;

    /** @var array<int, array<string, mixed>> */
    protected array $pendingAssignees = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->pendingAssignees = array_values(array_filter(
            (array) ($data['assignees_repeater'] ?? []),
            fn (mixed $row): bool => is_array($row) && filled($row['user_id'] ?? null),
        ));
        unset($data['assignees_repeater']);

        $actor = auth()->user();
        if (! $actor || ! $actor->can('client_projects.view_financials')) {
            foreach (ClientProject::FINANCIAL_FIELDS as $field) {
                unset($data[$field]);
            }
        }
        if (! $actor || ! $actor->can('client_progress.internal_note')) {
            unset($data['internal_notes']);
        }

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        /** @var ClientProject $record */
        $record = static::getModel()::create($data);

        /** @var User|null $actor */
        $actor = auth()->user();
        if ($actor) {
            $entries = $actor->can('client_projects.assign_team') && $this->pendingAssignees !== []
                ? $this->pendingAssignees
                : ClientProjectResource::prefillAssigneesForBuyer($record->buyer_profile_id, $actor);

            // Ensure a creator without collaborate_all remains assigned so they can manage their own project and items.
            if (! $actor->can('client_projects.collaborate_all')) {
                $alreadyIncluded = collect($entries)->contains(fn (array $row): bool => (string) ($row['user_id'] ?? '') === $actor->id);
                if (! $alreadyIncluded) {
                    $entries[] = [
                        'user_id' => $actor->id,
                        'is_primary' => $entries === [],
                        'project_role_label' => null,
                    ];
                }
            }

            app(ClientProjectWorkflow::class)->syncAssignees($record, $entries, $actor, skipAuth: true);
        }

        return $record;
    }

    protected function afterCreate(): void
    {
        /** @var ClientProject $record */
        $record = $this->record;
        app(ClientProjectWorkflow::class)->recalculateAmounts($record);
    }

    protected function getRedirectUrl(): string
    {
        return ClientProjectResource::getUrl('view', ['record' => $this->record]);
    }
}
