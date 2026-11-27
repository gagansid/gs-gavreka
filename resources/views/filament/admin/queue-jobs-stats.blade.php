@php
    $hb = $stats['heartbeat'];
    $hbLabel = match (true) {
        $hb['healthy'] => __('queues.kpi.worker_healthy', ['seconds' => $hb['age_seconds']]),
        $hb['age_seconds'] !== null => __('queues.kpi.worker_stale', ['minutes' => max(1, (int) round($hb['age_seconds'] / 60))]),
        default => __('queues.kpi.worker_waiting', ['driver' => strtoupper($hb['connection'])]),
    };
    $totalAll = collect($channels)->sum('total');
    $activeAll = collect($channels)->sum('active');
    $failedAll = collect($channels)->sum('failed');
    $avgDur = $stats['avg_duration_ms_24h'];
    $avgDurLabel = $avgDur === null
        ? '—'
        : ($avgDur < 1000 ? $avgDur.' ms' : number_format($avgDur / 1000, 1).' s');
@endphp

<div class="gv-stack" @if ($stats['active'] > 0) wire:poll.5s @endif>
    <header @class(['fi-header', 'fi-header-has-breadcrumbs' => filled($breadcrumbs)])>
        <div class="fi-header-heading-ctn">
            @if ($breadcrumbs)
                <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
            @endif
            <h1 class="fi-header-heading">{{ $title }}</h1>
        </div>

        @if ($canDispatch)
            <div class="fi-header-actions-ctn">
                <div class="fi-ac fi-align-start">
                    <button
                        type="button"
                        wire:click="processQueueNow"
                        wire:loading.attr="disabled"
                        class="gv-err-copy-btn"
                    >
                        <x-filament::icon icon="heroicon-o-play" />
                        <span>{{ __('queues.actions.process_now') }}</span>
                    </button>

                    <button
                        type="button"
                        wire:click="dispatchBackupNow"
                        wire:loading.attr="disabled"
                        class="gv-err-copy-btn"
                    >
                        <x-filament::icon icon="heroicon-o-archive-box-arrow-down" />
                        <span>{{ __('queues.actions.dispatch_backup') }}</span>
                    </button>
                </div>
            </div>
        @endif
    </header>

    <div class="gv-kpis">
        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('queues.kpi.active') }}</span>
            <strong class="gv-kpi-value">{{ number_format($stats['active']) }}</strong>
            <span class="gv-kpi-meta">
                {{ __('queues.kpi.active_meta', ['queued' => $stats['queued'], 'retrying' => $stats['retrying']]) }} · {{ $hbLabel }}
            </span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('queues.kpi.processing') }}</span>
            <strong class="gv-kpi-value">{{ number_format($stats['processing']) }}</strong>
            @if ($stats['processing'] > 0)
                <div class="gv-queue-kpi-progress">
                    <x-ui.progress-bar
                        :percent="$stats['avg_progress']"
                        tone="primary"
                        :step="__('queues.kpi.avg_progress_label')"
                        :animated="true"
                        size="sm"
                    />
                </div>
            @else
                <span class="gv-kpi-meta">{{ __('queues.kpi.idle_meta') }}</span>
            @endif
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('queues.kpi.failed') }}</span>
            <strong class="gv-kpi-value {{ $stats['failed'] > 0 ? 'gv-err-kpi-danger' : '' }}">{{ number_format($stats['failed']) }}</strong>
            <span class="gv-kpi-meta">
                @if ($stats['stale'] > 0)
                    {{ __('queues.kpi.stale_meta', ['count' => $stats['stale']]) }}
                @else
                    {{ __('queues.kpi.failed_meta', ['retryable' => $stats['retryable_failed']]) }}
                @endif
            </span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('queues.kpi.completed_24h') }}</span>
            <strong class="gv-kpi-value">{{ number_format($stats['completed_24h']) }}</strong>
            <span class="gv-kpi-meta">
                @if ($stats['success_rate_24h'] !== null)
                    {{ __('queues.kpi.completed_24h_meta', ['rate' => $stats['success_rate_24h'], 'avg' => $avgDurLabel]) }}
                @else
                    {{ __('queues.kpi.no_runs_24h') }}
                @endif
            </span>
        </div>
    </div>

    {{-- Interactive Channel Group Strip --}}
    @if ($channels !== [])
        <nav class="gv-queue-channels" aria-label="{{ __('queues.channel_strip_label') }}">
            <button
                type="button"
                wire:click="selectChannel('all')"
                @class(['gv-queue-pill', 'gv-queue-pill-active' => blank($activeChannel)])
                aria-pressed="{{ blank($activeChannel) ? 'true' : 'false' }}"
            >
                <x-filament::icon icon="heroicon-o-squares-2x2" class="gv-queue-pill-icon" />
                <span class="gv-queue-pill-name">{{ __('queues.all_channels') }}</span>
                <span class="gv-queue-pill-count">{{ number_format($totalAll) }}</span>
                @if ($activeAll > 0)
                    <span class="gv-queue-pill-dot gv-queue-dot-active" title="{{ __('queues.active_count_tooltip', ['count' => $activeAll]) }}"></span>
                @endif
                @if ($failedAll > 0)
                    <span class="gv-queue-pill-failed" title="{{ __('queues.failed_count_tooltip', ['count' => $failedAll]) }}">{{ number_format($failedAll) }}</span>
                @endif
            </button>

            @foreach ($channels as $ch)
                <button
                    type="button"
                    wire:click="selectChannel('{{ $ch['code'] }}')"
                    @class(['gv-queue-pill', 'gv-queue-pill-active' => $activeChannel === $ch['code']])
                    aria-pressed="{{ $activeChannel === $ch['code'] ? 'true' : 'false' }}"
                >
                    <x-filament::icon :icon="$ch['icon']" class="gv-queue-pill-icon" />
                    <span class="gv-queue-pill-name">{{ $ch['label'] }}</span>
                    <span class="gv-queue-pill-count">{{ number_format($ch['total']) }}</span>
                    @if ($ch['processing'] > 0)
                        <span class="gv-queue-pill-dot gv-queue-dot-active" title="{{ __('queues.processing_count_tooltip', ['count' => $ch['processing']]) }}"></span>
                    @endif
                    @if ($ch['failed'] > 0)
                        <span class="gv-queue-pill-failed" title="{{ __('queues.failed_count_tooltip', ['count' => $ch['failed']]) }}">{{ number_format($ch['failed']) }}</span>
                    @endif
                </button>
            @endforeach
        </nav>
    @endif
</div>
