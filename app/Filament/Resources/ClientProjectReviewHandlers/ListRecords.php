<?php

namespace App\Filament\Resources\ClientProjectReviewHandlers;

use App\Filament\Resources\ClientProjectReviewResource;
use Illuminate\Contracts\View\View;

class ListRecords extends \App\Filament\Shared\ListRecords
{
    protected static string $resource = ClientProjectReviewResource::class;

    public function getHeader(): ?View
    {
        return view('filament.admin.client-reviews-stats', [
            'title' => $this->getTitle(),
            'breadcrumbs' => $this->getBreadcrumbs(),
            'stats' => ClientProjectReviewResource::summaryStats(),
        ]);
    }
}
