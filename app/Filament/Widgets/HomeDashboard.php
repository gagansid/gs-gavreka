<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\ActivityResource;
use App\Services\DashboardMetrics;
use Filament\Widgets\Widget;

/** Beranda: one widget, one metrics pass per render (see DashboardMetrics for counting rules). */
class HomeDashboard extends Widget
{
    protected string $view = 'filament.widgets.home-dashboard';

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public string $period = '30';

    public function updatedPeriod(): void
    {
        $this->period = (string) DashboardMetrics::make($this->period)->days;
    }

    public function data(): array
    {
        $metrics = DashboardMetrics::make($this->period);
        $content = collect($metrics->content())->keyBy('key');
        $messages = $metrics->messages();
        $errorLogs = $metrics->errorLogs();
        $queues = $metrics->queues();
        $clientProjects = $metrics->clientProjects();
        $settingsUrl = SiteSettings::canAccess() ? SiteSettings::getUrl() : null;
        // Shortcuts follow the same permission checks as the target pages.
        $shortcuts = array_values(array_filter([
            ($url = $content['posts']['create_url'] ?? null) ? ['heroicon-o-document-plus', __('workspace.add_post'), $url] : null,
            ($url = $content['projects']['create_url'] ?? null) ? ['heroicon-o-cube', __('workspace.add_project'), $url] : null,
            ($url = $clientProjects['projects']['create_url'] ?? null) ? ['heroicon-o-briefcase', __('workspace.add_client_project'), $url] : null,
            $messages ? ['heroicon-o-envelope', __('workspace.open_inbox'), $messages['url']] : null,
            $queues ? ['heroicon-o-queue-list', __('workspace.open_queues'), $queues['url']] : null,
            $errorLogs ? ['heroicon-o-bug-ant', __('workspace.open_error_logs'), $errorLogs['url']] : null,
            $settingsUrl ? ['heroicon-o-cog-6-tooth', __('workspace.open_settings'), $settingsUrl] : null,
        ]));

        return [
            'days' => $metrics->days,
            'content' => $content->values()->all(),
            'workflow' => $metrics->workflow(),
            'messages' => $messages,
            'errorLogs' => $errorLogs,
            'queues' => $queues,
            'clientProjects' => $clientProjects,
            'trend' => $metrics->trend(),
            'review' => $metrics->queue('in_review'),
            'scheduled' => $metrics->queue('scheduled'),
            'activity' => $metrics->activity(),
            'activityUrl' => ActivityResource::canViewAny() ? ActivityResource::getUrl('index') : null,
            'shortcuts' => $shortcuts,
        ];
    }
}
