<?php

namespace App\Filament\Client\Pages;

use App\Filament\Client\Resources\ClientProjectResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\User;
use App\Services\SiteSettings;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ClientDashboard extends Dashboard
{
    use HasIconBreadcrumbs;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.client.dashboard';

    public static function getNavigationLabel(): string
    {
        return __('admin.dashboard');
    }

    public function getTitle(): string|Htmlable
    {
        return __('admin.dashboard');
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        /** @var User $user */
        $user = Filament::auth()->user();
        $profile = $user->buyerProfile()
            ->select(['id', 'user_id', 'company_name', 'job_title', 'phone'])
            ->first();

        $projects = ClientProject::query()
            ->select(ClientProject::BUYER_SAFE_COLUMNS)
            ->visibleToBuyer($user)
            ->with([
                'status',
                'assignees' => fn ($q) => $q->select(['users.id', 'users.name', 'users.avatar']),
                'addendums' => fn ($q) => $q->where('status', ClientProjectAddendum::STATUS_PROPOSED),
            ])
            ->latest('updated_at')
            ->get();

        $actionNeededItems = [];
        foreach ($projects as $project) {
            $projectUrl = ClientProjectResource::getUrl('view', ['record' => $project], panel: 'client');

            if ($project->hasPendingEstimationForBuyer()) {
                $actionNeededItems[] = [
                    'type' => 'estimation',
                    'tone' => 'warning',
                    'badge' => __('client.action_needed_estimation_badge'),
                    'project_code' => $project->code,
                    'project_title' => $project->title,
                    'description' => filled($project->estimation_adjustment_note)
                        ? __('client.action_needed_estimation_adjusted_desc')
                        : __('client.action_needed_estimation_desc'),
                    'cta_label' => __('client.review_estimation_cta'),
                    'url' => $projectUrl,
                ];
            }

            foreach ($project->addendums as $addendum) {
                $actionNeededItems[] = [
                    'type' => 'addendum',
                    'tone' => 'info',
                    'badge' => __('client.action_needed_addendum_badge'),
                    'project_code' => $project->code,
                    'project_title' => $project->title,
                    'description' => __('client.action_needed_addendum_desc', ['title' => $addendum->title]),
                    'cta_label' => __('client.review_addendum_cta'),
                    'url' => $projectUrl,
                ];
            }
        }

        $activeProjectsCount = $projects
            ->filter(fn (ClientProject $p): bool => $p->status?->code !== 'cancelled')
            ->count();

        $mfaEnabled = filled($user->getAppAuthenticationSecret());
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        return [
            'user' => $user,
            'profile' => $profile,
            'projects' => $projects,
            'actionNeededItems' => $actionNeededItems,
            'activeProjectsCount' => $activeProjectsCount,
            'actionNeededCount' => count($actionNeededItems),
            'openInvoicesCount' => 0,
            'mfaEnabled' => $mfaEnabled,
            'dateFormat' => $dateFormat,
            'profileUrl' => Filament::getProfileUrl(),
            'projectsIndexUrl' => ClientProjectResource::getUrl('index', panel: 'client'),
        ];
    }
}
