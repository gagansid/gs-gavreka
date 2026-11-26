<?php

namespace App\Filament\Resources\BuyerProfileHandlers;

use App\Filament\Resources\BuyerProfileResource;
use App\Models\BuyerProfile;
use App\Models\User;
use App\Services\ClientNotifier;
use App\Services\RelationAudit;

class EditRecord extends \App\Filament\Shared\EditRecord
{
    protected static string $resource = BuyerProfileResource::class;

    protected ?string $pendingUserName = null;

    protected ?bool $pendingUserActive = null;

    /** @var array<int, string>|null */
    protected ?array $pendingHandlerIds = null;

    protected ?string $pendingPrimaryHandlerId = null;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var BuyerProfile $record */
        $record = $this->getRecord();
        $record->loadMissing(['user', 'handlers']);

        $data['user_name'] = $record->user?->name;
        $data['user_email'] = $record->user?->email;
        $data['user_is_active'] = (bool) ($record->user?->is_active ?? true);
        $data['handler_ids'] = $record->handlers->pluck('id')->values()->all();
        $data['primary_handler_id'] = $record->primaryHandler()?->id;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->pendingUserName = isset($data['user_name']) ? trim((string) $data['user_name']) : null;
        $this->pendingUserActive = array_key_exists('user_is_active', $data) ? (bool) $data['user_is_active'] : null;

        if (array_key_exists('handler_ids', $data)) {
            $this->pendingHandlerIds = array_values(array_filter((array) $data['handler_ids']));
            $this->pendingPrimaryHandlerId = filled($data['primary_handler_id'] ?? null) ? (string) $data['primary_handler_id'] : null;
        } else {
            $this->pendingHandlerIds = null;
            $this->pendingPrimaryHandlerId = null;
        }

        unset($data['user_name'], $data['user_email'], $data['user_is_active'], $data['handler_ids'], $data['primary_handler_id']);

        return parent::mutateFormDataBeforeSave($data);
    }

    protected function afterSave(): void
    {
        /** @var BuyerProfile $profile */
        $profile = $this->record;
        $user = $profile->user;

        if ($user && ($this->pendingUserName !== null || $this->pendingUserActive !== null)) {
            $updates = [];
            if ($this->pendingUserName !== null && $this->pendingUserName !== '' && $user->name !== $this->pendingUserName) {
                $updates['name'] = $this->pendingUserName;
            }
            if ($this->pendingUserActive !== null && (bool) $user->is_active !== $this->pendingUserActive) {
                $updates['is_active'] = $this->pendingUserActive;
            }
            if ($updates !== []) {
                $user->update($updates);
            }
        }

        $actor = auth()->user();
        if ($actor instanceof User && $actor->can('assignTeam', $profile) && $this->pendingHandlerIds !== null) {
            $beforeAudit = RelationAudit::snapshot($profile);
            $beforeHandlers = $profile->handlers()->get();
            $beforeIds = $beforeHandlers->pluck('id')->all();
            $beforePrimaryId = $beforeHandlers->first(fn (User $u): bool => (bool) ($u->pivot?->is_primary ?? false))?->id;

            $validIds = User::query()
                ->whereIn('id', $this->pendingHandlerIds)
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $u): bool => $u->can('dashboard.access') && ! $u->can('client_portal.access'))
                ->pluck('id')
                ->values()
                ->all();

            if ($validIds === []) {
                $validIds = [$actor->id];
            }

            $primaryId = in_array($this->pendingPrimaryHandlerId, $validIds, true)
                ? $this->pendingPrimaryHandlerId
                : (count($validIds) === 1 ? $validIds[0] : null);

            $syncPayload = [];
            foreach ($validIds as $handlerId) {
                $syncPayload[$handlerId] = ['is_primary' => $primaryId !== null && $handlerId === $primaryId];
            }

            $profile->handlers()->sync($syncPayload);
            RelationAudit::record($profile, $beforeAudit);

            app(ClientNotifier::class)->notifyBuyerHandlersChanged(
                $profile->fresh('user'),
                $actor,
                array_values(array_diff($validIds, $beforeIds)),
                array_values(array_diff($beforeIds, $validIds)),
                $beforePrimaryId,
                $primaryId,
            );
        }

        parent::afterSave();
    }
}
