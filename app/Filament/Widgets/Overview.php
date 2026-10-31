<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PostResource;
use App\Filament\Resources\PostTranslationResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectTranslationResource;
use App\Models\PublicationStatus;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class Overview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $stats = [];
        if (auth()->user()->can('posts.view')) {
            $stats[] = Stat::make(__('admin.models.Post'), PostResource::getEloquentQuery()->withoutTrashed()->count())->icon('heroicon-o-document-text');
        }
        if (auth()->user()->can('projects.view')) {
            $stats[] = Stat::make(__('admin.models.Project'), ProjectResource::getEloquentQuery()->withoutTrashed()->count())->icon('heroicon-o-cube');
        }
        foreach (['draft', 'in_review', 'scheduled', 'published'] as $code) {
            $count = 0;
            foreach ([PostTranslationResource::class, ProjectTranslationResource::class] as $resource) {
                if ($resource::canViewAny()) {
                    $count += $resource::getEloquentQuery()->withoutTrashed()->whereHas('publicationStatus', fn ($q) => $q->where('code', $code))->count();
                }
            }$stats[] = Stat::make(PublicationStatus::where('code', $code)->first()?->label ?? $code, $count)->icon(match ($code) {
                'draft' => 'heroicon-o-pencil-square', 'in_review' => 'heroicon-o-eye', default => 'heroicon-o-clock'
            });
        }

        return $stats;
    }
}
