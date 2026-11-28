@php
    use App\Filament\Client\Resources\ClientProjectResource;
    use App\Support\Money;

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
            <a class="gv-kpi" {{ \Filament\Support\generate_href_html($d['projectsIndexUrl']) }}>
                <span class="gv-kpi-label">{{ __('client.kpi_active_projects') }}</span>
                <strong class="gv-kpi-value">{{ number_format($d['activeProjectsCount']) }}</strong>
                <span class="gv-kpi-meta">{{ __('client.kpi_active_projects_meta') }}</span>
            </a>

            <div class="gv-kpi">
                <span class="gv-kpi-label">{{ __('client.kpi_action_needed') }}</span>
                <strong class="gv-kpi-value">{{ number_format($d['actionNeededCount']) }}</strong>
                <span class="gv-kpi-meta">{{ __('client.kpi_action_needed_meta') }}</span>
            </div>

            <a class="gv-kpi" {{ \Filament\Support\generate_href_html($d['paymentsIndexUrl']) }}>
                <span class="gv-kpi-label">{{ __('client.kpi_open_invoices') }}</span>
                <strong class="gv-kpi-value">{{ number_format($d['openInvoicesCount']) }}</strong>
                <span class="gv-kpi-meta">{{ __('client.kpi_open_invoices_meta') }}</span>
            </a>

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

        {{-- Action Needed Widget --}}
        @if ($d['actionNeededItems'] !== [])
            <section class="gv-card gv-action-needed-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-bell-alert" class="gv-card-icon" />
                    <div>
                        <h2>{{ __('client.action_needed_widget_title') }}</h2>
                        <p>{{ __('client.action_needed_widget_desc') }}</p>
                    </div>
                    <x-ui.badge
                        :label="(string) count($d['actionNeededItems'])"
                        tone="warning"
                        icon="heroicon-o-exclamation-circle"
                    />
                </header>
                <div class="gv-card-body gv-flush">
                    <ul class="gv-action-needed-list">
                        @foreach ($d['actionNeededItems'] as $item)
                            <li>
                                <div class="gv-action-needed-info">
                                    <div class="gv-action-needed-top">
                                        <x-ui.badge :label="$item['badge']" :tone="$item['tone']" />
                                        <span class="gv-code-pill">{{ $item['project_code'] }}</span>
                                        <strong>{{ $item['project_title'] }}</strong>
                                    </div>
                                    <p>{{ $item['description'] }}</p>
                                </div>
                                <x-filament::button
                                    tag="a"
                                    :href="$item['url']"
                                    size="sm"
                                    color="primary"
                                    icon="heroicon-o-arrow-right"
                                >
                                    {{ $item['cta_label'] }}
                                </x-filament::button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        {{-- Buyer Projects Summary Cards (1 buyer -> many projects) --}}
        <section class="gv-card">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-briefcase" class="gv-card-icon" />
                <div>
                    <h2>{{ __('client.dashboard_projects_heading') }}</h2>
                    <p>{{ __('client.dashboard_projects_desc') }}</p>
                </div>
                @if ($d['projects']->isNotEmpty())
                    <a class="gv-card-link" {{ \Filament\Support\generate_href_html($d['projectsIndexUrl']) }}>
                        {{ __('client.view_all_projects') }} →
                    </a>
                @endif
            </header>
            <div class="gv-card-body">
                @if ($d['projects']->isEmpty())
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
                    <div class="gv-buyer-project-grid">
                        @foreach ($d['projects'] as $project)
                            @php
                                $projectUrl = ClientProjectResource::getUrl('view', ['record' => $project], panel: 'client');
                                $lead = $project->primaryAssignee() ?? $project->assignees->first();
                                $pSummary = $d['progressByProject'][$project->id] ?? ['percent' => 0, 'completed_items' => 0, 'total_items' => 0, 'awaiting_buyer_check_items' => 0];
                                $hasPayableTerms = $project->paymentTerms->contains(
                                    fn ($term): bool => in_array($term->statusCode(), ['unpaid', 'overdue', 'rejected'], true)
                                );
                                $needsAction = $project->hasPendingEstimationForBuyer()
                                    || $project->addendums->isNotEmpty()
                                    || $hasPayableTerms
                                    || ($pSummary['awaiting_buyer_check_items'] ?? 0) > 0
                                    || $project->progressUpdates->isNotEmpty()
                                    || ($project->status?->code === 'completed' && $project->reviews->isEmpty());
                            @endphp
                            <article class="gv-buyer-project-card">
                                <div class="gv-buyer-project-card-top">
                                    <span class="gv-code-pill">{{ $project->code }}</span>
                                    <div class="gv-buyer-project-card-badges">
                                        @if ($needsAction)
                                            <x-ui.badge :label="__('client.kpi_action_needed')" tone="warning" icon="heroicon-o-bell-alert" />
                                        @endif
                                        <x-ui.badge
                                            :label="$project->status?->label ?? '—'"
                                            :tone="$project->status?->color ?? 'gray'"
                                        />
                                    </div>
                                </div>

                                <h3 class="gv-buyer-project-card-title">
                                    <a {{ \Filament\Support\generate_href_html($projectUrl) }}>{{ $project->title }}</a>
                                </h3>

                                @if (filled($project->summary))
                                    <p class="gv-buyer-project-card-summary">{{ \Illuminate\Support\Str::limit($project->summary, 140) }}</p>
                                @endif

                                @if ($pSummary['total_items'] > 0 || $pSummary['percent'] > 0)
                                    <div class="gv-mini-progress">
                                        <div class="gv-mini-progress-head">
                                            <span>{{ __('client.progress_label') }}</span>
                                            <strong>{{ $pSummary['percent'] }}% ({{ $pSummary['completed_items'] }}/{{ $pSummary['total_items'] }})</strong>
                                        </div>
                                        <div class="gv-progress-track gv-progress-track-sm">
                                            <div class="gv-progress-fill" style="width: {{ $pSummary['percent'] }}%;"></div>
                                        </div>
                                    </div>
                                @endif

                                <dl class="gv-buyer-project-card-meta">
                                    <div>
                                        <dt>{{ __('client.project_value') }}</dt>
                                        <dd>{{ Money::format((int) $project->active_total_amount, $project->currency) }}</dd>
                                    </div>
                                    <div>
                                        <dt>{{ __('client.estimated_end_date') }}</dt>
                                        <dd>{{ $project->estimated_end_date?->translatedFormat($d['dateFormat']) ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt>{{ __('client.your_project_team') }}</dt>
                                        <dd>
                                            @if ($lead)
                                                {{ $lead->name }}@if ($project->assignees->count() > 1) +{{ $project->assignees->count() - 1 }}@endif
                                            @else
                                                —
                                            @endif
                                        </dd>
                                    </div>
                                </dl>

                                <div class="gv-buyer-project-card-footer">
                                    <x-filament::button
                                        tag="a"
                                        :href="$projectUrl"
                                        size="sm"
                                        :color="$needsAction ? 'primary' : 'gray'"
                                        :outlined="! $needsAction"
                                        icon="heroicon-o-eye"
                                    >
                                        {{ __('client.open_project_workspace') }}
                                    </x-filament::button>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    </div>
</x-filament-panels::page>
