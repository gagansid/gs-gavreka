@php
    $fmt = fn ($dt) => $dt ? $dt->copy()->timezone($zone)->translatedFormat($format.':s') : '—';
    $rel = fn ($dt) => $dt ? $dt->copy()->timezone($zone)->diffForHumans() : null;
    $payloadJson = $record->payload_summary ? json_encode($record->payload_summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $resultJson = $record->result_summary ? json_encode($record->result_summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $tracePlain = collect($frames)->map(fn ($f) => sprintf('#%d %s%s — %s', $f['index'], $f['file'], $f['line'] ? ':'.$f['line'] : '', $f['call']))->implode("\n");
    $itemsText = $record->total_items !== null && $record->total_items > 0
        ? __('queues.items_progress', ['processed' => number_format($record->processed_items), 'total' => number_format($record->total_items)])
        : null;
    $isLive = ! $record->isTerminal() && ! $record->trashed();
@endphp

<x-filament-panels::page>
    <div class="gv-stack gv-err-detail" @if ($isLive) wire:poll.4s @endif>
        @if ($record->trashed())
            <div class="gv-err-banner gv-err-banner-muted" role="status">
                <x-filament::icon icon="heroicon-o-trash" class="gv-err-banner-icon" />
                <div>
                    <strong>{{ __('queues.trashed_banner_title') }}</strong>
                    <p>{{ __('queues.trashed_banner_desc', ['time' => $fmt($record->deleted_at)]) }}</p>
                </div>
            </div>
        @endif

        @if ($record->isFailed())
            <div class="gv-err-banner gv-err-banner-danger" role="alert">
                <x-filament::icon icon="heroicon-o-x-circle" class="gv-err-banner-icon" />
                <div>
                    <strong>{{ __('queues.failed_banner_title') }}</strong>
                    <p>
                        {{ $record->error_message ?: __('queues.failed_banner_fallback') }}
                        @if ($errorLogUrl)
                            <a class="gv-card-link" {{ \Filament\Support\generate_href_html($errorLogUrl) }}>{{ __('queues.actions.open_error_log') }} &rarr;</a>
                        @endif
                    </p>
                </div>
            </div>
        @elseif ($record->isStale())
            <div class="gv-err-banner gv-err-banner-danger" role="alert">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="gv-err-banner-icon" />
                <div>
                    <strong>{{ __('queues.stale_banner_title') }}</strong>
                    <p>{{ __('queues.stale_banner_desc', ['timeout' => $record->timeout_seconds]) }}</p>
                </div>
            </div>
        @elseif ($record->is_cancellation_requested && ! $record->isCancelled())
            <div class="gv-err-banner gv-err-banner-muted" role="status">
                <x-filament::icon icon="heroicon-o-no-symbol" class="gv-err-banner-icon" />
                <div>
                    <strong>{{ __('queues.cancelling_banner_title') }}</strong>
                    <p>{{ __('queues.cancelling_banner_desc') }}</p>
                </div>
            </div>
        @elseif ($record->isCancelled())
            <div class="gv-err-banner gv-err-banner-muted" role="status">
                <x-filament::icon icon="heroicon-o-no-symbol" class="gv-err-banner-icon" />
                <div>
                    <strong>{{ __('queues.cancelled_banner_title') }}</strong>
                    <p>{{ $record->cancellation_reason ?: __('queues.cancelled_banner_desc', ['time' => $fmt($record->cancelled_at)]) }}</p>
                </div>
            </div>
        @endif

        {{-- Hero Summary & Live Progress Bar --}}
        <section class="gv-card">
            <div class="gv-card-body gv-stack">
                <div class="gv-err-head">
                    <div class="gv-err-head-main">
                        <div class="gv-err-badges">
                            <x-ui.badge
                                :label="$record->channel?->label ?? $record->queue_name"
                                :tone="$record->channel?->color ?? 'gray'"
                                :icon="$record->channel?->icon"
                            />
                            <x-ui.badge
                                :label="$record->status?->label ?? '—'"
                                :tone="$record->status?->color ?? 'gray'"
                                :icon="$record->status?->icon"
                            />
                            <x-ui.badge
                                :label="__('queues.attempt_badge', ['current' => $record->attempts, 'max' => $record->max_tries])"
                                :tone="$record->attempts > 1 ? 'warning' : 'gray'"
                            />
                            <x-ui.badge
                                :label="$record->formattedDuration()"
                                tone="gray"
                                icon="heroicon-o-clock"
                            />
                            @if ($isLive)
                                <x-ui.badge :label="__('queues.live_polling_badge')" tone="primary" icon="heroicon-o-signal" />
                            @endif
                            @if (filled($record->batch_id))
                                <x-ui.badge :label="__('queues.batch_tag')" tone="info" icon="heroicon-o-squares-2x2" />
                            @endif
                        </div>

                        <h2 class="gv-err-title">{{ $record->display_name }}</h2>

                        <p class="gv-err-sub">
                            <code>{{ $record->reference_code }}</code>
                            <span>·</span>
                            <code>{{ $record->job_class }}</code>
                            @if (filled($record->subject_label))
                                <span>·</span>
                                <span>{{ $record->subject_label }}</span>
                            @endif
                        </p>
                    </div>

                    <div class="gv-err-head-tools" x-data="{ copied: false, text: @js($copySummary) }">
                        <button
                            type="button"
                            class="gv-err-copy-btn"
                            x-on:click="navigator.clipboard?.writeText(text).then(() => { copied = true; setTimeout(() => copied = false, 2000); })"
                        >
                            <x-filament::icon icon="heroicon-o-clipboard-document" />
                            <span x-show="!copied">{{ __('queues.actions.copy_summary') }}</span>
                            <span x-show="copied" x-cloak>{{ __('queues.copied') }}</span>
                        </button>
                    </div>
                </div>

                <div class="gv-queue-hero-progress">
                    <x-ui.progress-bar
                        :percent="$record->progress_percent"
                        :tone="$record->progressTone()"
                        :step="$record->current_step ?: ($record->status?->label ?? null)"
                        :items="$itemsText"
                        :animated="$record->isProcessing() || $record->isRetrying()"
                        size="lg"
                    />
                </div>
            </div>
        </section>

        {{-- Batch Overview Card --}}
        @if ($batchSummary !== null)
            <section class="gv-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-squares-2x2" class="gv-card-icon" />
                    <div>
                        <h2>{{ __('queues.batch_heading') }}</h2>
                        <p>{{ __('queues.batch_desc', ['name' => $batchSummary['name'], 'processed' => $batchSummary['processed_jobs'], 'total' => $batchSummary['total_jobs'], 'failed' => $batchSummary['failed_jobs']]) }}</p>
                    </div>
                    <div class="gv-err-advisor-meta">
                        <span class="gv-err-rule-pill">{{ $batchSummary['id'] }}</span>
                    </div>
                </header>
                <div class="gv-card-body gv-stack">
                    <x-ui.progress-bar
                        :percent="$batchSummary['progress']"
                        :tone="$batchSummary['failed_jobs'] > 0 ? 'warning' : ($batchSummary['finished'] ? 'success' : 'primary')"
                        :step="__('queues.batch_progress_label', ['pending' => $batchSummary['pending_jobs']])"
                        :items="$batchSummary['processed_jobs'].'/'.$batchSummary['total_jobs']"
                        :animated="! $batchSummary['finished'] && ! $batchSummary['cancelled']"
                        size="md"
                    />

                    @if ($batchSiblings->count() > 1)
                        <div class="gv-table-scroll">
                            <table class="gv-mini-table">
                                <thead>
                                    <tr>
                                        <th>{{ __('queues.fields.reference_code') }}</th>
                                        <th>{{ __('queues.fields.job') }}</th>
                                        <th>{{ __('queues.fields.status') }}</th>
                                        <th>{{ __('queues.fields.progress') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($batchSiblings as $sibling)
                                        <tr>
                                            <td>
                                                @if ($sibling->id === $record->id)
                                                    <strong><code>{{ $sibling->reference_code }}</code></strong>
                                                @else
                                                    <a class="gv-card-link" {{ \Filament\Support\generate_href_html(\App\Filament\Resources\QueueJobRunResource::getUrl('view', ['record' => $sibling])) }}><code>{{ $sibling->reference_code }}</code></a>
                                                @endif
                                            </td>
                                            <td>{{ $sibling->display_name }}</td>
                                            <td><x-ui.badge :label="$sibling->status?->label ?? '—'" :tone="$sibling->status?->color ?? 'gray'" /></td>
                                            <td class="gv-num">{{ $sibling->progress_percent }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        {{-- 2-Column Diagnostic & Metadata Grid --}}
        <div class="gv-err-grid">
            <div class="gv-stack">
                @if (filled($record->error_message) || $frames !== [])
                    <section class="gv-card">
                        <header class="gv-card-header">
                            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="gv-card-icon" />
                            <div>
                                <h2>{{ __('queues.error_heading') }}</h2>
                                <p>{{ $record->error_class ?: __('queues.error_desc') }}</p>
                            </div>
                            @if ($errorLogUrl)
                                <div class="gv-err-header-actions">
                                    <a class="gv-card-link gv-err-related-link" {{ \Filament\Support\generate_href_html($errorLogUrl) }}>
                                        {{ __('queues.actions.open_error_log') }} &rarr;
                                    </a>
                                </div>
                            @endif
                        </header>
                        <div class="gv-card-body gv-stack">
                            @if (filled($record->error_message))
                                <pre class="gv-err-pre">{{ $record->error_message }}</pre>
                            @endif

                            @if ($frames !== [])
                                <div class="gv-queue-trace-head">
                                    <strong>{{ __('queues.stack_trace_heading', ['count' => count($frames)]) }}</strong>
                                    <div x-data="{ copied: false, trace: @js($tracePlain) }">
                                        <button
                                            type="button"
                                            class="gv-err-copy-btn"
                                            x-on:click="navigator.clipboard?.writeText(trace).then(() => { copied = true; setTimeout(() => copied = false, 2000); })"
                                        >
                                            <x-filament::icon icon="heroicon-o-clipboard" />
                                            <span x-show="!copied">{{ __('queues.actions.copy_trace') }}</span>
                                            <span x-show="copied" x-cloak>{{ __('queues.copied') }}</span>
                                        </button>
                                    </div>
                                </div>
                                <ol class="gv-err-trace-list">
                                    @foreach ($frames as $frame)
                                        <li @class(['gv-err-frame', 'gv-err-frame-app' => ! empty($frame['is_app'])])>
                                            <span class="gv-err-frame-idx">#{{ $frame['index'] }}</span>
                                            <div class="gv-err-frame-body">
                                                <div class="gv-err-frame-file">
                                                    @if (! empty($frame['is_app']))
                                                        <x-ui.badge label="APP" tone="primary" />
                                                    @endif
                                                    <code>{{ $frame['file'] }}{{ isset($frame['line']) && $frame['line'] ? ':'.$frame['line'] : '' }}</code>
                                                </div>
                                                @if (! empty($frame['call']))
                                                    <code class="gv-err-frame-call">{{ $frame['call'] }}</code>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </div>
                    </section>
                @endif

                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-shield-check" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('queues.payload_heading') }}</h2>
                            <p>{{ __('queues.payload_desc') }}</p>
                        </div>
                    </header>
                    <div class="gv-card-body">
                        @if ($payloadJson)
                            <pre class="gv-err-pre gv-err-json">{{ $payloadJson }}</pre>
                        @else
                            <p class="gv-empty">{{ __('queues.payload_empty') }}</p>
                        @endif
                    </div>
                </section>

                @if ($resultJson)
                    <section class="gv-card">
                        <header class="gv-card-header">
                            <x-filament::icon icon="heroicon-o-check-badge" class="gv-card-icon" />
                            <div>
                                <h2>{{ __('queues.result_heading') }}</h2>
                                <p>{{ __('queues.result_desc') }}</p>
                            </div>
                        </header>
                        <div class="gv-card-body">
                            <pre class="gv-err-pre gv-err-json">{{ $resultJson }}</pre>
                        </div>
                    </section>
                @endif
            </div>

            <div class="gv-stack">
                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-cpu-chip" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('queues.metadata_heading') }}</h2>
                        </div>
                    </header>
                    <div class="gv-card-body">
                        <dl class="gv-facts gv-err-facts">
                            <div><dt>{{ __('queues.fields.reference_code') }}</dt><dd><code>{{ $record->reference_code }}</code></dd></div>
                            <div><dt>{{ __('queues.fields.channel') }}</dt><dd>{{ $record->channel?->label ?? $record->queue_name }} (<code>{{ $record->queue_name }}</code>)</dd></div>
                            <div><dt>{{ __('queues.fields.connection') }}</dt><dd><code>{{ $record->connection }}</code></dd></div>
                            <div><dt>{{ __('queues.fields.priority') }}</dt><dd>{{ $record->priority }}</dd></div>
                            <div><dt>{{ __('queues.fields.attempts') }}</dt><dd>{{ $record->attempts }} / {{ $record->max_tries }}</dd></div>
                            <div><dt>{{ __('queues.fields.timeout_seconds') }}</dt><dd>{{ $record->timeout_seconds }} s</dd></div>
                            <div><dt>{{ __('queues.fields.worker_host') }}</dt><dd>{{ $record->worker_host ?: '—' }}</dd></div>
                            <div><dt>{{ __('queues.fields.triggered_by') }}</dt><dd>{{ $record->triggeredBy?->name ?? $record->triggered_by_name ?? __('admin.system') }}</dd></div>
                            @if ($record->parentRun)
                                <div>
                                    <dt>{{ __('queues.fields.parent_run') }}</dt>
                                    <dd>
                                        <a class="gv-card-link" {{ \Filament\Support\generate_href_html(\App\Filament\Resources\QueueJobRunResource::getUrl('view', ['record' => $record->parentRun])) }}>
                                            <code>{{ $record->parentRun->reference_code }}</code>
                                        </a>
                                    </dd>
                                </div>
                            @endif
                            @if ($record->retryChildren->isNotEmpty())
                                <div>
                                    <dt>{{ __('queues.fields.retry_runs') }}</dt>
                                    <dd class="gv-err-badges">
                                        @foreach ($record->retryChildren->take(5) as $child)
                                            <a class="gv-card-link" {{ \Filament\Support\generate_href_html(\App\Filament\Resources\QueueJobRunResource::getUrl('view', ['record' => $child])) }}>
                                                <code>{{ $child->reference_code }}</code>
                                            </a>
                                        @endforeach
                                    </dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                </section>

                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-clock" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('queues.timeline_heading') }}</h2>
                            <p>{{ __('queues.timezone_note', ['zone' => $zone]) }}</p>
                        </div>
                    </header>
                    <div class="gv-card-body">
                        <dl class="gv-facts gv-err-facts">
                            <div><dt>{{ __('queues.fields.queued_at') }}</dt><dd>{{ $fmt($record->queued_at) }}@if ($rel($record->queued_at)) <small>({{ $rel($record->queued_at) }})</small>@endif</dd></div>
                            <div><dt>{{ __('queues.fields.started_at') }}</dt><dd>{{ $fmt($record->started_at) }}</dd></div>
                            <div><dt>{{ __('queues.fields.last_heartbeat_at') }}</dt><dd>{{ $fmt($record->last_heartbeat_at) }}</dd></div>
                            <div><dt>{{ __('queues.fields.finished_at') }}</dt><dd>{{ $fmt($record->finished_at) }}</dd></div>
                            @if ($record->cancelled_at)
                                <div><dt>{{ __('queues.fields.cancelled_at') }}</dt><dd>{{ $fmt($record->cancelled_at) }}</dd></div>
                            @endif
                            <div><dt>{{ __('queues.fields.duration') }}</dt><dd><strong>{{ $record->formattedDuration() }}</strong></dd></div>
                        </dl>
                    </div>
                </section>
            </div>
        </div>

        {{-- Chronological Progress & Lifecycle Events --}}
        <section class="gv-card">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-list-bullet" class="gv-card-icon" />
                <div>
                    <h2>{{ __('queues.events_heading') }}</h2>
                    <p>{{ __('queues.events_desc', ['shown' => $events->count(), 'stored' => $eventsTotal]) }}</p>
                </div>
            </header>
            <div class="gv-card-body gv-flush gv-table-scroll">
                @if ($events->isEmpty())
                    <p class="gv-empty">{{ __('queues.events_empty') }}</p>
                @else
                    <table class="gv-mini-table">
                        <thead>
                            <tr>
                                <th>{{ __('admin.time') }}</th>
                                <th>{{ __('queues.fields.event_type') }}</th>
                                <th>{{ __('queues.fields.attempts') }}</th>
                                <th>{{ __('queues.fields.progress') }}</th>
                                <th>{{ __('queues.fields.step_message') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($events as $event)
                                <tr>
                                    <td style="white-space: nowrap;">{{ $fmt($event->occurred_at) }}</td>
                                    <td><x-ui.badge :label="__('queues.event_types.'.$event->event_type)" :tone="$event->tone()" /></td>
                                    <td class="gv-num">#{{ $event->attempt }}</td>
                                    <td class="gv-num">{{ $event->progress_percent }}%</td>
                                    <td class="gv-err-break">{{ $event->message }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            @if ($eventsTotal > $events->count())
                <div class="gv-card-body gv-err-more-bar">
                    <button type="button" wire:click="loadMoreEvents" class="gv-err-copy-btn">
                        {{ __('queues.actions.load_more_events') }}
                    </button>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
