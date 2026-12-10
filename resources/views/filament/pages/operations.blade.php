@php
    $zone = \App\Filament\Shared\ResourceTable::zone();
    $format = \App\Filament\Shared\ResourceTable::dateTimeFormat();
    $when = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->timezone($zone)->translatedFormat($format) : '—';
    $tone = fn ($status) => match ($status) { 'ok' => 'success', 'warn' => 'warning', default => 'danger' };
@endphp
<x-filament-panels::page>
    <p class="gv-page-note">{{ __('operations.page_intro', ['time' => $when($checkedAt)]) }}</p>
    <div class="gv-home-grid gv-home-lists">
        <section class="gv-card">
            <header class="gv-card-header"><x-filament::icon icon="heroicon-o-heart" class="gv-card-icon" /><div><h2>{{ __('operations.checks_title') }}</h2><p>{{ __('operations.checks_desc') }}</p></div></header>
            <div class="gv-card-body gv-flush gv-table-scroll">
                <table class="gv-mini-table">
                    <thead><tr><th>{{ __('operations.check') }}</th><th>{{ __('admin.status') }}</th></tr></thead>
                    <tbody>
                        @foreach ($checks as $name => $check)
                            <tr><td>{{ __('operations.'.$name) }}</td><td><x-ui.badge :label="__('operations.status_'.$check['status'])" :tone="$tone($check['status'])" /></td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="gv-stack">
            <section class="gv-card">
                <header class="gv-card-header"><x-filament::icon icon="heroicon-o-archive-box" class="gv-card-icon" /><div><h2>{{ __('operations.backup_title') }}</h2><p>{{ __('operations.backup_desc') }}</p></div></header>
                <div class="gv-card-body">
                    @if ($backup)
                        <dl class="gv-facts">
                            <div><dt>{{ __('operations.backup_created') }}</dt><dd>{{ $when($backup['created_at']) }}</dd></div>
                            <div><dt>{{ __('operations.backup_verified') }}</dt><dd>{{ $when($backup['verified_at']) }}</dd></div>
                            <div><dt>{{ __('operations.backup_files') }}</dt><dd>{{ $backup['files'] ?? '—' }}</dd></div>
                            <div><dt>{{ __('operations.backup_restore') }}</dt><dd>{{ $backup['restored_to'] === ':memory:' ? __('operations.backup_restore_ok') : ($backup['restored_to'] === 'dump-stream-verified' ? __('operations.backup_restore_stream_ok') : '—') }}</dd></div>
                        </dl>
                    @else
                        <p class="gv-empty">{{ __('operations.backup_none') }}</p>
                    @endif
                    <p class="gv-cli">{{ __('operations.cli_backup') }} <code>php artisan gavreka:backup</code></p>
                </div>
            </section>
            <section class="gv-card">
                <header class="gv-card-header"><x-filament::icon icon="heroicon-o-trash" class="gv-card-icon" /><div><h2>{{ __('operations.retention_title') }}</h2><p>{{ __('operations.retention_desc') }}</p></div></header>
                <div class="gv-card-body">
                    <dl class="gv-facts">
                        <div><dt>{{ __('operations.trash_days') }}</dt><dd>{{ ($retention['trash_retention_days'] ?? 0) ?: __('operations.retention_off') }}</dd></div>
                        <div><dt>{{ __('operations.trash_candidates') }}</dt><dd>{{ $retention['trash_candidates'] ?? 0 }}</dd></div>
                        <div><dt>{{ __('operations.audit_days') }}</dt><dd>{{ ($retention['audit_retention_days'] ?? 0) ?: __('operations.retention_off') }}</dd></div>
                        <div><dt>{{ __('operations.audit_candidates') }}</dt><dd>{{ $retention['audit_candidates'] ?? 0 }}</dd></div>
                        <div><dt>{{ __('operations.error_log_days') }}</dt><dd>{{ ($retention['error_log_retention_days'] ?? 0) ?: __('operations.retention_off') }}</dd></div>
                        <div><dt>{{ __('operations.error_log_candidates') }}</dt><dd>{{ $retention['error_log_candidates'] ?? 0 }}</dd></div>
                        <div><dt>{{ __('operations.queue_days') }}</dt><dd>{{ ($retention['queue_retention_days'] ?? 0) ?: __('operations.retention_off') }}</dd></div>
                        <div><dt>{{ __('operations.queue_candidates') }}</dt><dd>{{ $retention['queue_candidates'] ?? 0 }}</dd></div>
                        <div><dt>{{ __('operations.technical_log_days') }}</dt><dd>{{ ($retention['technical_log_retention_days'] ?? 0) ?: __('operations.retention_off') }}</dd></div>
                        <div><dt>{{ __('operations.technical_log_candidates') }}</dt><dd>{{ $retention['technical_log_candidates'] ?? 0 }}</dd></div>
                        <div><dt>{{ __('operations.visit_days') }}</dt><dd>{{ ($retention['analytics_retention_days'] ?? 0) ?: __('operations.retention_off') }}</dd></div>
                        <div><dt>{{ __('operations.visit_candidates') }}</dt><dd>{{ $retention['visit_candidates'] ?? 0 }}</dd></div>
                    </dl>
                    <p class="gv-cli">{{ __('operations.cli_retention') }} <code>php artisan gavreka:prune-trash</code> · <code>php artisan gavreka:prune-audit</code> · <code>php artisan gavreka:prune-error-logs</code> · <code>php artisan gavreka:prune-queues</code> · <code>php artisan gavreka:prune-technical-logs</code> · <code>php artisan gavreka:prune-visits</code></p>
                </div>
            </section>
        </div>
    </div>
</x-filament-panels::page>
