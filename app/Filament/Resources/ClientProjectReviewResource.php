<?php

namespace App\Filament\Resources;

use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\RecordResource;
use App\Filament\Shared\ResourceTable;
use App\Models\ClientProject;
use App\Models\ClientProjectReview;
use App\Models\User;
use App\Services\ClientReviewService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ClientProjectReviewResource extends RecordResource
{
    protected static ?string $model = ClientProjectReview::class;

    protected static ?string $slug = 'client-reviews';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.client_projects');
    }

    public static function getNavigationSort(): ?int
    {
        return 9;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', ClientProjectReview::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutTrashed()
            ->forInternalUser(auth()->user())
            ->with(['project.buyerProfile.user', 'buyer', 'approver', 'adminReplier']);
    }

    /**
     * Scoped aggregate rating statistics displayed above the reviews table.
     *
     * @return array{
     *   total: int,
     *   approved_public: int,
     *   pending_moderation: int,
     *   replied: int,
     *   overall_avg: ?float,
     *   quality_avg: ?float,
     *   communication_avg: ?float,
     *   timeliness_avg: ?float,
     *   transparency_avg: ?float
     * }
     */
    public static function summaryStats(): array
    {
        $base = static::getEloquentQuery();
        $total = (clone $base)->count();

        $avg = fn (string $col): ?float => ($val = (clone $base)->whereNotNull($col)->avg($col)) !== null
            ? round((float) $val, 1)
            : null;

        return [
            'total' => $total,
            'approved_public' => (clone $base)->where('allow_public_display', true)->where('is_approved_for_public', true)->count(),
            'pending_moderation' => (clone $base)->where('allow_public_display', true)->where('is_approved_for_public', false)->count(),
            'replied' => (clone $base)->whereNotNull('admin_reply')->count(),
            'overall_avg' => $total > 0 ? $avg('overall_rating') : null,
            'quality_avg' => $avg('quality_rating'),
            'communication_avg' => $avg('communication_rating'),
            'timeliness_avg' => $avg('timeliness_rating'),
            'transparency_avg' => $avg('transparency_rating'),
        ];
    }

    public static function table(Table $table): Table
    {
        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();

        return $table
            ->heading(view('filament.table-heading', ['icon' => static::getNavigationIcon(), 'label' => static::getPluralModelLabel()]))
            ->columns([
                TextColumn::make('project.code')
                    ->label(__('admin.models.ClientProject'))
                    ->weight(FontWeight::Medium)
                    ->description(fn (ClientProjectReview $record): ?string => $record->project?->title)
                    ->url(fn (ClientProjectReview $record): ?string => $record->project instanceof ClientProject
                        ? ClientProjectResource::getUrl('view', ['record' => $record->project]).'?tab=reviews'
                        : null)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.$search.'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('public_comment', 'like', $like)
                            ->orWhere('private_feedback', 'like', $like)
                            ->orWhere('display_name', 'like', $like)
                            ->orWhereHas('project', fn (Builder $p) => $p->where('code', 'like', $like)->orWhere('title', 'like', $like))
                            ->orWhereHas('buyer', fn (Builder $u) => $u->where('name', 'like', $like)));
                    }),
                TextColumn::make('buyer.name')
                    ->label(__('client.buyer_name'))
                    ->description(fn (ClientProjectReview $record): ?string => filled($record->display_role) ? $record->display_role : null)
                    ->wrap(),
                BadgeColumn::make('overall_rating')
                    ->label(__('client.rating_col'))
                    ->color(fn (int $state): string => match (true) {
                        $state >= 4 => 'success',
                        $state === 3 => 'warning',
                        default => 'danger',
                    })
                    ->badgeLabel(fn (int $state): string => '★ '.$state.' / 5')
                    ->sortable(),
                BadgeColumn::make('allow_public_display')
                    ->label(__('client.public_consent_col'))
                    ->color(fn (bool $state): string => $state ? 'info' : 'gray')
                    ->badgeLabel(fn (bool $state): string => $state ? __('client.consent_granted') : __('client.consent_private_only')),
                BadgeColumn::make('is_approved_for_public')
                    ->label(__('client.publication_status_col'))
                    ->color(fn (ClientProjectReview $record): string => match (true) {
                        $record->isApprovedForPublicDisplay() => 'success',
                        $record->allow_public_display => 'warning',
                        default => 'gray',
                    })
                    ->badgeLabel(fn (ClientProjectReview $record): string => match (true) {
                        $record->isApprovedForPublicDisplay() => __('client.review_status_published'),
                        $record->allow_public_display => __('client.review_status_pending_moderation'),
                        default => __('client.review_status_not_publishable'),
                    }),
                BadgeColumn::make('admin_reply_status')
                    ->label(__('client.reply_col'))
                    ->state(fn (ClientProjectReview $record): bool => $record->hasAdminReply())
                    ->color(fn (bool $state): string => $state ? 'primary' : 'gray')
                    ->badgeLabel(fn (bool $state): string => $state ? __('client.review_replied_badge') : __('client.review_unreplied_badge')),
                TextColumn::make('created_at')
                    ->label(__('admin.fields.created_at'))
                    ->dateTime($format, $zone)
                    ->sortable()
                    ->color('gray'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('overall_rating')
                    ->label(__('client.overall_rating'))
                    ->native(false)
                    ->options([
                        '5' => '★★★★★ (5)',
                        '4' => '★★★★☆ (4)',
                        '3' => '★★★☆☆ (3)',
                        '2' => '★★☆☆☆ (2)',
                        '1' => '★☆☆☆☆ (1)',
                    ]),
                TernaryFilter::make('allow_public_display')
                    ->label(__('client.public_consent_col'))
                    ->native(false),
                TernaryFilter::make('is_approved_for_public')
                    ->label(__('client.publication_status_col'))
                    ->native(false),
                TernaryFilter::make('has_reply')
                    ->label(__('client.admin_reply_label'))
                    ->native(false)
                    ->queries(
                        true: fn (Builder $q): Builder => $q->whereNotNull('admin_reply'),
                        false: fn (Builder $q): Builder => $q->whereNull('admin_reply'),
                    ),
                ResourceTable::dateRange('date', __('admin.fields.created_at'), 'created_at'),
            ])
            ->recordActions([
                Action::make('viewDetail')
                    ->label(__('client.view_review_detail'))
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->color('info')
                    ->tooltip(__('client.view_review_detail'))
                    ->modalHeading(fn (ClientProjectReview $record): string => __('client.review_detail_heading', [
                        'code' => $record->project?->code ?? '—',
                    ]))
                    ->modalWidth(Width::TwoExtraLarge)
                    ->modalContent(fn (ClientProjectReview $record) => view('filament.admin.client-review-detail', [
                        'review' => $record->loadMissing(['project', 'buyer', 'approver', 'adminReplier']),
                        'zone' => ResourceTable::zone(),
                        'dateTimeFormat' => ResourceTable::dateTimeFormat(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.close')),

                Action::make('reply')
                    ->label(__('client.reply_review_btn'))
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->iconButton()
                    ->color('primary')
                    ->tooltip(__('client.reply_review_btn'))
                    ->visible(fn (ClientProjectReview $record): bool => Gate::allows('reply', $record))
                    ->modalWidth(Width::Large)
                    ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->modalHeading(__('client.reply_review_heading'))
                    ->modalSubmitActionLabel(__('client.save_reply_btn'))
                    ->fillForm(fn (ClientProjectReview $record): array => [
                        'admin_reply' => $record->admin_reply ?? '',
                    ])
                    ->schema([
                        Textarea::make('admin_reply')
                            ->label(__('client.admin_reply_label'))
                            ->required()
                            ->minLength(2)
                            ->maxLength(4000)
                            ->rows(4)
                            ->placeholder(__('client.admin_reply_placeholder')),
                    ])
                    ->action(function (ClientProjectReview $record, array $data): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(ClientReviewService::class)->reply($record, $actor, (string) ($data['admin_reply'] ?? ''));

                        Notification::make()
                            ->success()
                            ->title(__('client.review_reply_saved_notice'))
                            ->send();
                    }),

                ActionGroup::make([
                    Action::make('approvePublic')
                        ->label(__('client.approve_public_review_btn'))
                        ->icon(Heroicon::OutlinedCheckBadge)
                        ->color('success')
                        ->visible(fn (ClientProjectReview $record): bool => Gate::allows('moderate', $record) && ! $record->is_approved_for_public)
                        ->disabled(fn (ClientProjectReview $record): bool => ! $record->allow_public_display)
                        ->tooltip(fn (ClientProjectReview $record): ?string => ! $record->allow_public_display ? __('client.review_consent_required_tooltip') : null)
                        ->requiresConfirmation()
                        ->modalHeading(__('client.approve_public_review_heading'))
                        ->modalDescription(__('client.approve_public_review_desc'))
                        ->action(function (ClientProjectReview $record): void {
                            try {
                                /** @var User $actor */
                                $actor = auth()->user();
                                app(ClientReviewService::class)->moderate($record, $actor, true);

                                Notification::make()
                                    ->success()
                                    ->title(__('client.review_approved_public_notice'))
                                    ->send();
                            } catch (ValidationException $e) {
                                Notification::make()
                                    ->danger()
                                    ->title(collect($e->errors())->flatten()->first() ?: __('client.review_consent_required_for_approval'))
                                    ->send();
                            }
                        }),

                    Action::make('revokePublic')
                        ->label(__('client.revoke_public_review_btn'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('warning')
                        ->visible(fn (ClientProjectReview $record): bool => Gate::allows('moderate', $record) && $record->is_approved_for_public)
                        ->requiresConfirmation()
                        ->modalHeading(__('client.revoke_public_review_heading'))
                        ->modalDescription(__('client.revoke_public_review_desc'))
                        ->action(function (ClientProjectReview $record): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            app(ClientReviewService::class)->moderate($record, $actor, false);

                            Notification::make()
                                ->success()
                                ->title(__('client.review_revoked_public_notice'))
                                ->send();
                        }),

                    Action::make('unlockReview')
                        ->label(__('client.unlock_review_btn'))
                        ->icon(Heroicon::OutlinedLockOpen)
                        ->color('gray')
                        ->visible(fn (ClientProjectReview $record): bool => Gate::allows('moderate', $record) && $record->isLocked())
                        ->requiresConfirmation()
                        ->modalHeading(__('client.unlock_review_heading'))
                        ->modalDescription(__('client.unlock_review_desc'))
                        ->action(function (ClientProjectReview $record): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            app(ClientReviewService::class)->unlock($record, $actor);

                            Notification::make()
                                ->success()
                                ->title(__('client.review_unlocked_notice'))
                                ->send();
                        }),
                ])->icon(Heroicon::OutlinedEllipsisVertical)->color('gray')->tooltip(__('admin.more')),
            ])
            ->recordUrl(null)
            ->recordAction('viewDetail');
    }

    public static function getPages(): array
    {
        return [
            'index' => ClientProjectReviewHandlers\ListRecords::route('/'),
        ];
    }
}
