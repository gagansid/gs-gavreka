<?php

namespace App\Filament\Client\Pages;

use App\Filament\Client\Resources\ClientPaymentResource;
use App\Filament\Client\Resources\ClientProjectResource;
use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Models\ClientChecklistItem;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\User;
use App\Services\ClientProgressCalculator;
use App\Services\SiteSettings;
use App\Support\Money;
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
                'milestones.status',
                'checklistItems' => fn ($q) => $q->select([
                    'id', 'client_project_id', 'client_milestone_id', 'title', 'sort_order',
                    'is_completed', 'buyer_check_status', 'created_at',
                ]),
                'progressUpdates' => fn ($q) => $q
                    ->where('requires_buyer_check', true)
                    ->select(['id', 'client_project_id', 'title', 'requires_buyer_check', 'published_at', 'created_at'])
                    ->latest('published_at')
                    ->latest('created_at'),
                'paymentTerms' => fn ($q) => $q->with('status'),
                'reviews' => fn ($q) => $q
                    ->where('user_id', $user->id)
                    ->select(['id', 'client_project_id', 'user_id', 'overall_rating', 'locked_at']),
            ])
            ->latest('updated_at')
            ->get();

        $calculator = app(ClientProgressCalculator::class);
        $progressByProject = [];
        $actionNeededItems = [];
        $openInvoicesCount = 0;
        foreach ($projects as $project) {
            $projectUrl = ClientProjectResource::getUrl('view', ['record' => $project], panel: 'client');
            $progressUrl = $projectUrl.'?tab=progress';
            $paymentsUrl = $projectUrl.'?tab=payments';
            $summary = $calculator->summary($project);
            $progressByProject[$project->id] = $summary;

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

            foreach ($project->paymentTerms as $term) {
                /** @var ClientPaymentTerm $term */
                $tCode = $term->statusCode();
                if (in_array($tCode, ['unpaid', 'overdue', 'rejected', 'pending_verification'], true)) {
                    $openInvoicesCount++;
                }
                if (in_array($tCode, ['unpaid', 'overdue', 'rejected'], true)) {
                    $actionNeededItems[] = [
                        'type' => 'payment',
                        'tone' => $tCode === 'unpaid' ? 'warning' : 'danger',
                        'badge' => $term->status?->label ?? __('client.action_needed_payment_badge'),
                        'project_code' => $project->code,
                        'project_title' => $project->title,
                        'description' => __('client.action_needed_payment_desc', [
                            'invoice' => $term->invoice_number,
                            'title' => $term->title,
                            'amount' => Money::format((int) $term->amount, $term->currency),
                        ]),
                        'cta_label' => __('client.pay_now_btn'),
                        'url' => $paymentsUrl,
                    ];
                }
            }

            $awaitingChecklistCount = $project->checklistItems
                ->filter(fn (ClientChecklistItem $item): bool => $item->isAwaitingBuyerCheck())
                ->count();
            if ($awaitingChecklistCount > 0) {
                $actionNeededItems[] = [
                    'type' => 'checklist_check',
                    'tone' => 'warning',
                    'badge' => __('client.action_needed_checklist_badge'),
                    'project_code' => $project->code,
                    'project_title' => $project->title,
                    'description' => __('client.action_needed_checklist_desc', ['count' => $awaitingChecklistCount]),
                    'cta_label' => __('client.check_progress_cta'),
                    'url' => $progressUrl,
                ];
            }

            foreach ($project->progressUpdates->take(3) as $update) {
                $actionNeededItems[] = [
                    'type' => 'progress_check',
                    'tone' => 'primary',
                    'badge' => __('client.action_needed_progress_badge'),
                    'project_code' => $project->code,
                    'project_title' => $project->title,
                    'description' => __('client.action_needed_progress_desc', ['title' => $update->title]),
                    'cta_label' => __('client.check_progress_cta'),
                    'url' => $progressUrl,
                ];
            }

            if ($project->status?->code === 'completed' && $project->reviews->isEmpty()) {
                $actionNeededItems[] = [
                    'type' => 'review',
                    'tone' => 'success',
                    'badge' => __('client.action_needed_review_badge'),
                    'project_code' => $project->code,
                    'project_title' => $project->title,
                    'description' => __('client.action_needed_review_desc'),
                    'cta_label' => __('client.give_review_cta'),
                    'url' => $projectUrl.'?tab=reviews',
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
            'progressByProject' => $progressByProject,
            'actionNeededItems' => $actionNeededItems,
            'activeProjectsCount' => $activeProjectsCount,
            'actionNeededCount' => count($actionNeededItems),
            'openInvoicesCount' => $openInvoicesCount,
            'mfaEnabled' => $mfaEnabled,
            'dateFormat' => $dateFormat,
            'profileUrl' => Filament::getProfileUrl(),
            'projectsIndexUrl' => ClientProjectResource::getUrl('index', panel: 'client'),
            'paymentsIndexUrl' => ClientPaymentResource::getUrl('index', panel: 'client'),
        ];
    }
}
