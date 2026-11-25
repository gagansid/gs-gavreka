@php
    $d = $this->viewData();
    $user = $d['user'];
    $profile = $d['profile'];
@endphp

<x-filament-panels::page>
    <div class="gv-home">
        <section class="gv-card">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-sparkles" class="gv-card-icon" />
                <div>
                    <h2>{{ __('client.dashboard_greeting', ['name' => $user->name]) }}</h2>
                    <p>
                        @if (filled($profile?->company_name))
                            {{ $profile->company_name }}@if (filled($profile?->job_title)) · {{ $profile->job_title }}@endif —
                        @endif
                        {{ __('client.dashboard_subtitle') }}
                    </p>
                </div>
                <x-ui.badge :label="__('client.portal_name')" tone="primary" icon="heroicon-o-briefcase" />
            </header>
        </section>

        <div class="gv-kpis">
            <div class="gv-kpi">
                <span class="gv-kpi-label">{{ __('client.kpi_active_projects') }}</span>
                <strong class="gv-kpi-value">{{ number_format($d['activeProjectsCount']) }}</strong>
                <span class="gv-kpi-meta">{{ __('client.kpi_active_projects_meta') }}</span>
            </div>

            <div class="gv-kpi">
                <span class="gv-kpi-label">{{ __('client.kpi_action_needed') }}</span>
                <strong class="gv-kpi-value">{{ number_format($d['actionNeededCount']) }}</strong>
                <span class="gv-kpi-meta">{{ __('client.kpi_action_needed_meta') }}</span>
            </div>

            <div class="gv-kpi">
                <span class="gv-kpi-label">{{ __('client.kpi_open_invoices') }}</span>
                <strong class="gv-kpi-value">{{ number_format($d['openInvoicesCount']) }}</strong>
                <span class="gv-kpi-meta">{{ __('client.kpi_open_invoices_meta') }}</span>
            </div>

            @if ($d['profileUrl'])
                <a class="gv-kpi" {{ \Filament\Support\generate_href_html($d['profileUrl']) }}>
                    <span class="gv-kpi-label">{{ __('client.kpi_account_security') }}</span>
                    <div style="margin-top: 2px;">
                        <x-ui.badge
                            :label="$d['mfaEnabled'] ? __('ui.security_mfa_active') : __('ui.security_policy_optional')"
                            :tone="$d['mfaEnabled'] ? 'success' : 'gray'"
                            :icon="$d['mfaEnabled'] ? 'heroicon-o-shield-check' : 'heroicon-o-shield-exclamation'"
                        />
                    </div>
                    <span class="gv-kpi-meta">{{ __('client.kpi_account_security_meta') }}</span>
                </a>
            @endif
        </div>

        <section class="gv-card">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-briefcase" class="gv-card-icon" />
                <div>
                    <h2>{{ __('client.dashboard_projects_heading') }}</h2>
                    <p>{{ __('client.dashboard_projects_desc') }}</p>
                </div>
            </header>
            <div class="gv-card-body">
                @if ($d['activeProjectsCount'] === 0)
                    <div class="gv-empty" style="display: grid; gap: 10px; justify-items: center; padding: 28px 16px;">
                        <x-filament::icon icon="heroicon-o-folder-open" style="width: 32px; height: 32px; color: var(--primary); opacity: 0.85;" />
                        <strong style="font-size: 14.5px; color: var(--text);">{{ __('client.dashboard_empty_title') }}</strong>
                        <p style="max-width: 54ch; line-height: 1.6;">{{ __('client.dashboard_empty_body') }}</p>
                        @if ($d['profileUrl'])
                            <div style="margin-top: 4px;">
                                <x-filament::button
                                    tag="a"
                                    :href="$d['profileUrl']"
                                    color="gray"
                                    outlined
                                    size="sm"
                                    icon="heroicon-o-user-circle"
                                >
                                    {{ __('client.dashboard_manage_profile') }}
                                </x-filament::button>
                            </div>
                        @endif
                    </div>
                @else
                    <p class="gv-page-note">{{ __('client.dashboard_projects_ready', ['count' => $d['activeProjectsCount']]) }}</p>
                @endif
            </div>
        </section>
    </div>
</x-filament-panels::page>
