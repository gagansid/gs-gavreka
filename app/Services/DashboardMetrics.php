<?php

namespace App\Services;

use App\Filament\Resources\ActivityResource;
use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Resources\ClientProjectResource;
use App\Filament\Resources\ClientProjectReviewResource;
use App\Filament\Resources\ContactMessageResource;
use App\Filament\Resources\PageResource;
use App\Filament\Resources\PageTranslationResource;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\PostTranslationResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectTranslationResource;
use App\Filament\Resources\QueueJobRunResource;
use App\Filament\Resources\SystemErrorLogResource;
use App\Models\Activity;
use App\Models\ClientChecklistItem;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectRevision;
use App\Models\ContactMessage;
use App\Models\PublicationStatus;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Beranda metrics. Counting rules (documented in docs/ADMIN-UI-STANDARD.md § Beranda):
 * - "Tulisan"/"Proyek" count parent content records; each record counts once regardless of languages.
 * - Workflow states (draft, review, scheduled, published) count language versions, because status
 *   belongs to each translation. Versions of trashed parents are excluded.
 * - Snapshot values describe the current state; period values count activity inside the selected
 *   window and compare it with the immediately preceding window of equal length.
 * - Every query goes through the resource query, so ownership/permission scope applies.
 */
class DashboardMetrics
{
    public const PERIODS = [7, 30, 90];

    private CarbonImmutable $start;

    private CarbonImmutable $end;

    private CarbonImmutable $previousStart;

    private string $zone;

    public function __construct(public readonly int $days = 30, ?CarbonImmutable $now = null)
    {
        $this->zone = app(SiteSettings::class)->get('timezone', 'Asia/Jakarta');
        $now = ($now ?? CarbonImmutable::now())->setTimezone($this->zone);
        $this->end = $now->endOfDay();
        $this->start = $this->end->subDays($days - 1)->startOfDay();
        $this->previousStart = $this->start->subDays($days);
    }

    public static function make(int|string $days): self
    {
        return new self(in_array((int) $days, self::PERIODS, true) ? (int) $days : 30);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function window(bool $previous = false): array
    {
        return $previous
            ? [$this->previousStart->utc(), $this->start->subMicrosecond()->utc()]
            : [$this->start->utc(), $this->end->utc()];
    }

    /** Delta between two activity counts; percentages only when the baseline is non-zero. */
    public static function compare(int $current, int $previous): array
    {
        return [
            'current' => $current,
            'previous' => $previous,
            'difference' => $current - $previous,
            'percent' => $previous > 0 ? (int) round(($current - $previous) / $previous * 100) : null,
            'state' => $previous > 0 ? ($current <=> $previous) : ($current > 0 ? 'new' : 'none'),
        ];
    }

    /** Parent content resources the user may list. */
    private function contentResources(): array
    {
        return array_values(array_filter([PostResource::class, ProjectResource::class], fn ($resource) => $resource::canViewAny()));
    }

    private function versionResources(): array
    {
        return array_values(array_filter([PostTranslationResource::class, ProjectTranslationResource::class], fn ($resource) => $resource::canViewAny()));
    }

    private function versions(string $resource): Builder
    {
        return $resource::getEloquentQuery()->withoutTrashed()->whereHas('content');
    }

    private function countBetween(Builder $query, string $column, bool $previous = false): int
    {
        return (clone $query)->whereBetween($column, $this->window($previous))->count();
    }

    public function content(): array
    {
        $rows = [];
        foreach ($this->contentResources() as $resource) {
            $query = $resource::getEloquentQuery()->withoutTrashed();
            $rows[] = [
                'key' => $resource::prefix(),
                'label' => $resource::getPluralModelLabel(),
                'total' => (clone $query)->count(),
                'created' => self::compare($this->countBetween($query, 'created_at'), $this->countBetween($query, 'created_at', true)),
                'url' => $resource::getUrl('index'),
                'create_url' => $resource::canCreate() ? $resource::getUrl('create') : null,
            ];
        }

        return $rows;
    }

    /** Current language versions per status code, plus versions published during the period. */
    public function workflow(): array
    {
        $byStatus = [];
        $published = ['current' => 0, 'previous' => 0];
        foreach ($this->versionResources() as $resource) {
            $query = $this->versions($resource);
            $counts = (clone $query)->selectRaw('publication_status_id, COUNT(*) as aggregate')->groupBy('publication_status_id')->pluck('aggregate', 'publication_status_id');
            foreach ($counts as $id => $count) {
                $byStatus[$id] = ($byStatus[$id] ?? 0) + (int) $count;
            }
            $published['current'] += $this->countBetween($query, 'published_at');
            $published['previous'] += $this->countBetween($query, 'published_at', true);
        }
        $statuses = PublicationStatus::orderBy('sort_order')->get();

        return [
            'available' => $this->versionResources() !== [],
            'states' => $statuses->map(fn (PublicationStatus $status) => [
                'code' => $status->code,
                'label' => $status->label,
                'tone' => $status->color,
                'count' => $byStatus[$status->id] ?? 0,
            ])->filter(fn ($state) => $state['count'] > 0 || in_array($state['code'], ['draft', 'in_review', 'scheduled', 'published'], true))->values()->all(),
            'published' => self::compare($published['current'], $published['previous']),
        ];
    }

    /** Daily series in the site timezone: parent content created and language versions published. */
    public function trend(): array
    {
        $days = collect(range(0, $this->days - 1))->map(fn ($offset) => $this->start->addDays($offset)->toDateString());
        $created = array_fill_keys($days->all(), 0);
        $published = $created;
        [$from, $to] = $this->window();
        foreach ($this->contentResources() as $resource) {
            foreach ($resource::getEloquentQuery()->withoutTrashed()->whereBetween('created_at', [$from, $to])->pluck('created_at') as $at) {
                $day = $at->copy()->timezone($this->zone)->toDateString();
                if (isset($created[$day])) {
                    $created[$day]++;
                }
            }
        }
        foreach ($this->versionResources() as $resource) {
            foreach ($this->versions($resource)->whereBetween('published_at', [$from, $to])->pluck('published_at') as $at) {
                $day = $at->setTimezone($this->zone)->toDateString();
                if (isset($published[$day])) {
                    $published[$day]++;
                }
            }
        }

        return $days->map(fn ($date) => [
            'date' => $date,
            'label' => CarbonImmutable::parse($date, $this->zone)->translatedFormat('d M'),
            'created' => $created[$date] ?? 0,
            'published' => $published[$date] ?? 0,
        ])->all();
    }

    private function queueVersionResources(): array
    {
        return array_values(array_filter(
            [PostTranslationResource::class, ProjectTranslationResource::class, PageTranslationResource::class],
            fn ($resource) => $resource::canViewAny(),
        ));
    }

    /** Oldest waiting review first; upcoming schedule soonest first. */
    public function queue(string $code, int $limit = 5): Collection
    {
        $rows = collect();
        $format = app(SiteSettings::class)->get('date_format', 'd M Y').' '.app(SiteSettings::class)->get('time_format', 'H:i');
        foreach ($this->queueVersionResources() as $resource) {
            $column = $code === 'scheduled' ? 'scheduled_at' : 'updated_at';
            $parentRelation = $resource === PageTranslationResource::class ? 'page' : 'content.author';
            $query = $resource::getEloquentQuery()->withoutTrashed()->with($parentRelation)
                ->whereHas($resource === PageTranslationResource::class ? 'page' : 'content')
                ->whereHas('publicationStatus', fn ($q) => $q->where('code', $code));
            if ($code === 'scheduled') {
                $query->where('scheduled_at', '>=', now());
            }
            foreach ($query->orderBy($column)->limit($limit)->get() as $row) {
                $time = $row->{$column};
                $typeLabel = match ($resource) {
                    PostTranslationResource::class => PostResource::getModelLabel(),
                    ProjectTranslationResource::class => ProjectResource::getModelLabel(),
                    default => PageResource::getModelLabel(),
                };
                $rows->push([
                    'title' => $row->title,
                    'locale' => $row->locale,
                    'type' => $typeLabel,
                    'author' => $resource === PageTranslationResource::class ? null : $row->content?->author?->name,
                    'sort' => $time?->getTimestamp() ?? 0,
                    'time' => $time?->copy()->setTimezone($this->zone)->translatedFormat($format),
                    'relative' => $time?->copy()->setTimezone($this->zone)->diffForHumans(),
                    'url' => $resource::canEdit($row) ? $resource::getUrl('edit', ['record' => $row]) : null,
                ]);
            }
        }

        return $rows->sortBy('sort')->take($limit)->values();
    }

    public function messages(): ?array
    {
        if (! auth()->user()?->can('messages.view')) {
            return null;
        }
        $query = ContactMessage::query();

        return [
            'unread' => (clone $query)->whereNull('read_at')->count(),
            'received' => self::compare($this->countBetween($query, 'created_at'), $this->countBetween($query, 'created_at', true)),
            'url' => ContactMessageResource::getUrl('index'),
        ];
    }

    public function errorLogs(): ?array
    {
        if (! SystemErrorLogResource::canViewAny() || ! Schema::hasTable('system_error_logs')) {
            return null;
        }

        $base = SystemErrorLog::query()->withoutTrashed();

        return [
            'unresolved' => (clone $base)->unresolved()->count(),
            'high_impact' => (clone $base)->unresolved()->highImpact()->count(),
            'last_24h' => (clone $base)->where('last_occurred_at', '>=', now('UTC')->subDay())->count(),
            'url' => SystemErrorLogResource::getUrl('index'),
        ];
    }

    public function queues(): ?array
    {
        if (! QueueJobRunResource::canViewAny() || ! Schema::hasTable('queue_job_runs') || ! Schema::hasTable('queue_statuses')) {
            return null;
        }

        $base = QueueJobRun::query()->withoutTrashed();

        return [
            'active' => (clone $base)->active()->count(),
            'processing' => (clone $base)->withStatusCode(QueueStatus::CODE_PROCESSING)->count(),
            'failed' => (clone $base)->withStatusCode(QueueStatus::CODE_FAILED)->count(),
            'completed_24h' => (clone $base)->withStatusCode(QueueStatus::CODE_COMPLETED)->where('finished_at', '>=', now('UTC')->subDay())->count(),
            'url' => QueueJobRunResource::getUrl('index'),
        ];
    }

    public function activity(int $limit = 6): Collection
    {
        if (! ActivityResource::canViewAny()) {
            return collect();
        }

        return Activity::query()->latest('created_at')->limit($limit)->get()->map(fn (Activity $event) => [
            'actor' => $event->properties['actor_name'] ?? __('admin.system'),
            'event' => $event->event,
            'module' => ActivityResource::moduleLabel($event->subject_type),
            'time' => $event->created_at?->timezone($this->zone)->diffForHumans(),
        ]);
    }

    /**
     * Client Projects real metrics, strictly scoped by permission & project ownership.
     * Production/Manual revenue NEVER includes Sandbox test settlements.
     */
    public function clientProjects(): ?array
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $user->is_active || $user->trashed() || ! $user->can('dashboard.access')) {
            return null;
        }

        $canProjects = $user->can('client_projects.view') && Schema::hasTable('client_projects');
        $canPayments = $user->can('client_payments.view') && Schema::hasTable('client_payment_terms');
        $canReviews = $user->can('client_reviews.view') && Schema::hasTable('client_project_reviews');

        if (! $canProjects && ! $canPayments && ! $canReviews) {
            return null;
        }

        $data = [
            'projects' => null,
            'payments' => null,
            'reviews' => null,
        ];

        if ($canProjects) {
            $baseProjects = ClientProjectResource::getEloquentQuery()->withoutTrashed();
            $scopedIds = (clone $baseProjects)->pluck('client_projects.id');

            $activeCount = (clone $baseProjects)
                ->whereHas('status', fn (Builder $s) => $s->whereNotIn('code', ['draft', 'completed', 'cancelled']))
                ->count();

            $awaitingBuyerCount = (clone $baseProjects)
                ->whereHas('status', fn (Builder $s) => $s->whereNotIn('code', ['draft', 'cancelled']))
                ->where(function (Builder $q): void {
                    $q->where(fn (Builder $e) => $e
                        ->whereHas('status', fn (Builder $s) => $s->where('code', 'estimation'))
                        ->whereNull('estimation_approved_at'))
                        ->orWhereHas('status', fn (Builder $s) => $s->where('code', 'in_review'))
                        ->orWhereHas('addendums', fn (Builder $a) => $a->where('status', ClientProjectAddendum::STATUS_PROPOSED))
                        ->orWhereHas('checklistItems', fn (Builder $c) => $c
                            ->where('is_completed', true)
                            ->where('buyer_check_status', ClientChecklistItem::BUYER_CHECK_PENDING));
                })
                ->count();

            $projectsInRevision = (clone $baseProjects)
                ->whereHas('status', fn (Builder $s) => $s->where('code', 'revision'))
                ->count();

            $openRevisionRounds = ($scopedIds->isNotEmpty() && Schema::hasTable('client_project_revisions'))
                ? ClientProjectRevision::query()
                    ->whereIn('client_project_id', $scopedIds)
                    ->whereNull('resolved_at')
                    ->count()
                : 0;

            $data['projects'] = [
                'total' => $scopedIds->count(),
                'active' => $activeCount,
                'awaiting_buyer' => $awaitingBuyerCount,
                'active_revisions' => $openRevisionRounds,
                'projects_in_revision' => $projectsInRevision,
                'url' => ClientProjectResource::getUrl('index'),
                'create_url' => ClientProjectResource::canCreate() ? ClientProjectResource::getUrl('create') : null,
            ];
        }

        if ($canPayments) {
            $baseTerms = ClientPaymentTermResource::getEloquentQuery()->withoutTrashed();

            $pendingVerification = (clone $baseTerms)
                ->whereHas('status', fn (Builder $s) => $s->where('code', 'pending_verification'))
                ->count();

            $overdue = (clone $baseTerms)
                ->whereHas('status', fn (Builder $s) => $s->where('code', 'overdue'))
                ->count();

            $defaultCurrency = Money::normalizeCurrency((string) app(SiteSettings::class)->get('client_default_currency', 'IDR'));

            // STRICTLY production & manual revenue only — sandbox test settlements are excluded!
            $productionRows = (clone $baseTerms)
                ->whereHas('status', fn (Builder $s) => $s->where('code', 'paid'))
                ->whereIn('paid_mode', [ClientPaymentTerm::PAID_MODE_PRODUCTION, ClientPaymentTerm::PAID_MODE_MANUAL])
                ->selectRaw('currency, COALESCE(SUM(amount), 0) as aggregate')
                ->groupBy('currency')
                ->pluck('aggregate', 'currency')
                ->map(fn ($v): int => (int) $v)
                ->all();

            $sandboxRows = (clone $baseTerms)
                ->whereHas('status', fn (Builder $s) => $s->where('code', 'paid'))
                ->where('paid_mode', ClientPaymentTerm::PAID_MODE_SANDBOX)
                ->selectRaw('currency, COALESCE(SUM(amount), 0) as aggregate')
                ->groupBy('currency')
                ->pluck('aggregate', 'currency')
                ->map(fn ($v): int => (int) $v)
                ->all();

            $primaryCurrency = array_key_exists($defaultCurrency, $productionRows)
                ? $defaultCurrency
                : (array_key_first($productionRows) ?: $defaultCurrency);
            $primaryRevenue = (int) ($productionRows[$primaryCurrency] ?? 0);

            $otherCurrencies = [];
            foreach ($productionRows as $curr => $total) {
                if ($curr !== $primaryCurrency && $total > 0) {
                    $otherCurrencies[$curr] = Money::format($total, (string) $curr);
                }
            }

            $sandboxParts = [];
            foreach ($sandboxRows as $curr => $total) {
                if ($total > 0) {
                    $sandboxParts[] = Money::format((int) $total, (string) $curr);
                }
            }
            $sandboxTotal = (int) ($sandboxRows[$primaryCurrency] ?? 0);

            $data['payments'] = [
                'pending_verification' => $pendingVerification,
                'overdue' => $overdue,
                'production_revenue' => $primaryRevenue,
                'production_currency' => $primaryCurrency,
                'production_revenue_formatted' => Money::format($primaryRevenue, $primaryCurrency),
                'production_by_currency' => $productionRows,
                'other_currencies_formatted' => $otherCurrencies,
                'sandbox_total' => $sandboxTotal,
                'sandbox_by_currency' => $sandboxRows,
                'sandbox_total_formatted' => $sandboxParts !== [] ? implode(' · ', $sandboxParts) : null,
                'url' => ClientPaymentTermResource::getUrl('index'),
            ];
        }

        if ($canReviews) {
            $baseReviews = ClientProjectReviewResource::getEloquentQuery()->withoutTrashed();
            $reviewsCount = (clone $baseReviews)->count();
            $avgOverall = $reviewsCount > 0 ? round((float) (clone $baseReviews)->avg('overall_rating'), 1) : null;
            $pendingModeration = (clone $baseReviews)
                ->where('allow_public_display', true)
                ->where('is_approved_for_public', false)
                ->count();

            $data['reviews'] = [
                'count' => $reviewsCount,
                'average_rating' => $avgOverall,
                'pending_moderation' => $pendingModeration,
                'url' => ClientProjectReviewResource::getUrl('index'),
            ];
        }

        return $data;
    }
}
