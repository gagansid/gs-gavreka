<?php

namespace App\Filament\Resources\ClientProjectHandlers;

use App\Filament\Resources\ClientProjectResource;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\ClientProjectWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class EditRecord extends \App\Filament\Shared\EditRecord
{
    protected static string $resource = ClientProjectResource::class;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $pendingAssignees = null;

    protected function resolveRecord(int|string $key): Model
    {
        $record = ClientProject::withTrashed()
            ->with(['buyerProfile.user', 'status', 'assignees', 'items', 'addendums'])
            ->find($key);

        if (! $record || $record->trashed()) {
            abort(404);
        }

        abort_unless(Gate::allows('update', $record), 403);

        return $record;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $record->loadMissing('assignees');

        $data['assignees_repeater'] = $record->assignees
            ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
            ->values()
            ->map(fn (User $member): array => [
                'user_id' => $member->id,
                'is_primary' => (bool) ($member->pivot?->is_primary ?? false),
                'project_role_label' => $member->pivot?->project_role_label,
            ])
            ->all();

        if (! auth()->user()?->can('client_projects.view_financials')) {
            foreach (ClientProject::FINANCIAL_FIELDS as $field) {
                unset($data[$field]);
            }
        }
        if (! auth()->user()?->can('client_progress.internal_note')) {
            unset($data['internal_notes']);
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (array_key_exists('assignees_repeater', $data)) {
            $this->pendingAssignees = array_values(array_filter(
                (array) $data['assignees_repeater'],
                fn (mixed $row): bool => is_array($row) && filled($row['user_id'] ?? null),
            ));
        } else {
            $this->pendingAssignees = null;
        }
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

        return parent::mutateFormDataBeforeSave($data);
    }

    protected function afterSave(): void
    {
        /** @var ClientProject $record */
        $record = $this->record;
        /** @var User|null $actor */
        $actor = auth()->user();

        if ($actor && $actor->can('assignTeam', $record) && $this->pendingAssignees !== null) {
            app(ClientProjectWorkflow::class)->syncAssignees($record, $this->pendingAssignees, $actor);
        }

        if ($actor && $actor->can('viewFinancials', $record)) {
            app(ClientProjectWorkflow::class)->recalculateAmounts($record);
        }

        parent::afterSave();
    }

    protected function getRedirectUrl(): string
    {
        return ClientProjectResource::getUrl('view', ['record' => $this->record]);
    }
}
