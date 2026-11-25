<?php

namespace App\Filament\Resources\BuyerProfileHandlers;

use App\Filament\Resources\BuyerProfileResource;
use App\Filament\Resources\ClientInvitationResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ListRecords extends \App\Filament\Shared\ListRecords
{
    protected static string $resource = BuyerProfileResource::class;

    public function table(Table $table): Table
    {
        $actions = [];
        if (auth()->user()?->can('client_invitations.create')) {
            $actions[] = Action::make('openInvitations')
                ->label(__('client.invite_buyer'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('primary')
                ->url(fn (): string => ClientInvitationResource::getUrl('index'));
        }
        if (BuyerProfileResource::canCreate()) {
            $actions[] = CreateAction::make()
                ->color(auth()->user()?->can('client_invitations.create') ? 'gray' : 'primary')
                ->authorize(fn (): bool => BuyerProfileResource::canCreate());
        }

        return parent::table($table)->headerActions($actions);
    }
}
