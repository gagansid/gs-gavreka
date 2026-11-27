<?php

namespace App\Filament\Resources\SystemErrorLogHandlers;

use App\Filament\Resources\SystemErrorLogResource;
use App\Models\ErrorStatus;
use App\Models\SystemErrorLog;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class ListRecords extends \App\Filament\Shared\ListRecords
{
    protected static string $resource = SystemErrorLogResource::class;

    public function getHeader(): ?View
    {
        return view('filament.admin.error-logs-stats', [
            'title' => $this->getTitle(),
            'breadcrumbs' => $this->getBreadcrumbs(),
            'stats' => SystemErrorLogResource::summaryStats(),
        ]);
    }

    public function getTabs(): array
    {
        $base = fn (): Builder => SystemErrorLog::query()->withoutTrashed();
        $unresolved = (clone $base())->unresolved()->count();
        $highImpact = (clone $base())->unresolved()->highImpact()->count();
        $regressed = (clone $base())->unresolved()->where('is_regressed', true)->count();

        return [
            'all' => Tab::make(__('error_logs.tabs.all')),

            'unresolved' => Tab::make(__('error_logs.tabs.unresolved'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->unresolved())
                ->badge($unresolved > 0 ? $unresolved : null)
                ->badgeColor($highImpact > 0 ? 'danger' : 'warning'),

            'high_impact' => Tab::make(__('error_logs.tabs.high_impact'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->unresolved()->highImpact())
                ->badge($highImpact > 0 ? $highImpact : null)
                ->badgeColor('danger'),

            'regressed' => Tab::make(__('error_logs.tabs.regressed'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->unresolved()->where('is_regressed', true))
                ->badge($regressed > 0 ? $regressed : null)
                ->badgeColor('warning'),

            'investigating' => Tab::make(__('error_logs.tabs.investigating'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('status', fn (Builder $s) => $s->where('code', ErrorStatus::CODE_INVESTIGATING))),

            'resolved' => Tab::make(__('error_logs.tabs.resolved'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('status', fn (Builder $s) => $s->where('code', ErrorStatus::CODE_RESOLVED))),

            'ignored' => Tab::make(__('error_logs.tabs.ignored'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('status', fn (Builder $s) => $s->where('code', ErrorStatus::CODE_IGNORED))),
        ];
    }
}
