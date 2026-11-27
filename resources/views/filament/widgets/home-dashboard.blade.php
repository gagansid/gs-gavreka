@php
    $d = $this->data();
    $workflow = $d['workflow'];
    $states = collect($workflow['states'])->keyBy('code');

    // Trend chart geometry (one shared y-axis; both series are counts).
    $trend = $d['trend'];
    $count = count($trend);
    $peak = max(1, ...array_map(fn ($day) => max($day['created'], $day['published']), $trend));
    $max = $peak <= 4 ? 4 : (int) (ceil($peak / 4) * 4);
    [$w, $h, $left, $right, $top, $bottom] = [640, 200, 32, 90, 12, 26];
    $x = fn (int $i) => $left + ($count > 1 ? $i * ($w - $left - $right) / ($count - 1) : ($w - $left - $right) / 2);
    $y = fn (int $value) => $top + ($h - $top - $bottom) * (1 - $value / $max);
    $points = fn (string $series) => collect($trend)->map(fn ($day, $i) => round($x($i), 1).','.round($y($day[$series]), 1))->join(' ');
    $tickEvery = max(1, (int) ceil($count / 6));
    $last = end($trend) ?: ['created' => 0, 'published' => 0];

    $delta = function (array $compare, string $polarity = 'positive') {
        $tone = match (true) {
            $compare['state'] === 'new' => 'info',
            ! is_int($compare['state']) || $compare['state'] === 0 || $polarity === 'neutral' => 'neutral',
            ($compare['state'] > 0) === ($polarity === 'positive') => 'good',
            default => 'bad',
        };
        $text = match (true) {
            $compare['state'] === 'new' => __('workspace.new'),
            $compare['state'] === 'none' => __('workspace.no_baseline'),
            default => sprintf('%+d (%+d%%)', $compare['difference'], $compare['percent']),
        };
        $direction = is_int($compare['state']) ? ($compare['state'] > 0 ? 'increase' : ($compare['state'] < 0 ? 'decrease' : 'unchanged')) : null;

        return compact('tone', 'text', 'direction');
    };
@endphp

<x-filament-widgets::widget class="gv-home">
    <div class="gv-home-toolbar">
        <p class="gv-home-rules">{{ __('workspace.rules') }}</p>
        <div class="gv-segmented" role="group" aria-label="{{ __('workspace.period') }}">
            @foreach (\App\Services\DashboardMetrics::PERIODS as $option)
                <button type="button" wire:click="$set('period', '{{ $option }}')" aria-pressed="{{ (int) $d['days'] === $option ? 'true' : 'false' }}" @class(['gv-active' => (int) $d['days'] === $option])>
                    {{ __('workspace.last_days', ['days' => $option]) }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($d['content'] === [] && ! $workflow['available'] && $d['messages'] === null && $d['errorLogs'] === null && $d['queues'] === null && $d['clientProjects'] === null)
        <div class="gv-card"><div class="gv-card-body gv-empty">{{ __('workspace.no_access') }}</div></div>
    @endif

    @if ($d['clientProjects'] !== null)
        @php($cp = $d['clientProjects'])
        <section class="gv-card" aria-label="{{ __('workspace.client_projects_section') }}">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-briefcase" class="gv-card-icon" />
                <div>
                    <h2>{{ __('workspace.client_projects_section') }}</h2>
                    <p>{{ __('workspace.client_projects_section_desc') }}</p>
                </div>
                @if ($cp['projects'] !== null)
                    <a class="gv-card-link" {{ \Filament\Support\generate_href_html($cp['projects']['url']) }}>{{ __('workspace.open_client_projects') }}</a>
                @endif
            </header>
            <div class="gv-card-body">
                <div class="gv-kpis gv-cp-kpis">
                    @if ($cp['projects'] !== null)
                        <a class="gv-kpi" {{ \Filament\Support\generate_href_html($cp['projects']['url']) }}>
                            <span class="gv-kpi-label">{{ __('workspace.cp_active_projects') }}</span>
                            <strong class="gv-kpi-value">{{ number_format($cp['projects']['active']) }}</strong>
                            <span class="gv-kpi-meta">{{ __('workspace.cp_total_projects_meta', ['count' => $cp['projects']['total']]) }}</span>
                        </a>

                        <a class="gv-kpi" {{ \Filament\Support\generate_href_html($cp['projects']['url']) }}>
                            <span class="gv-kpi-label">{{ __('workspace.cp_awaiting_buyer') }}</span>
                            <strong class="gv-kpi-value">{{ number_format($cp['projects']['awaiting_buyer']) }}</strong>
                            <span class="gv-kpi-meta">{{ __('workspace.cp_awaiting_buyer_meta') }}</span>
                        </a>

                        <a class="gv-kpi" {{ \Filament\Support\generate_href_html($cp['projects']['url']) }}>
                            <span class="gv-kpi-label">{{ __('workspace.cp_active_revisions') }}</span>
                            <strong class="gv-kpi-value">{{ number_format($cp['projects']['active_revisions']) }}</strong>
                            <span class="gv-kpi-meta">{{ __('workspace.cp_projects_in_revision_meta', ['count' => $cp['projects']['projects_in_revision']]) }}</span>
                        </a>
                    @endif

                    @if ($cp['payments'] !== null)
                        <a class="gv-kpi" {{ \Filament\Support\generate_href_html($cp['payments']['url']) }}>
                            <span class="gv-kpi-label">{{ __('workspace.cp_payments_attention') }}</span>
                            <strong class="gv-kpi-value">{{ number_format($cp['payments']['pending_verification'] + $cp['payments']['overdue']) }}</strong>
                            <span class="gv-kpi-meta">
                                {{ __('workspace.cp_payments_attention_meta', [
                                    'verify' => $cp['payments']['pending_verification'],
                                    'overdue' => $cp['payments']['overdue'],
                                ]) }}
                            </span>
                        </a>

                        <a class="gv-kpi" {{ \Filament\Support\generate_href_html($cp['payments']['url']) }}>
                            <span class="gv-kpi-label">{{ __('workspace.cp_production_revenue') }}</span>
                            <strong class="gv-kpi-value">{{ $cp['payments']['production_revenue_formatted'] }}</strong>
                            <span class="gv-kpi-meta">
                                {{ __('workspace.cp_production_revenue_meta') }}
                                @if ($cp['payments']['other_currencies_formatted'] !== [])
                                    · {{ implode(' · ', $cp['payments']['other_currencies_formatted']) }}
                                @endif
                                @if ($cp['payments']['sandbox_total_formatted'] !== null)
                                    · {{ __('workspace.cp_sandbox_excluded_meta', ['amount' => $cp['payments']['sandbox_total_formatted']]) }}
                                @endif
                            </span>
                        </a>
                    @endif

                    @if ($cp['reviews'] !== null)
                        <a class="gv-kpi" {{ \Filament\Support\generate_href_html($cp['reviews']['url']) }}>
                            <span class="gv-kpi-label">{{ __('workspace.cp_avg_rating') }}</span>
                            <strong class="gv-kpi-value">
                                @if ($cp['reviews']['average_rating'] !== null)
                                    {{ number_format($cp['reviews']['average_rating'], 1) }} / 5
                                @else
                                    —
                                @endif
                            </strong>
                            <span class="gv-kpi-meta">
                                {{ __('workspace.cp_reviews_meta', [
                                    'count' => $cp['reviews']['count'],
                                    'pending' => $cp['reviews']['pending_moderation'],
                                ]) }}
                            </span>
                        </a>
                    @endif
                </div>
            </div>
        </section>
    @endif

    <div class="gv-kpis" wire:loading.class="gv-loading">
        @foreach ($d['content'] as $item)
            @php($change = $delta($item['created']))
            <a class="gv-kpi" {{ \Filament\Support\generate_href_html($item['url']) }}>
                <span class="gv-kpi-label">{{ $item['label'] }} <small>{{ __('workspace.parents') }}</small></span>
                <strong class="gv-kpi-value">{{ number_format($item['total']) }}</strong>
                <span class="gv-kpi-meta">
                    {{ __('workspace.created_in_period', ['count' => $item['created']['current']]) }}
                    <span class="gv-delta gv-delta-{{ $change['tone'] }}">
                        @if ($change['direction'] === 'increase')<x-filament::icon icon="heroicon-m-arrow-trending-up" />@elseif ($change['direction'] === 'decrease')<x-filament::icon icon="heroicon-m-arrow-trending-down" />@endif
                        @if ($change['direction'])<span class="fi-sr-only">{{ __('workspace.'.$change['direction']) }}</span>@endif
                        {{ $change['text'] }}
                    </span>
                </span>
            </a>
        @endforeach

        @if ($workflow['available'])
            @foreach (['draft', 'in_review', 'scheduled', 'published'] as $code)
                @php($state = $states[$code] ?? null)
                @continue(! $state)
                <div class="gv-kpi">
                    <span class="gv-kpi-label"><x-ui.badge :label="$state['label']" :tone="$state['tone']" /> <small>{{ __('workspace.versions') }}, {{ __('workspace.snapshot') }}</small></span>
                    <strong class="gv-kpi-value">{{ number_format($state['count']) }}</strong>
                    @if ($code === 'published')
                        @php($change = $delta($workflow['published']))
                        <span class="gv-kpi-meta">
                            {{ __('workspace.published_in_period', ['count' => $workflow['published']['current']]) }}
                            <span class="gv-delta gv-delta-{{ $change['tone'] }}">
                                @if ($change['direction'])<span class="fi-sr-only">{{ __('workspace.'.$change['direction']) }}</span>@endif
                                {{ $change['text'] }}
                            </span>
                        </span>
                    @endif
                </div>
            @endforeach
        @endif

        @if ($d['messages'] !== null)
            @php($change = $delta($d['messages']['received'], 'neutral'))
            <a class="gv-kpi" {{ \Filament\Support\generate_href_html($d['messages']['url']) }}>
                <span class="gv-kpi-label">{{ __('workspace.unread') }}</span>
                <strong class="gv-kpi-value">{{ number_format($d['messages']['unread']) }}</strong>
                <span class="gv-kpi-meta">
                    {{ __('workspace.received_in_period', ['count' => $d['messages']['received']['current']]) }}
                    <span class="gv-delta gv-delta-{{ $change['tone'] }}">{{ $change['text'] }}</span>
                </span>
            </a>
        @endif

        @if ($d['queues'] !== null)
            <a class="gv-kpi" {{ \Filament\Support\generate_href_html($d['queues']['url']) }}>
                <span class="gv-kpi-label">{{ __('workspace.active_queues') }}</span>
                <strong class="gv-kpi-value {{ $d['queues']['failed'] > 0 ? 'gv-err-kpi-danger' : '' }}">{{ number_format($d['queues']['active']) }}</strong>
                <span class="gv-kpi-meta">
                    {{ __('workspace.queues_meta', [
                        'failed' => $d['queues']['failed'],
                        'completed' => $d['queues']['completed_24h'],
                    ]) }}
                </span>
            </a>
        @endif

        @if ($d['errorLogs'] !== null)
            <a class="gv-kpi" {{ \Filament\Support\generate_href_html($d['errorLogs']['url']) }}>
                <span class="gv-kpi-label">{{ __('workspace.unresolved_errors') }}</span>
                <strong class="gv-kpi-value {{ $d['errorLogs']['unresolved'] > 0 ? 'gv-err-kpi-danger' : '' }}">{{ number_format($d['errorLogs']['unresolved']) }}</strong>
                <span class="gv-kpi-meta">
                    {{ __('workspace.error_logs_meta', [
                        'critical' => $d['errorLogs']['high_impact'],
                        'recent' => $d['errorLogs']['last_24h'],
                    ]) }}
                </span>
            </a>
        @endif
    </div>
    <p class="gv-home-note">{{ __('workspace.compare_note', ['days' => $d['days']]) }}</p>

    <div class="gv-home-grid">
        @if ($d['content'] !== [] || $workflow['available'])
            <section class="gv-card gv-home-trend">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-chart-bar" class="gv-card-icon" />
                    <div><h2>{{ __('workspace.trend') }}</h2><p>{{ __('workspace.trend_desc') }}</p></div>
                </header>
                <div class="gv-card-body">
                    <ul class="gv-legend">
                        <li><i class="gv-series-1"></i>{{ __('workspace.series_created') }}</li>
                        <li><i class="gv-series-2"></i>{{ __('workspace.series_published') }}</li>
                    </ul>
                    @php($step = $count > 1 ? ($w - $left - $right) / ($count - 1) : 0)
                    <div class="gv-chart" x-data="{ hover: null, days: @js($trend) }" x-on:mouseleave="hover = null">
                        {{-- Marks live in the SVG (stretched to the box); text lives in HTML so it never distorts. --}}
                        <svg viewBox="0 0 {{ $w }} {{ $h }}" preserveAspectRatio="none" role="img" aria-label="{{ __('workspace.trend') }}: {{ __('workspace.trend_desc') }}">
                            @foreach ([0, $max / 2, $max] as $tick)
                                <line class="gv-chart-grid" x1="{{ $left }}" x2="{{ $w - $right }}" y1="{{ $y((int) $tick) }}" y2="{{ $y((int) $tick) }}" />
                            @endforeach
                            <line class="gv-chart-cross" x-show="hover !== null" x-cloak y1="{{ $top }}" y2="{{ $h - $bottom }}" x-bind:x1="{{ $left }} + (hover ?? 0) * {{ $step }}" x-bind:x2="{{ $left }} + (hover ?? 0) * {{ $step }}" />
                            <polyline class="gv-chart-line gv-series-1" points="{{ $points('created') }}" />
                            <polyline class="gv-chart-line gv-series-2" points="{{ $points('published') }}" />
                            @foreach ($trend as $i => $day)
                                <rect class="gv-chart-hit" x="{{ $x($i) - max($step, 8) / 2 }}" y="{{ $top }}" width="{{ max($step, 8) }}" height="{{ $h - $top - $bottom }}" x-on:mouseenter="hover = {{ $i }}" />
                            @endforeach
                        </svg>
                        @foreach ([0, $max / 2, $max] as $tick)
                            <span class="gv-chart-axis gv-chart-y" style="top: {{ round($y((int) $tick) / $h * 100, 2) }}%; left: {{ round(($left - 6) / $w * 100, 2) }}%">{{ (int) $tick }}</span>
                        @endforeach
                        @foreach ($trend as $i => $day)
                            @if ($i % $tickEvery === 0 || $i === $count - 1)
                                <span @class(['gv-chart-axis', 'gv-chart-x', 'gv-chart-x-minor' => $i !== 0 && $i !== $count - 1]) style="left: {{ round($x($i) / $w * 100, 2) }}%">{{ $day['label'] }}</span>
                            @endif
                        @endforeach
                        @php($sameEnd = $last['published'] === $last['created'])
                        @php($createdOffset = $sameEnd && $last['created'] === 0 ? -14 : 0)
                        @php($publishedOffset = $sameEnd && $last['published'] > 0 ? 14 : 0)
                        <span class="gv-chart-label" style="top: calc({{ round($y($last['created']) / $h * 100, 2) }}% + {{ $createdOffset }}px); left: {{ round(($w - $right + 12) / $w * 100, 2) }}%">{{ __('workspace.series_created') }} {{ $last['created'] }}</span>
                        <span class="gv-chart-label" style="top: calc({{ round($y($last['published']) / $h * 100, 2) }}% + {{ $publishedOffset }}px); left: {{ round(($w - $right + 12) / $w * 100, 2) }}%">{{ __('workspace.series_published') }} {{ $last['published'] }}</span>
                        <div class="gv-chart-tooltip" x-show="hover !== null" x-cloak x-bind:style="`left: ${({{ $left }} + (hover ?? 0) * {{ $step }}) / {{ $w }} * 100}%`">
                            <strong x-text="hover === null ? '' : days[hover].label"></strong>
                            <span><i class="gv-series-1"></i>{{ __('workspace.series_created') }} <b x-text="hover === null ? '' : days[hover].created"></b></span>
                            <span><i class="gv-series-2"></i>{{ __('workspace.series_published') }} <b x-text="hover === null ? '' : days[hover].published"></b></span>
                        </div>
                    </div>
                    <details class="gv-chart-table">
                        <summary>{{ __('workspace.show_table') }}</summary>
                        <table class="gv-mini-table">
                            <thead><tr><th>{{ __('workspace.date') }}</th><th class="gv-num">{{ __('workspace.series_created') }}</th><th class="gv-num">{{ __('workspace.series_published') }}</th></tr></thead>
                            <tbody>
                                @foreach ($trend as $day)
                                    <tr><td>{{ $day['label'] }}</td><td class="gv-num">{{ $day['created'] }}</td><td class="gv-num">{{ $day['published'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                </div>
            </section>
        @endif

        @if ($workflow['available'])
            @php($totalVersions = max(1, collect($workflow['states'])->sum('count')))
            <section class="gv-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-squares-2x2" class="gv-card-icon" />
                    <div><h2>{{ __('workspace.status') }}</h2><p>{{ __('workspace.status_desc') }}</p></div>
                </header>
                <div class="gv-card-body">
                    <ul class="gv-status-list">
                        @foreach ($workflow['states'] as $state)
                            <li>
                                <span class="gv-status-name"><x-ui.badge :label="$state['label']" :tone="$state['tone']" /></span>
                                <span class="gv-status-bar" aria-hidden="true">@if ($state['count'] > 0)<i class="gv-tone-{{ \App\Filament\Shared\Badge::tone($state['tone']) }}" style="width: {{ round($state['count'] / $totalVersions * 100, 1) }}%"></i>@endif</span>
                                <span class="gv-num">{{ $state['count'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

    </div>

    <div class="gv-home-grid gv-home-lists">
        @if ($workflow['available'])
            @foreach (['review' => 'in_review', 'scheduled' => 'scheduled'] as $key => $code)
                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon :icon="$key === 'review' ? 'heroicon-o-eye' : 'heroicon-o-calendar-days'" class="gv-card-icon" />
                        <div><h2>{{ __('workspace.'.$key) }}</h2><p>{{ __('workspace.'.$key.'_desc') }}</p></div>
                    </header>
                    <div class="gv-card-body gv-flush">
                        @if ($d[$key]->isEmpty())
                            <p class="gv-empty">{{ __('workspace.empty_'.$key) }}</p>
                        @else
                            <table class="gv-mini-table">
                                <thead><tr><th>{{ __('admin.title') }}</th><th>{{ __('admin.language') }}</th><th>{{ __('workspace.'.($key === 'review' ? 'waiting' : 'publish_at')) }}</th></tr></thead>
                                <tbody>
                                    @foreach ($d[$key] as $row)
                                        <tr>
                                            <td>
                                                @if ($row['url'])<a {{ \Filament\Support\generate_href_html($row['url']) }}>{{ $row['title'] }}</a>@else{{ $row['title'] }}@endif
                                                <small>{{ $row['type'] }}@if ($row['author']) · {{ $row['author'] }}@endif</small>
                                            </td>
                                            <td><x-ui.badge :label="strtoupper($row['locale'])" tone="primary" /></td>
                                            <td title="{{ $row['time'] }}">{{ $key === 'review' ? $row['relative'] : $row['time'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </section>
            @endforeach
        @endif

        @if ($d['activity']->isNotEmpty())
            <section class="gv-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-clock" class="gv-card-icon" />
                    <div><h2>{{ __('workspace.activity') }}</h2></div>
                    @if ($d['activityUrl'])<a class="gv-card-link" {{ \Filament\Support\generate_href_html($d['activityUrl']) }}>{{ __('workspace.all_activity') }}</a>@endif
                </header>
                <div class="gv-card-body gv-flush">
                    <ul class="gv-activity-list">
                        @foreach ($d['activity'] as $event)
                            <li>
                                <x-ui.badge :label="__('admin.events.'.$event['event'])" :tone="\App\Filament\Resources\ActivityResource::eventTone($event['event'])" />
                                <span><strong>{{ $event['actor'] }}</strong> · {{ $event['module'] }}</span>
                                <time>{{ $event['time'] }}</time>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        @if ($d['shortcuts'])
            <section class="gv-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-bolt" class="gv-card-icon" />
                    <div><h2>{{ __('workspace.shortcuts') }}</h2></div>
                </header>
                <div class="gv-card-body">
                    <div class="gv-shortcuts">
                        @foreach ($d['shortcuts'] as [$icon, $label, $url])
                            <a {{ \Filament\Support\generate_href_html($url) }}><x-filament::icon :icon="$icon" />{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    </div>
</x-filament-widgets::widget>
