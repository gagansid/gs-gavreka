<div class="gv-stack">
    <header @class(['fi-header', 'fi-header-has-breadcrumbs' => filled($breadcrumbs)])>
        <div class="fi-header-heading-ctn">
            @if ($breadcrumbs)
                <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
            @endif
            <h1 class="fi-header-heading">{{ $title }}</h1>
        </div>
    </header>

    <div class="gv-kpis">
        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('error_logs.kpi.unresolved') }}</span>
            <strong class="gv-kpi-value {{ $stats['unresolved'] > 0 ? 'gv-err-kpi-danger' : '' }}">{{ number_format($stats['unresolved']) }}</strong>
            <span class="gv-kpi-meta">
                @if ($stats['regressed_open'] > 0)
                    {{ __('error_logs.kpi.regressed_meta', ['count' => $stats['regressed_open']]) }}
                @else
                    {{ __('error_logs.kpi.unresolved_meta') }}
                @endif
            </span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('error_logs.kpi.high_impact') }}</span>
            <strong class="gv-kpi-value {{ $stats['high_impact_open'] > 0 ? 'gv-err-kpi-danger' : '' }}">{{ number_format($stats['high_impact_open']) }}</strong>
            <span class="gv-kpi-meta">{{ __('error_logs.kpi.high_impact_meta') }}</span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('error_logs.kpi.last_24h') }}</span>
            <strong class="gv-kpi-value">{{ number_format($stats['last_24h']) }}</strong>
            <span class="gv-kpi-meta">{{ __('error_logs.kpi.last_24h_meta') }}</span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('error_logs.kpi.resolved_30d') }}</span>
            <strong class="gv-kpi-value">{{ number_format($stats['resolved_30d']) }}</strong>
            <span class="gv-kpi-meta">{{ __('error_logs.kpi.resolved_30d_meta') }}</span>
        </div>
    </div>
</div>
