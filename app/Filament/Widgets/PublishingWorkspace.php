<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PostResource;
use App\Filament\Resources\PostTranslationResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectTranslationResource;
use App\Models\Activity;
use App\Models\ContactMessage;
use App\Models\PublicationStatus;
use App\Services\SiteSettings;
use Filament\Widgets\Widget;

class PublishingWorkspace extends Widget
{
    protected string $view = 'filament.widgets.publishing-workspace';

    protected int|string|array $columnSpan = 'full';

    public string $period = '30';

    public function data(): array
    {
        $days = in_array($this->period, ['7', '30', '90']) ? (int) $this->period : 30;
        $zone = app(SiteSettings::class)->get('timezone', 'Asia/Jakarta');
        $end = now($zone)->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();
        $previous = $start->copy()->subDays($days);
        $metrics = [];
        $trend = array_fill(0, $days, 0);
        $status = [];
        $review = [];
        $scheduled = [];
        foreach ([PostResource::class, ProjectResource::class] as $resource) {
            if (! $resource::canViewAny()) {
                continue;
            }
            $q = $resource::getEloquentQuery()->withoutTrashed();
            $current = (clone $q)->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])->count();
            $before = (clone $q)->whereBetween('created_at', [$previous->copy()->utc(), $start->copy()->utc()->subMicrosecond()])->count();
            $metrics[] = ['label' => $resource::getPluralModelLabel(), 'total' => (clone $q)->count(), 'current' => $current, 'difference' => $current - $before, 'percent' => $before ? round(($current - $before) / $before * 100, 1) : null];
            foreach ((clone $q)->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])->get(['created_at']) as $row) {
                $index = (int) $start->diffInDays($row->created_at->copy()->timezone($zone)->startOfDay());
                if (isset($trend[$index])) {
                    $trend[$index]++;
                }
            }
        }
        foreach ([PostTranslationResource::class, ProjectTranslationResource::class] as $resource) {
            if (! $resource::canViewAny()) {
                continue;
            }
            $q = $resource::getEloquentQuery()->withoutTrashed()->whereHas('content', fn ($q) => $q->whereNull('deleted_at'));
            $counts = (clone $q)->selectRaw('publication_status_id, COUNT(*) as aggregate')->groupBy('publication_status_id')->pluck('aggregate', 'publication_status_id');
            foreach (PublicationStatus::whereIn('id', $counts->keys())->get() as $master) {
                $status[$master->code] = ($status[$master->code] ?? 0) + (int) $counts[$master->id];
            }
            foreach (['in_review' => 'review', 'scheduled' => 'scheduled'] as $code => $target) {
                $rows = (clone $q)->whereHas('publicationStatus', fn ($q) => $q->where('code', $code))->orderBy($code === 'scheduled' ? 'scheduled_at' : 'updated_at')->limit(5)->get();
                foreach ($rows as $row) {
                    $entry = ['title' => $row->title, 'locale' => $row->locale, 'time' => ($row->scheduled_at ?? $row->updated_at)?->timezone($zone)->format('d M Y H:i'), 'url' => $resource::canEdit($row) ? $resource::getUrl('edit', ['record' => $row]) : null];
                    if ($target === 'review') {
                        $review[] = $entry;
                    } else {
                        $scheduled[] = $entry;
                    }
                }
            }
        }
        $messages = auth()->user()->can('messages.view') ? ContactMessage::whereNull('read_at')->count() : null;
        $activity = auth()->user()->can('audit.view') ? Activity::latest()->limit(5)->get() : collect();
        $labels = PublicationStatus::get()->mapWithKeys(fn ($s) => [$s->code => $s->label])->all();

        return compact('messages', 'activity', 'metrics', 'trend', 'status', 'review', 'scheduled', 'labels', 'days');
    }
}
