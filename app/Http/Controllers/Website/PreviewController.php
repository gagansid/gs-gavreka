<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\PageTranslation;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use Illuminate\Support\Facades\Gate;

class PreviewController extends Controller
{
    public function __invoke(string $locale, string $kind, string $translation)
    {
        abort_unless(auth()->user()?->is_active && auth()->user()->can('dashboard.access'), 403);
        $class = match ($kind) {
            'blog' => PostTranslation::class, 'pages' => PageTranslation::class, default => ProjectTranslation::class
        };
        $item = $class::where('locale', $locale)->whereKey($translation)->whereHas('content')->firstOrFail();
        Gate::authorize('view', $item);
        if ($kind === 'pages') {
            return response()->view('website.page', ['page' => $item, 'code' => $item->page->code, 'preview' => true, 'alternateLinks' => []])
                ->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return response()->view('website.show', ['item' => $item, 'kind' => $kind, 'preview' => true, 'translations' => collect(), 'relatedProjects' => collect()])
            ->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }
}
