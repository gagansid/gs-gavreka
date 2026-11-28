<?php

namespace App\Filament\Resources\QueueJobRunHandlers;

use App\Filament\Resources\MailSenderAccountResource;
use App\Filament\Resources\QueueJobRunResource;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\User;
use App\Services\MailRuntimeConfig;
use App\Services\MailSenderResolver;
use App\Services\Queue\QueueWorkflowService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ListRecords extends \App\Filament\Shared\ListRecords
{
    protected static string $resource = QueueJobRunResource::class;

    public ?string $activeChannel = null;

    public function mount(): void
    {
        $saved = session()->get($this->channelSessionKey());
        if (is_string($saved) && QueueChannel::query()->where('code', $saved)->where('is_active', true)->exists()) {
            $this->activeChannel = $saved;
        }

        parent::mount();
    }

    protected function channelSessionKey(): string
    {
        return 'gavreka.active_queue_channel.'.static::class;
    }

    public function selectChannel(?string $code): void
    {
        if ($code === null || $code === '' || $code === 'all') {
            $this->activeChannel = null;
            session()->forget($this->channelSessionKey());
        } elseif (QueueChannel::query()->where('code', $code)->where('is_active', true)->exists()) {
            $this->activeChannel = $code;
            session()->put($this->channelSessionKey(), $code);
        }

        $this->resetPage();
    }

    public function processQueueNow(): void
    {
        abort_unless(Gate::allows('dispatch', QueueJobRun::class), 403);

        $result = app(QueueWorkflowService::class)->runWorkerTick(maxSeconds: 20, maxJobs: 20);

        Notification::make()
            ->success()
            ->title(__('queues.notices.tick_processed', [
                'processed' => $result['processed'],
                'remaining' => $result['pending_after'],
            ]))
            ->send();
    }

    public function dispatchBackupNow(): void
    {
        abort_unless(Gate::allows('dispatch', QueueJobRun::class), 403);

        /** @var User $actor */
        $actor = auth()->user();
        $run = app(QueueWorkflowService::class)->dispatchBackup($actor);

        Notification::make()
            ->success()
            ->title(__('queues.notices.backup_dispatched', ['code' => $run->reference_code]))
            ->send();
    }

    protected function getHeaderActions(): array
    {
        if (! Gate::allows('dispatch', QueueJobRun::class)) {
            return [];
        }

        return [
            Action::make('processQueue')
                ->label(__('queues.actions.process_now'))
                ->icon(Heroicon::OutlinedPlay)
                ->color('primary')
                ->action(fn () => $this->processQueueNow()),
            ActionGroup::make([
                Action::make('dispatchEmail')
                    ->label(__('queues.actions.dispatch_email'))
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->modalWidth(Width::TwoExtraLarge)
                    ->modalIcon(Heroicon::OutlinedEnvelope)
                    ->modalHeading(__('queues.modals.dispatch_email_heading'))
                    ->modalDescription(__('queues.modals.dispatch_email_desc'))
                    ->modalSubmitActionLabel(__('queues.actions.dispatch_email'))
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 2])->schema([
                            Select::make('purpose')
                                ->label(__('queues.fields.email_purpose'))
                                ->options(fn (): array => MailSenderAccountResource::purposeOptions())
                                ->default('general')
                                ->selectablePlaceholder(false)
                                ->live(),
                            Select::make('mail_sender')
                                ->label(__('fields.mail_sender'))
                                ->options(fn (Get $get): array => app(MailSenderResolver::class)->selectOptions((string) ($get('purpose') ?: 'general')))
                                ->default('default')
                                ->searchable()
                                ->selectablePlaceholder(false)
                                ->disabled(fn (Get $get): bool => app(MailSenderResolver::class)->isLockedFor((string) ($get('purpose') ?: 'general')))
                                ->helperText(fn (Get $get): string => app(MailSenderResolver::class)->isLockedFor((string) ($get('purpose') ?: 'general'))
                                    ? __('mail_senders.helpers.locked_by_routing')
                                    : __('mail_senders.helpers.select_sender')),
                            TextInput::make('recipient_email')
                                ->label(__('queues.fields.recipient_email'))
                                ->email()
                                ->required()
                                ->maxLength(254)
                                ->default(fn (): ?string => auth()->user()?->email),
                            TextInput::make('subject')
                                ->label(__('queues.fields.subject'))
                                ->required()
                                ->maxLength(200),
                            Textarea::make('body')
                                ->label(__('queues.fields.message_body'))
                                ->required()
                                ->rows(5)
                                ->maxLength(10000)
                                ->columnSpanFull(),
                        ]),
                    ])
                    ->action(function (array $data): void {
                        try {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $purpose = is_string($data['purpose'] ?? null) && trim($data['purpose']) !== ''
                                ? trim($data['purpose'])
                                : 'general';
                            $senderKey = is_string($data['mail_sender'] ?? null) && trim($data['mail_sender']) !== ''
                                ? trim($data['mail_sender'])
                                : null;
                            $run = app(QueueWorkflowService::class)->dispatchEmail(
                                actor: $actor,
                                recipientEmail: (string) $data['recipient_email'],
                                subject: (string) $data['subject'],
                                body: (string) $data['body'],
                                senderKey: $senderKey,
                                purpose: $purpose,
                            );

                            Notification::make()
                                ->success()
                                ->title(__('queues.notices.email_dispatched', ['code' => $run->reference_code]))
                                ->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->warning()
                                ->title(collect($e->errors())->flatten()->first() ?: __('fields.test_email_smtp_required'))
                                ->send();
                        } catch (\Throwable $e) {
                            report($e);
                            Notification::make()
                                ->danger()
                                ->title(__('fields.test_email_failed'))
                                ->body(MailRuntimeConfig::diagnoseFailure($e))
                                ->send();
                        }
                    }),
                Action::make('dispatchWhatsApp')
                    ->label(__('queues.actions.dispatch_whatsapp'))
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->modalWidth(Width::Medium)
                    ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->modalHeading(__('queues.modals.dispatch_whatsapp_heading'))
                    ->modalDescription(__('queues.modals.dispatch_whatsapp_desc'))
                    ->modalSubmitActionLabel(__('queues.actions.dispatch_whatsapp'))
                    ->schema([
                        TextInput::make('phone')
                            ->label(__('admin.fields.phone'))
                            ->tel()
                            ->required()
                            ->maxLength(32)
                            ->default(fn (): ?string => auth()->user()?->phone)
                            ->placeholder('+62 812 3456 7890')
                            ->prefixIcon(Heroicon::OutlinedDevicePhoneMobile)
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                                if (User::normalizePhone((string) $value) === null) {
                                    $fail(__('security.phone_invalid'));
                                }
                            }),
                        Textarea::make('message')
                            ->label(__('queues.fields.whatsapp_message'))
                            ->required()
                            ->rows(4)
                            ->maxLength(4000),
                    ])
                    ->action(function (array $data): void {
                        try {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $run = app(QueueWorkflowService::class)->dispatchWhatsApp(
                                actor: $actor,
                                phone: (string) $data['phone'],
                                message: (string) $data['message'],
                            );

                            Notification::make()
                                ->success()
                                ->title(__('queues.notices.whatsapp_dispatched', ['code' => $run->reference_code]))
                                ->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->warning()
                                ->title(collect($e->errors())->flatten()->first() ?: __('security.whatsapp_unavailable'))
                                ->send();
                        } catch (\Throwable $e) {
                            report($e);
                            Notification::make()
                                ->danger()
                                ->title(__('fields.test_whatsapp_failed'))
                                ->send();
                        }
                    }),
                Action::make('dispatchBackup')
                    ->label(__('queues.actions.dispatch_backup'))
                    ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
                    ->action(fn () => $this->dispatchBackupNow()),
                Action::make('dispatchPaymentReconcile')
                    ->label(__('queues.actions.dispatch_payment_reconcile'))
                    ->icon(Heroicon::OutlinedCreditCard)
                    ->action(function (): void {
                        try {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $run = app(QueueWorkflowService::class)->dispatchPaymentReconcile($actor);

                            Notification::make()
                                ->success()
                                ->title(__('queues.notices.payment_reconcile_dispatched', ['code' => $run->reference_code]))
                                ->send();
                        } catch (\Throwable $e) {
                            report($e);
                            Notification::make()
                                ->danger()
                                ->title(__('queues.notices.dispatch_failed'))
                                ->send();
                        }
                    }),
            ])
                ->label(__('queues.actions.enqueue_menu'))
                ->icon(Heroicon::OutlinedPlusCircle)
                ->color('gray')
                ->button(),
        ];
    }

    protected function getTableQuery(): ?Builder
    {
        $query = parent::getTableQuery();
        if ($query && filled($this->activeChannel)) {
            $query->withChannelCode((string) $this->activeChannel);
        }

        return $query;
    }

    public function getHeader(): ?View
    {
        $canDispatch = Gate::allows('dispatch', QueueJobRun::class);

        return view('filament.admin.queue-jobs-stats', [
            'title' => $this->getTitle(),
            'breadcrumbs' => $this->getBreadcrumbs(),
            'stats' => QueueJobRunResource::summaryStats($this->activeChannel),
            'channels' => QueueJobRunResource::channelSummaries(),
            'activeChannel' => $this->activeChannel,
            'canDispatch' => $canDispatch,
            'actions' => $this->getCachedHeaderActions(),
        ]);
    }

    public function getTabs(): array
    {
        $base = fn (): Builder => QueueJobRun::query()
            ->withoutTrashed()
            ->when(filled($this->activeChannel), fn (Builder $q) => $q->withChannelCode((string) $this->activeChannel));

        $queued = (clone $base())->withStatusCode(QueueStatus::CODE_QUEUED)->count();
        $processing = (clone $base())->withStatusCode(QueueStatus::CODE_PROCESSING)->count();
        $retrying = (clone $base())->withStatusCode(QueueStatus::CODE_RETRYING)->count();
        $failed = (clone $base())->withStatusCode(QueueStatus::CODE_FAILED)->count();

        return [
            'all' => Tab::make(__('queues.tabs.all')),

            'queued' => Tab::make(__('queues.tabs.queued'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->withStatusCode(QueueStatus::CODE_QUEUED))
                ->badge($queued > 0 ? $queued : null)
                ->badgeColor('info'),

            'processing' => Tab::make(__('queues.tabs.processing'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->withStatusCode(QueueStatus::CODE_PROCESSING))
                ->badge($processing > 0 ? $processing : null)
                ->badgeColor('primary'),

            'retrying' => Tab::make(__('queues.tabs.retrying'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->withStatusCode(QueueStatus::CODE_RETRYING))
                ->badge($retrying > 0 ? $retrying : null)
                ->badgeColor('warning'),

            'failed' => Tab::make(__('queues.tabs.failed'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->withStatusCode(QueueStatus::CODE_FAILED))
                ->badge($failed > 0 ? $failed : null)
                ->badgeColor('danger'),

            'completed' => Tab::make(__('queues.tabs.completed'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->withStatusCode(QueueStatus::CODE_COMPLETED)),

            'cancelled' => Tab::make(__('queues.tabs.cancelled'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->withStatusCode(QueueStatus::CODE_CANCELLED)),
        ];
    }
}
