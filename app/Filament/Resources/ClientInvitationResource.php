<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\RecordResource;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientInvitation;
use App\Models\ClientInvitationStatus;
use App\Models\User;
use App\Services\ClientInvitationService;
use App\Services\MailSenderResolver;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;

class ClientInvitationResource extends RecordResource
{
    protected static ?string $model = ClientInvitation::class;

    protected static ?string $slug = 'client-invitations';

    public static function getGloballySearchableAttributes(): array
    {
        return ['email', 'buyer_name', 'company_name'];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->withoutTrashed()
            ->with(['status', 'inviter', 'buyerProfile', 'project']);

        $user = auth()->user();
        if (! $user || ! static::canViewAny()) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->can('client_invitations.view_all')) {
            $query->where(fn (Builder $q) => $q
                ->where('invited_by', $user->id)
                ->orWhereJsonContains('assigned_handler_ids', $user->id)
                ->orWhereHas('buyerProfile.handlers', fn (Builder $h) => $h->whereKey($user->id))
                ->orWhereHas('project.assignees', fn (Builder $a) => $a->whereKey($user->id)));
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();
        $canViewAll = fn (): bool => (bool) auth()->user()?->can('client_invitations.view_all');
        $expiredStatus = fn (): ?ClientInvitationStatus => ClientInvitationStatus::query()->where('code', 'expired')->first();

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('email')
                    ->label(__('admin.email_address'))
                    ->weight(FontWeight::Medium)
                    ->wrap()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.$search.'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('email', 'like', $like)
                            ->orWhere('buyer_name', 'like', $like)
                            ->orWhere('company_name', 'like', $like));
                    }),
                TextColumn::make('buyer_name')
                    ->label(__('client.buyer_name'))
                    ->wrap(),
                TextColumn::make('project.code')
                    ->label(__('client.project_code'))
                    ->fontFamily('mono')
                    ->color('gray')
                    ->placeholder('—'),
                BadgeColumn::make('is_existing_buyer')
                    ->label(__('client.invitation_type'))
                    ->color(fn (bool $state): string => $state ? 'info' : 'primary')
                    ->badgeLabel(fn (bool $state): string => $state ? __('client.buyer_existing') : __('client.buyer_new')),
                BadgeColumn::make('status_badge')
                    ->label(__('client.invitation_status'))
                    ->state(function (ClientInvitation $record) use ($expiredStatus): string {
                        if ($record->effectiveStatusCode() === 'expired') {
                            return $expiredStatus()?->label ?? __('client.status_expired');
                        }

                        return $record->status?->label ?? '—';
                    })
                    ->color(function (ClientInvitation $record) use ($expiredStatus): string {
                        if ($record->effectiveStatusCode() === 'expired') {
                            return $expiredStatus()?->color ?? 'gray';
                        }

                        return $record->status?->color ?? 'gray';
                    }),
                BadgeColumn::make('delivery_status')
                    ->label(__('client.email_delivery_status'))
                    ->color(fn (?string $state): string => match ($state) {
                        ClientInvitation::DELIVERY_SENT => 'success',
                        ClientInvitation::DELIVERY_QUEUED => 'info',
                        ClientInvitation::DELIVERY_UNAVAILABLE => 'warning',
                        ClientInvitation::DELIVERY_FAILED => 'danger',
                        default => 'gray',
                    })
                    ->badgeLabel(fn (?string $state): string => __('client.delivery.'.($state ?: 'pending'))),
                TextColumn::make('expires_at')
                    ->label(__('client.expires_at'))
                    ->dateTime($format, $zone)
                    ->sortable()
                    ->color('gray'),
                TextColumn::make('inviter.name')
                    ->label(__('client.invited_by'))
                    ->color('gray')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('invitation_status_id')
                    ->label(__('client.invitation_status'))
                    ->options(fn (): array => ClientInvitationStatus::query()->orderBy('sort_order')->get()->pluck('label', 'id')->all())
                    ->native(false),
                TernaryFilter::make('is_existing_buyer')
                    ->label(__('client.invitation_type'))
                    ->placeholder(__('admin.all'))
                    ->trueLabel(__('client.buyer_existing'))
                    ->falseLabel(__('client.buyer_new'))
                    ->native(false),
                SelectFilter::make('delivery_status')
                    ->label(__('client.email_delivery_status'))
                    ->options([
                        ClientInvitation::DELIVERY_QUEUED => __('client.delivery.queued'),
                        ClientInvitation::DELIVERY_SENT => __('client.delivery.sent'),
                        ClientInvitation::DELIVERY_UNAVAILABLE => __('client.delivery.unavailable'),
                        ClientInvitation::DELIVERY_FAILED => __('client.delivery.failed'),
                    ])
                    ->native(false),
                SelectFilter::make('invited_by')
                    ->label(__('client.invited_by'))
                    ->options(fn (): array => BuyerProfileResource::internalStaffOptions())
                    ->searchable()
                    ->native(false)
                    ->visible($canViewAll),
                ResourceTable::dateRange('date', __('admin.date_range'), 'created_at'),
            ])
            ->recordActions([
                Action::make('resend')
                    ->label(__('client.resend_invitation'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->iconButton()
                    ->color('primary')
                    ->tooltip(__('client.resend_invitation'))
                    ->visible(fn (ClientInvitation $record): bool => $record->canResend() && (bool) auth()->user()?->can('resend', $record))
                    ->requiresConfirmation()
                    ->modalIcon(Heroicon::OutlinedPaperAirplane)
                    ->modalHeading(__('client.resend_confirm_heading'))
                    ->modalDescription(__('client.resend_confirm_desc'))
                    ->modalSubmitActionLabel(__('client.resend_invitation'))
                    ->schema([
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
                    ])
                    ->action(function (ClientInvitation $record, array $data, ClientInvitationHandlers\ListRecords $livewire): void {
                        try {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $senderKey = is_string($data['mail_sender'] ?? null) && trim($data['mail_sender']) !== ''
                                ? trim($data['mail_sender'])
                                : null;
                            $result = app(ClientInvitationService::class)->resend($actor, $record, $senderKey);
                            self::presentDeliveryOutcome($result['invitation'], $result['plain_url'], $livewire, isResend: true);
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title(collect($e->errors())->flatten()->first() ?: __('client.invite_cannot_resend'))
                                ->send();
                        }
                    })
                    ->registerModalActions([self::makeShowInvitationLinkAction()]),
                Action::make('revoke')
                    ->label(__('client.revoke_invitation'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->iconButton()
                    ->color('danger')
                    ->tooltip(__('client.revoke_invitation'))
                    ->visible(fn (ClientInvitation $record): bool => $record->canRevoke() && (bool) auth()->user()?->can('revoke', $record))
                    ->requiresConfirmation()
                    ->modalIcon(Heroicon::OutlinedNoSymbol)
                    ->modalIconColor('danger')
                    ->modalHeading(__('client.revoke_confirm_heading'))
                    ->modalDescription(__('client.revoke_confirm_desc'))
                    ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedNoSymbol))
                    ->modalSubmitActionLabel(__('client.revoke_invitation'))
                    ->action(function (ClientInvitation $record): void {
                        try {
                            /** @var User $actor */
                            $actor = auth()->user();
                            app(ClientInvitationService::class)->revoke($actor, $record);
                            Notification::make()->success()->title(__('client.invitation_revoked_notice'))->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title(collect($e->errors())->flatten()->first() ?: __('client.invite_cannot_revoke'))
                                ->send();
                        }
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon(static::getNavigationIcon());
    }

    public static function presentDeliveryOutcome(
        ClientInvitation $invitation,
        string $plainUrl,
        Page $livewire,
        bool $isResend = false,
    ): void {
        if ($invitation->delivery_status === ClientInvitation::DELIVERY_SENT) {
            Notification::make()
                ->success()
                ->title($isResend ? __('client.invitation_resent_notice') : __('client.invitation_sent_notice'))
                ->body(__('client.invitation_sent_body', ['email' => $invitation->email]))
                ->send();

            return;
        }

        if ($invitation->delivery_status === ClientInvitation::DELIVERY_QUEUED) {
            Notification::make()
                ->info()
                ->title($isResend ? __('client.invitation_requeued_notice') : __('client.invitation_queued_notice'))
                ->body(__('client.invitation_queued_body', ['email' => $invitation->email]))
                ->send();

            return;
        }

        $isUnavailable = $invitation->delivery_status === ClientInvitation::DELIVERY_UNAVAILABLE;

        Notification::make()
            ->warning()
            ->persistent()
            ->title($isUnavailable ? __('client.invitation_smtp_unavailable_title') : __('client.invitation_delivery_failed_title'))
            ->body($isUnavailable ? __('client.invitation_smtp_unavailable_body') : __('client.invitation_delivery_failed_body'))
            ->actions([
                Action::make('copy_invite_link')
                    ->label(__('client.copy_secure_invite_link'))
                    ->icon(Heroicon::OutlinedClipboardDocument)
                    ->button()
                    ->color('primary')
                    ->extraAttributes([
                        'x-on:click' => 'navigator.clipboard?.writeText('.Js::from($plainUrl).')',
                    ]),
            ])
            ->send();

        $livewire->mountAction('showInvitationLink', arguments: [
            'url' => $plainUrl,
            'email' => $invitation->email,
            'deliveryStatus' => $invitation->delivery_status,
            'expiresAt' => $invitation->expires_at->timezone(ResourceTable::zone())->format(ResourceTable::dateTimeFormat()),
        ]);
    }

    public static function makeShowInvitationLinkAction(): Action
    {
        return Action::make('showInvitationLink')
            ->modalHeading(__('client.secure_link_modal_heading'))
            ->modalDescription(__('client.secure_link_modal_desc'))
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedLink)
            ->schema(fn (array $arguments): array => [
                View::make('filament.invitation-link-modal')->viewData([
                    'url' => (string) ($arguments['url'] ?? ''),
                    'email' => (string) ($arguments['email'] ?? ''),
                    'deliveryStatus' => (string) ($arguments['deliveryStatus'] ?? 'unavailable'),
                    'expiresAt' => (string) ($arguments['expiresAt'] ?? ''),
                ]),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('admin.close'))
            ->cancelParentActions();
    }

    public static function getPages(): array
    {
        return [
            'index' => ClientInvitationHandlers\ListRecords::route('/'),
        ];
    }
}
