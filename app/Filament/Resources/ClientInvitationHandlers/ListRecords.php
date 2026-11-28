<?php

namespace App\Filament\Resources\ClientInvitationHandlers;

use App\Filament\Resources\BuyerProfileResource;
use App\Filament\Resources\ClientInvitationResource;
use App\Models\User;
use App\Services\ClientInvitationService;
use App\Services\MailSenderResolver;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class ListRecords extends \App\Filament\Shared\ListRecords
{
    protected static string $resource = ClientInvitationResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)->headerActions(
            ClientInvitationResource::canCreate() ? [$this->inviteBuyerAction()] : [],
        );
    }

    public function inviteBuyerAction(): Action
    {
        $canAssignTeam = fn (): bool => (bool) auth()->user()?->can('buyers.assign_team');

        return Action::make('inviteBuyer')
            ->label(__('client.invite_buyer'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->authorize(fn (): bool => ClientInvitationResource::canCreate())
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedEnvelopeOpen)
            ->modalHeading(__('client.invite_buyer_modal_heading'))
            ->modalDescription(__('client.invite_buyer_modal_desc'))
            ->modalSubmitActionLabel(__('client.send_invitation'))
            ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedPaperAirplane))
            ->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('email')
                        ->label(__('admin.email_address'))
                        ->email()
                        ->required()
                        ->maxLength(254)
                        ->prefixIcon(Heroicon::OutlinedEnvelope)
                        ->placeholder('buyer@perusahaan.id'),
                    TextInput::make('buyer_name')
                        ->label(__('client.buyer_name'))
                        ->required()
                        ->maxLength(150),
                    TextInput::make('company_name')
                        ->label(__('client.company_name'))
                        ->maxLength(180),
                    TextInput::make('job_title')
                        ->label(__('client.job_title'))
                        ->maxLength(120),
                    Select::make('locale')
                        ->label(__('admin.language'))
                        ->options(config('gavreka.locales'))
                        ->default(Locales::default())
                        ->required(),
                    Select::make('mail_sender')
                        ->label(__('fields.mail_sender'))
                        ->options(fn (): array => app(MailSenderResolver::class)->selectOptions('invitation'))
                        ->default('default')
                        ->searchable()
                        ->selectablePlaceholder(false)
                        ->disabled(fn (): bool => app(MailSenderResolver::class)->isLockedFor('invitation'))
                        ->helperText(fn (): string => app(MailSenderResolver::class)->isLockedFor('invitation')
                            ? __('mail_senders.helpers.locked_by_routing')
                            : __('mail_senders.helpers.select_sender')),
                    Select::make('assigned_handler_ids')
                        ->label(__('client.handlers'))
                        ->options(fn (): array => BuyerProfileResource::internalStaffOptions())
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->visible($canAssignTeam)
                        ->helperText(__('client.invite_handlers_help'))
                        ->columnSpanFull(),
                ]),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $result = app(ClientInvitationService::class)->createInvitation($actor, $data);
                    ClientInvitationResource::presentDeliveryOutcome($result['invitation'], $result['plain_url'], $this);
                } catch (ValidationException $e) {
                    $mapped = [];
                    foreach ($e->errors() as $key => $messages) {
                        $field = str_starts_with($key, 'mountedActions.') ? $key : 'mountedActions.0.data.'.$key;
                        $mapped[$field] = $messages;
                    }
                    throw ValidationException::withMessages($mapped);
                }
            })
            ->registerModalActions([ClientInvitationResource::makeShowInvitationLinkAction()]);
    }
}
