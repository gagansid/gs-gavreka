@php
    $fmt = fn ($dt) => $dt ? $dt->copy()->timezone($zone)->translatedFormat($format.':s') : '—';
    $rel = fn ($dt) => $dt ? $dt->copy()->timezone($zone)->diffForHumans() : null;
    $sourceTone = \App\Filament\Resources\SystemErrorLogResource::sourceTone($record->source);
    $contextJson = $record->context ? json_encode($record->context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $tracePlain = collect($frames)->map(fn ($f) => sprintf('#%d %s%s — %s', $f['index'], $f['file'], $f['line'] ? ':'.$f['line'] : '', $f['call']))->implode("\n");
@endphp

<x-filament-panels::page>
    <div class="gv-stack gv-err-detail">
        @if ($record->trashed())
            <div class="gv-err-banner gv-err-banner-muted" role="status">
                <x-filament::icon icon="heroicon-o-trash" class="gv-err-banner-icon" />
                <div>
                    <strong>{{ __('error_logs.trashed_banner_title') }}</strong>
                    <p>{{ __('error_logs.trashed_banner_desc', ['time' => $fmt($record->deleted_at)]) }}</p>
                </div>
            </div>
        @endif

        @if ($record->is_regressed)
            <div class="gv-err-banner gv-err-banner-danger" role="alert">
                <x-filament::icon icon="heroicon-o-arrow-path" class="gv-err-banner-icon" />
                <div>
                    <strong>{{ __('error_logs.regressed_banner_title') }}</strong>
                    <p>{{ __('error_logs.regressed_banner_desc', ['count' => $record->reopened_count, 'time' => $fmt($record->reopened_at)]) }}</p>
                </div>
            </div>
        @endif

        {{-- Summary & Badge Bar --}}
        <section class="gv-card">
            <div class="gv-card-body gv-err-head">
                <div class="gv-err-head-main">
                    <div class="gv-err-badges">
                        <x-ui.badge :label="$record->severity?->label ?? '—'" :tone="$record->severity?->color ?? 'gray'" :icon="$record->severity?->icon" />
                        <x-ui.badge :label="$record->status?->label ?? '—'" :tone="$record->status?->color ?? 'gray'" :icon="$record->status?->icon" />
                        <x-ui.badge :label="'×'.number_format($record->occurrence_count)" :tone="$record->occurrence_count >= 10 ? 'danger' : ($record->occurrence_count >= 3 ? 'warning' : 'gray')" />
                        <x-ui.badge :label="__('error_logs.sources.'.($record->source ?: 'system')).($record->http_status ? ' · HTTP '.$record->http_status : '')" :tone="$sourceTone" />
                        <x-ui.badge :label="__('error_logs.categories.'.($record->category ?: 'unknown'))" tone="gray" />
                        @if ($record->is_regressed)
                            <x-ui.badge :label="__('error_logs.regressed_badge')" tone="danger" icon="heroicon-o-arrow-path" />
                        @endif
                    </div>

                    <h2 class="gv-err-title">{{ $record->title }}</h2>

                    @if ($record->fileLocation() || $record->exception_class)
                        <p class="gv-err-sub">
                            @if ($record->exception_class)
                                <code>{{ $record->exception_class }}</code>
                            @endif
                            @if ($record->fileLocation())
                                <span>·</span>
                                <code>{{ $record->fileLocation() }}</code>
                            @endif
                        </p>
                    @endif
                </div>

                <div class="gv-err-head-tools" x-data="{ copied: false, text: @js($copySummary) }">
                    <button
                        type="button"
                        class="gv-err-copy-btn"
                        x-on:click="navigator.clipboard?.writeText(text).then(() => { copied = true; setTimeout(() => copied = false, 2000); })"
                    >
                        <x-filament::icon icon="heroicon-o-clipboard-document" />
                        <span x-show="!copied">{{ __('error_logs.actions.copy_summary') }}</span>
                        <span x-show="copied" x-cloak>{{ __('error_logs.copied') }}</span>
                    </button>
                </div>
            </div>
        </section>

        {{-- Suggested Fix Card (ErrorAdvisor) --}}
        <section class="gv-card gv-err-advisor" aria-label="{{ __('error_logs.suggestion_heading') }}">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-wrench-screwdriver" class="gv-card-icon" />
                <div>
                    <h2>{{ __('error_logs.suggestion_heading') }}</h2>
                    <p>{{ $suggestion->title }}</p>
                </div>
                <div class="gv-err-advisor-meta">
                    <x-ui.badge :label="__('error_logs.confidence.'.$suggestion->confidence)" :tone="$suggestion->confidenceTone()" />
                    <span class="gv-err-rule-pill">{{ $suggestion->ruleCode }}</span>
                </div>
            </header>
            <div class="gv-card-body gv-stack">
                <div class="gv-err-advisor-cause">
                    <h3>{{ __('error_logs.suggestion_cause') }}</h3>
                    <p>{{ $suggestion->probableCause }}</p>
                </div>

                @if ($suggestion->steps !== [])
                    <div class="gv-err-advisor-steps">
                        <h3>{{ __('error_logs.suggestion_steps') }}</h3>
                        <ol>
                            @foreach ($suggestion->steps as $step)
                                <li>{{ $step }}</li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                <div class="gv-err-advisor-footer">
                    <div class="gv-err-advisor-verify">
                        <strong>{{ __('error_logs.suggestion_verification') }}:</strong>
                        <span>{{ $suggestion->verification }}</span>
                    </div>

                    @if ($suggestion->relatedRouteUrl && $suggestion->relatedRouteLabel)
                        <a class="gv-card-link gv-err-related-link" {{ \Filament\Support\generate_href_html($suggestion->relatedRouteUrl) }}>
                            {{ $suggestion->relatedRouteLabel }} &rarr;
                        </a>
                    @endif
                </div>
            </div>
        </section>

        {{-- Main 2-column Diagnostic Grid --}}
        <div class="gv-err-grid">
            <div class="gv-stack">
                {{-- Full Error Message --}}
                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-document-text" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('error_logs.message_heading') }}</h2>
                            <p>{{ __('error_logs.message_desc') }}</p>
                        </div>
                    </header>
                    <div class="gv-card-body">
                        <pre class="gv-err-pre">{{ $record->message }}</pre>
                    </div>
                </section>

                {{-- Stack Trace --}}
                @if ($frames !== [])
                    <section class="gv-card">
                        <header class="gv-card-header">
                            <x-filament::icon icon="heroicon-o-code-bracket-square" class="gv-card-icon" />
                            <div>
                                <h2>{{ __('error_logs.stack_trace_heading') }}</h2>
                                <p>{{ __('error_logs.stack_trace_desc', ['count' => count($frames)]) }}</p>
                            </div>
                            <div class="gv-err-header-actions" x-data="{ copied: false, trace: @js($tracePlain) }">
                                <button
                                    type="button"
                                    class="gv-err-copy-btn"
                                    x-on:click="navigator.clipboard?.writeText(trace).then(() => { copied = true; setTimeout(() => copied = false, 2000); })"
                                >
                                    <x-filament::icon icon="heroicon-o-clipboard" />
                                    <span x-show="!copied">{{ __('error_logs.actions.copy_trace') }}</span>
                                    <span x-show="copied" x-cloak>{{ __('error_logs.copied') }}</span>
                                </button>
                            </div>
                        </header>
                        <div class="gv-card-body gv-flush">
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
                        </div>
                    </section>
                @endif

                {{-- Sanitized Context & Payload --}}
                @if ($contextJson)
                    <section class="gv-card">
                        <header class="gv-card-header">
                            <x-filament::icon icon="heroicon-o-shield-check" class="gv-card-icon" />
                            <div>
                                <h2>{{ __('error_logs.context_heading') }}</h2>
                                <p>{{ __('error_logs.context_desc') }}</p>
                            </div>
                        </header>
                        <div class="gv-card-body">
                            <pre class="gv-err-pre gv-err-json">{{ $contextJson }}</pre>
                        </div>
                    </section>
                @endif
            </div>

            {{-- Right Metadata & Resolution Column --}}
            <div class="gv-stack">
                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-clock" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('error_logs.timeline_heading') }}</h2>
                            <p>{{ __('error_logs.timezone_note', ['zone' => $zone]) }}</p>
                        </div>
                    </header>
                    <div class="gv-card-body">
                        <dl class="gv-facts gv-err-facts">
                            <div><dt>{{ __('error_logs.fields.reference_code') }}</dt><dd><code>{{ $record->reference_code }}</code></dd></div>
                            <div><dt>{{ __('error_logs.fields.first_occurred_at') }}</dt><dd>{{ $fmt($record->first_occurred_at) }}@if ($rel($record->first_occurred_at)) <small>({{ $rel($record->first_occurred_at) }})</small>@endif</dd></div>
                            <div><dt>{{ __('error_logs.fields.last_occurred_at') }}</dt><dd>{{ $fmt($record->last_occurred_at) }}@if ($rel($record->last_occurred_at)) <small>({{ $rel($record->last_occurred_at) }})</small>@endif</dd></div>
                            <div><dt>{{ __('error_logs.fields.occurrence_count') }}</dt><dd><strong>&times;{{ number_format($record->occurrence_count) }}</strong></dd></div>
                            @if ($record->reopened_count > 0)
                                <div><dt>{{ __('error_logs.fields.reopened_count') }}</dt><dd>{{ $record->reopened_count }} ({{ $fmt($record->reopened_at) }})</dd></div>
                            @endif
                            <div><dt>{{ __('error_logs.fields.error_code') }}</dt><dd>{{ $record->error_code ?: '—' }}</dd></div>
                            <div><dt>{{ __('error_logs.fields.http_status') }}</dt><dd>{{ $record->http_status ?: '—' }}</dd></div>
                        </dl>
                    </div>
                </section>

                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-globe-alt" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('error_logs.request_heading') }}</h2>
                        </div>
                    </header>
                    <div class="gv-card-body">
                        <dl class="gv-facts gv-err-facts">
                            <div><dt>{{ __('error_logs.fields.request_method') }}</dt><dd>{{ $record->request_method ?: '—' }}</dd></div>
                            <div><dt>{{ __('error_logs.fields.request_url') }}</dt><dd class="gv-err-break">{{ $record->request_url ?: '—' }}</dd></div>
                            <div><dt>{{ __('error_logs.fields.route_name') }}</dt><dd class="gv-err-break">{{ $record->route_name ?: '—' }}</dd></div>
                            <div><dt>{{ __('error_logs.fields.affected_user') }}</dt><dd>{{ $record->user?->name ?? $record->user_name_snapshot ?? __('error_logs.guest_or_system') }}</dd></div>
                            <div><dt>IP</dt><dd>{{ $record->ip_address ?: '—' }}</dd></div>
                            <div><dt>{{ __('error_logs.fields.user_agent') }}</dt><dd class="gv-err-break">{{ $record->user_agent ?: '—' }}</dd></div>
                            <div><dt>{{ __('error_logs.fields.environment') }}</dt><dd>{{ $record->environment }} · PHP {{ $record->php_version ?: '—' }} · Laravel {{ $record->laravel_version ?: '—' }}</dd></div>
                        </dl>
                    </div>
                </section>

                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-clipboard-document-check" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('error_logs.resolution_heading') }}</h2>
                        </div>
                    </header>
                    <div class="gv-card-body gv-stack">
                        <dl class="gv-facts gv-err-facts">
                            <div><dt>{{ __('error_logs.fields.status') }}</dt><dd><x-ui.badge :label="$record->status?->label ?? '—'" :tone="$record->status?->color ?? 'gray'" :icon="$record->status?->icon" /></dd></div>
                            <div><dt>{{ __('error_logs.fields.assigned_to') }}</dt><dd>{{ $record->assignee?->name ?? __('error_logs.unassigned') }}</dd></div>
                            <div><dt>{{ __('error_logs.fields.resolved_by') }}</dt><dd>{{ $record->resolver?->name ?? '—' }}</dd></div>
                            <div><dt>{{ __('error_logs.fields.resolved_at') }}</dt><dd>{{ $fmt($record->resolved_at) }}</dd></div>
                        </dl>

                        <div class="gv-err-notes-box">
                            <h3>{{ __('error_logs.fields.resolution_notes') }}</h3>
                            @if (filled($record->resolution_notes))
                                <p>{{ $record->resolution_notes }}</p>
                            @else
                                <p class="gv-err-muted">{{ __('error_logs.no_resolution_notes') }}</p>
                            @endif
                        </div>
                    </div>
                </section>
            </div>
        </div>

        {{-- Recent Occurrences History --}}
        <section class="gv-card">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-list-bullet" class="gv-card-icon" />
                <div>
                    <h2>{{ __('error_logs.occurrences_heading') }}</h2>
                    <p>{{ __('error_logs.occurrences_desc', ['shown' => $occurrences->count(), 'stored' => $occurrencesTotal, 'total' => $record->occurrence_count]) }}</p>
                </div>
            </header>
            <div class="gv-card-body gv-flush gv-table-scroll">
                @if ($occurrences->isEmpty())
                    <p class="gv-empty">{{ __('error_logs.occurrences_empty') }}</p>
                @else
                    <table class="gv-mini-table">
                        <thead>
                            <tr>
                                <th>{{ __('admin.time') }}</th>
                                <th>{{ __('error_logs.fields.http_status') }}</th>
                                <th>{{ __('error_logs.fields.request_url') }}</th>
                                <th>{{ __('error_logs.fields.affected_user') }}</th>
                                <th>{{ __('error_logs.fields.message_excerpt') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($occurrences as $occ)
                                <tr>
                                    <td style="white-space: nowrap;">{{ $fmt($occ->occurred_at) }}</td>
                                    <td>{{ $occ->http_status ?: ($occ->request_method ?: '—') }}</td>
                                    <td class="gv-err-break">
                                        @if ($occ->request_method)<strong>{{ $occ->request_method }}</strong> @endif{{ $occ->request_url ?: ($occ->route_name ?: '—') }}
                                    </td>
                                    <td>{{ $occ->user_name_snapshot ?: __('error_logs.guest_or_system') }}</td>
                                    <td class="gv-err-break">{{ $occ->message_excerpt ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            @if ($occurrencesTotal > $occurrences->count())
                <div class="gv-card-body gv-err-more-bar">
                    <button type="button" wire:click="loadMoreOccurrences" class="gv-err-copy-btn">
                        {{ __('error_logs.actions.load_more_occurrences') }}
                    </button>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
