<?php

namespace App\Services;

use App\Filament\Resources\ActivityResource;
use App\Filament\Resources\ContactMessageResource;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\PostTranslationResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectTranslationResource;
use App\Models\Activity;
use App\Models\ContactMessage;
use App\Models\PublicationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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

    /** Oldest waiting review first; upcoming schedule soonest first. */
    public function queue(string $code, int $limit = 5): Collection
    {
        $rows = collect();
        $format = app(SiteSettings::class)->get('date_format', 'd M Y').' '.app(SiteSettings::class)->get('time_format', 'H:i');
        foreach ($this->versionResources() as $resource) {
            $column = $code === 'scheduled' ? 'scheduled_at' : 'updated_at';
            $query = $this->versions($resource)->with('content.author')->whereHas('publicationStatus', fn ($q) => $q->where('code', $code));
            if ($code === 'scheduled') {
                $query->where('scheduled_at', '>=', now());
            }
            foreach ($query->orderBy($column)->limit($limit)->get() as $row) {
                $time = $row->{$column};
                $rows->push([
                    'title' => $row->title,
                    'locale' => $row->locale,
                    'type' => $resource === PostTranslationResource::class ? PostResource::getModelLabel() : ProjectResource::getModelLabel(),
                    'author' => $row->content?->author?->name,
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
}
