<?php

namespace App\Filament\Resources\BuyerProfileHandlers;

use App\Filament\Resources\BuyerProfileResource;
use App\Models\BuyerProfile;
use App\Models\User;
use App\Services\ClientNotifier;
use App\Services\RelationAudit;
use Illuminate\Validation\ValidationException;

class CreateRecord extends \App\Filament\Shared\CreateRecord
{
    protected static string $resource = BuyerProfileResource::class;

    /** @var array<int, string> */
    protected array $pendingHandlerIds = [];

    protected ?string $pendingPrimaryHandlerId = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->pendingHandlerIds = array_values(array_filter((array) ($data['handler_ids'] ?? [])));
        $this->pendingPrimaryHandlerId = filled($data['primary_handler_id'] ?? null) ? (string) $data['primary_handler_id'] : null;

        unset($data['handler_ids'], $data['primary_handler_id']);

        $buyer = User::query()->whereKey($data['user_id'] ?? null)->first();
        if (! $buyer || ! $buyer->hasRole('Buyer') || ! $buyer->can('client_portal.access') || $buyer->can('dashboard.access')) {
            throw ValidationException::withMessages(['data.user_id' => __('client.invite_internal_user_forbidden')]);
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var BuyerProfile $profile */
        $profile = $this->record;
        $actor = auth()->user();

        $candidateIds = ($actor && $actor->can('buyers.assign_team') && $this->pendingHandlerIds !== [])
            ? $this->pendingHandlerIds
            : array_values(array_filter([$actor?->id]));

        $validIds = User::query()
            ->whereIn('id', $candidateIds)
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $u): bool => $u->can('dashboard.access') && ! $u->can('client_portal.access'))
            ->pluck('id')
            ->values()
            ->all();

        if ($validIds === [] && $actor) {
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

        RelationAudit::record($profile, ['handlers' => []]);

        if ($actor instanceof User) {
            app(ClientNotifier::class)->notifyBuyerHandlersChanged($profile->fresh('user'), $actor, $validIds, [], null, $primaryId);
        }
    }
}
