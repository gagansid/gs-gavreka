<?php

namespace App\Filament\Resources\QueueJobRunHandlers;

use App\Filament\Resources\QueueJobRunResource;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\User;
use App\Services\Queue\QueueWorkflowService;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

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
