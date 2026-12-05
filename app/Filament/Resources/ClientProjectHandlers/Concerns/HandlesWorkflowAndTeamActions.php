<?php

namespace App\Filament\Resources\ClientProjectHandlers\Concerns;

use App\Filament\Resources\BuyerProfileResource;
use App\Filament\Resources\ClientInvitationResource;
use App\Filament\Shared\ResourceFields;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectBuyer;
use App\Models\User;
use App\Services\ClientInvitationService;
use App\Services\ClientProjectWorkflow;
use App\Services\MailSenderResolver;
use App\Support\Locales;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Workflow status transitions, buyer invitations, estimation replies, addendums, team PIC & buyer access management.
 */
trait HandlesWorkflowAndTeamActions
{
    public function changeStatusAction(): Action
    {
        return Action::make('changeStatus')
            ->label(__('client.change_status'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('primary')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User|null $actor */
                $actor = auth()->user();

                return $actor !== null
                    && ! $record->trashed()
                    && app(ClientProjectWorkflow::class)->availableTransitions($record, $actor)->isNotEmpty();
            })
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedArrowsRightLeft)
            ->modalHeading(__('client.change_status_modal_heading'))
            ->modalDescription(__('client.change_status_modal_desc'))
            ->modalSubmitActionLabel(__('client.apply_status_change'))
            ->schema(function (): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User $actor */
                $actor = auth()->user();
                $transitions = app(ClientProjectWorkflow::class)->availableTransitions($record, $actor);

                return [
                    Select::make('target_status')
                        ->label(__('client.target_status'))
                        ->options($transitions->mapWithKeys(fn ($t): array => [$t->toStatus->code => $t->toStatus->label])->all())
                        ->required()
                        ->live(),
                    Textarea::make('status_reason')
                        ->label(__('client.status_reason'))
                        ->rows(3)
                        ->maxLength(2000)
                        ->required(fn (Get $get): bool => in_array($get('target_status'), ClientProjectWorkflow::REASON_REQUIRED_TARGETS, true)
                            || ($get('target_status') === 'in_progress' && $record->status?->code === 'estimation' && $record->estimation_approved_at === null))
                        ->helperText(fn (Get $get): ?string => match (true) {
                            in_array($get('target_status'), ClientProjectWorkflow::REASON_REQUIRED_TARGETS, true) => __('client.status_reason_required_help'),
                            $get('target_status') === 'in_progress' && $record->status?->code === 'estimation' && $record->estimation_approved_at === null => __('client.start_without_approval_help'),
                            default => __('client.status_reason_optional_help'),
                        }),
                    Checkbox::make('confirm_without_dp')
                        ->label(__('client.confirm_without_dp_label'))
                        ->visible(fn (Get $get): bool => $get('target_status') === 'in_progress' && $record->status?->code === 'estimation'),
                ];
            })
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $updated = app(ClientProjectWorkflow::class)->transition(
                        $record,
                        (string) $data['target_status'],
                        $actor,
                        $data['status_reason'] ?? null,
                        (bool) ($data['confirm_without_dp'] ?? false),
                    );
                    $this->record = $updated;
                    Notification::make()
                        ->success()
                        ->title(__('client.status_updated_notice', ['status' => $updated->status?->label ?? '']))
                        ->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function inviteProjectBuyerAction(): Action
    {
        return Action::make('inviteProjectBuyer')
            ->label(__('client.invite_buyer_to_project'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('gray')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User|null $actor */
                $actor = auth()->user();

                return $actor !== null
                    && ! $record->trashed()
                    && $record->status?->code !== 'cancelled'
                    && Gate::forUser($actor)->allows('inviteBuyer', $record);
            })
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedEnvelopeOpen)
            ->modalHeading(__('client.invite_project_buyer_modal_heading'))
            ->modalDescription(__('client.invite_project_buyer_modal_desc'))
            ->modalSubmitActionLabel(__('client.send_invitation'))
            ->fillForm(function (): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                $buyerUser = $record->buyerProfile?->user;

                $primaryAlreadyJoinedOrInvited = false;
                if ($buyerUser instanceof User) {
                    $primaryAlreadyJoinedOrInvited = $record->buyerAccesses()
                        ->where('user_id', $buyerUser->id)
                        ->whereNotNull('accepted_at')
                        ->whereNull('revoked_at')
                        ->exists()
                        || $record->invitations()
                            ->whereRaw('LOWER(email) = ?', [mb_strtolower($buyerUser->email)])
                            ->whereHas('status', fn ($q) => $q->where('code', 'pending'))
                            ->where('expires_at', '>', now('UTC'))
                            ->exists();
                }

                if ($primaryAlreadyJoinedOrInvited) {
                    return [
                        'email' => '',
                        'buyer_name' => '',
                        'company_name' => $record->buyerProfile?->company_name ?? '',
                        'job_title' => '',
                        'locale' => $buyerUser?->locale ?: Locales::default(),
                    ];
                }

                return [
                    'email' => $buyerUser?->email ?? '',
                    'buyer_name' => $buyerUser?->name ?? '',
                    'company_name' => $record->buyerProfile?->company_name ?? '',
                    'job_title' => $record->buyerProfile?->job_title ?? '',
                    'locale' => $buyerUser?->locale ?: Locales::default(),
                ];
            })
            ->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('email')
                        ->label(__('admin.email_address'))
                        ->email()
                        ->required()
                        ->maxLength(254)
                        ->prefixIcon(Heroicon::OutlinedEnvelope),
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
                ]),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $result = app(ClientInvitationService::class)->createInvitation($actor, array_merge($data, [
                        'client_project_id' => $record->id,
                        'assigned_handler_ids' => $record->assignees()->pluck('users.id')->all(),
                    ]));
                    $this->record = $record->fresh();
                    ClientInvitationResource::presentDeliveryOutcome($result['invitation'], $result['plain_url'], $this);
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            })
            ->registerModalActions([ClientInvitationResource::makeShowInvitationLinkAction()]);
    }

    public function replyEstimationAdjustmentAction(): Action
    {
        return Action::make('replyEstimationAdjustment')
            ->label(__('client.reply_estimation_adjustment_btn'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed()
                    && $record->hasPendingEstimationForBuyer()
                    && Gate::allows('manageFinancials', $record);
            })
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
            ->modalHeading(__('client.reply_estimation_adjustment_heading'))
            ->modalDescription(function (): string {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return __('client.reply_estimation_adjustment_desc', [
                    'amount' => Money::format((int) $record->active_total_amount, $record->currency),
                ]);
            })
            ->modalSubmitActionLabel(__('client.send_estimation_reply_btn'))
            ->schema([
                Textarea::make('reply')
                    ->label(__('client.estimation_reply_label'))
                    ->required()
                    ->minLength(3)
                    ->maxLength(2000)
                    ->rows(4)
                    ->placeholder(__('client.estimation_reply_placeholder'))
                    ->helperText(__('client.estimation_reply_help')),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();

                    app(ClientProjectWorkflow::class)->replyEstimationAdjustment(
                        $record,
                        $actor,
                        (string) ($data['reply'] ?? ''),
                    );
                    $this->record = $record->fresh();

                    Notification::make()
                        ->success()
                        ->title(__('client.estimation_reply_sent_notice'))
                        ->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function proposeAddendumAction(): Action
    {
        return Action::make('proposeAddendum')
            ->label(__('client.propose_addendum'))
            ->icon(Heroicon::OutlinedDocumentPlus)
            ->color('primary')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed()
                    && ! in_array($record->status?->code, ['cancelled', 'completed'], true)
                    && Gate::allows('manageFinancials', $record);
            })
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedDocumentPlus)
            ->modalHeading(__('client.propose_addendum_heading'))
            ->modalDescription(__('client.propose_addendum_desc'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->schema(fn (): array => $this->addendumFormSchema())
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    app(ClientProjectWorkflow::class)->proposeAddendum($record, $actor, $data);
                    $this->record = $record->fresh();
                    Notification::make()->success()->title(__('client.addendum_proposed_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editAddendumAction(): Action
    {
        return Action::make('editAddendum')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed()
                    && ! in_array($record->status?->code, ['cancelled', 'completed'], true)
                    && Gate::allows('manageFinancials', $record);
            })
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(__('client.edit_addendum_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                abort_unless(Gate::allows('manageFinancials', $record), 403);
                $addendum = $this->findProjectAddendum((string) ($arguments['addendum'] ?? ''));
                abort_unless($addendum->status === ClientProjectAddendum::STATUS_PROPOSED, 403);

                return [
                    'title' => $addendum->title,
                    'description' => $addendum->description,
                    'amount_delta' => $addendum->amount_delta,
                    'days_delta' => $addendum->days_delta,
                ];
            })
            ->schema(fn (): array => $this->addendumFormSchema())
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $addendum = $this->findProjectAddendum((string) ($arguments['addendum'] ?? ''));
                    app(ClientProjectWorkflow::class)->updateAddendum($addendum, $actor, [
                        'title' => trim((string) $data['title']),
                        'description' => trim((string) $data['description']),
                        'amount_delta' => Money::parseInput($data['amount_delta'] ?? 0, allowNegative: true),
                        'days_delta' => (int) ($data['days_delta'] ?? 0),
                    ]);
                    $this->record = $record->fresh();
                    Notification::make()->success()->title(__('admin.saved'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deleteAddendumAction(): Action
    {
        return Action::make('deleteAddendum')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed()
                    && ! in_array($record->status?->code, ['cancelled', 'completed'], true)
                    && Gate::allows('manageFinancials', $record);
            })
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalHeading(__('client.delete_addendum_heading'))
            ->modalDescription(__('client.delete_addendum_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->action(function (array $arguments): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    abort_unless(Gate::allows('manageFinancials', $record), 403);
                    $addendum = $this->findProjectAddendum((string) ($arguments['addendum'] ?? ''));
                    $addendum->delete();
                    $this->record = $record->fresh();
                    Notification::make()->success()->title(__('client.addendum_deleted_notice'))->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title(collect($e->errors())->flatten()->first() ?: __('client.addendum_approved_locked'))
                        ->send();
                }
            });
    }

    public function manageTeamAction(): Action
    {
        return Action::make('manageTeam')
            ->label(__('client.manage_team'))
            ->icon(Heroicon::OutlinedUsers)
            ->color('primary')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed() && Gate::allows('assignTeam', $record);
            })
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalIcon(Heroicon::OutlinedUsers)
            ->modalHeading(__('client.manage_team_heading'))
            ->modalDescription(__('client.project_team_section_desc'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                $record->loadMissing('assignees');

                return [
                    'assignees_repeater' => $record->assignees
                        ->sortByDesc(fn (User $member): int => (int) ($member->pivot?->is_primary ?? false))
                        ->values()
                        ->map(fn (User $member): array => [
                            'user_id' => $member->id,
                            'is_primary' => (bool) ($member->pivot?->is_primary ?? false),
                            'project_role_label' => $member->pivot?->project_role_label,
                        ])
                        ->all(),
                ];
            })
            ->schema([
                Repeater::make('assignees_repeater')
                    ->label(__('client.project_assignees'))
                    ->hiddenLabel()
                    ->compact()
                    ->table([
                        TableColumn::make(__('client.team_member'))->markAsRequired(),
                        TableColumn::make(__('client.project_role_label'))->width('240px'),
                        TableColumn::make(__('client.lead_pic'))->width('96px')->alignment(Alignment::Center),
                    ])
                    ->schema([
                        Select::make('user_id')
                            ->label(__('client.team_member'))
                            ->options(fn (): array => BuyerProfileResource::internalStaffOptions())
                            ->searchable()
                            ->required()
                            ->distinct()
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                        TextInput::make('project_role_label')
                            ->label(__('client.project_role_label'))
                            ->placeholder(__('client.role_label_placeholder'))
                            ->maxLength(60),
                        Toggle::make('is_primary')
                            ->label(__('client.lead_pic'))
                            ->default(false),
                    ])
                    ->addActionLabel(__('client.add_team_member'))
                    ->addActionAlignment(Alignment::Start)
                    ->reorderable(false)
                    ->minItems(1),
            ])
            ->action(function (array $data): void {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User $actor */
                $actor = auth()->user();
                app(ClientProjectWorkflow::class)->syncAssignees($record, (array) ($data['assignees_repeater'] ?? []), $actor);
                $this->record = $record->fresh(['assignees']);
                Notification::make()->success()->title(__('client.team_updated_notice'))->send();
            });
    }

    public function revokeBuyerAccessAction(): Action
    {
        return Action::make('revokeBuyerAccess')
            ->label(__('client.revoke_buyer_access'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(function (): bool {
                /** @var ClientProject $record */
                $record = $this->getRecord();

                return ! $record->trashed() && (Gate::allows('update', $record) || Gate::allows('assignTeam', $record));
            })
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedNoSymbol)
            ->modalIconColor('danger')
            ->modalHeading(__('client.revoke_buyer_access_heading'))
            ->modalDescription(__('client.revoke_buyer_access_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedNoSymbol))
            ->modalSubmitActionLabel(__('client.revoke_buyer_access'))
            ->action(function (array $arguments): void {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User $actor */
                $actor = auth()->user();
                $access = ClientProjectBuyer::query()
                    ->where('client_project_id', $record->id)
                    ->whereKey((string) ($arguments['access'] ?? ''))
                    ->firstOrFail();

                app(ClientProjectWorkflow::class)->revokeBuyerAccess($record, $access, $actor);
                $this->record = $record->fresh(['buyerAccesses.user']);
                Notification::make()->success()->title(__('client.buyer_access_revoked_notice'))->send();
            });
    }

    public function showInvitationLinkAction(): Action
    {
        return ClientInvitationResource::makeShowInvitationLinkAction();
    }

    /** @return array<int, Component> */
    protected function addendumFormSchema(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('title')
                    ->label(__('client.addendum_title'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                ResourceFields::money(
                    TextInput::make('amount_delta')
                        ->label(__('client.amount_delta'))
                        ->required()
                        ->default(0)
                        ->prefix(Money::prefix($record->currency))
                        ->helperText(__('client.amount_delta_help')),
                    allowNegative: true,
                ),
                TextInput::make('days_delta')
                    ->label(__('client.days_delta'))
                    ->integer()
                    ->default(0)
                    ->minValue(-365)
                    ->maxValue(3650)
                    ->suffix(__('client.days_unit'))
                    ->helperText(__('client.days_delta_help')),
                Textarea::make('description')
                    ->label(__('client.addendum_description'))
                    ->required()
                    ->rows(3)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]),
        ];
    }

    protected function findProjectAddendum(string $id): ClientProjectAddendum
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientProjectAddendum::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }
}
