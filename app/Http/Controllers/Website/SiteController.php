<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactRequest;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Tag;
use App\Models\User;
use App\Services\ContactProtection;
use App\Services\PublicProfiles;
use App\Services\SiteSettings;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SiteController extends Controller
{
    /** Latest items per section on the home page. */
    public const HOME_ITEMS = 3;

    /** Other projects suggested beside a project detail page. */
    public const RELATED_PROJECTS = 3;

    public static function query(string $kind, string $locale)
    {
        $class = $kind === 'blog' ? PostTranslation::class : ProjectTranslation::class;
        // Eager loads cover everything cards and detail pages read, avoiding per-card queries.
        $relations = $kind === 'blog' ? ['content.author', 'content.category', 'content.tags'] : ['content.author', 'content.category', 'content.tags', 'content.status', 'content.members'];

        return $class::published()->where('locale', $locale)->with($relations)->orderByDesc('first_published_at')->orderByDesc('published_at');
    }

    public static function perPage(): int
    {
        return min(50, max(1, (int) app(SiteSettings::class)->get('posts_per_page', 9)));
    }

    /** Portable LIKE: escapes the wildcard characters with an explicit ESCAPE clause (SQLite has no default escape). */
    public static function whereLike($query, array $columns, string $term): void
    {
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $query->where(function ($q) use ($columns, $pattern) {
            foreach ($columns as $column) {
                $q->orWhereRaw($q->getQuery()->getGrammar()->wrap($column)." LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    public function home(string $locale)
    {
        return view('website.home', ['posts' => self::homeItems('blog', $locale), 'projects' => self::homeItems('projects', $locale)]);
    }

    /** Featured items published in this locale, in manual order; the latest items when none are featured. */
    private static function homeItems(string $kind, string $locale)
    {
        $parent = $kind === 'blog' ? Post::class : Project::class;
        [$parents, $translations, $key] = $kind === 'blog' ? ['posts', 'post_translations', 'post_id'] : ['projects', 'project_translations', 'project_id'];
        $featured = self::query($kind, $locale)->whereHas('content', fn ($q) => $q->whereNotNull('featured_order'))
            ->reorder()->orderBy($parent::select('featured_order')->whereColumn($parents.'.id', $translations.'.'.$key))->limit(self::HOME_ITEMS)->get();

        return $featured->isNotEmpty() ? $featured : self::query($kind, $locale)->limit(self::HOME_ITEMS)->get();
    }

    public function index(Request $request, string $locale, string $kind)
    {
        abort_unless(in_array($kind, ['blog', 'projects']), 404);
        $q = self::query($kind, $locale);
        $search = $request->validate(['q' => 'nullable|string|max:150', 'category' => 'nullable|string|max:150', 'tag' => 'nullable|string|max:150']);
        if ($term = $search['q'] ?? null) {
            self::whereLike($q, ['title', 'excerpt'], $term);
        }
        if ($slug = $search['category'] ?? null) {
            $q->whereHas('content.category', fn ($x) => $x->where('slug', $slug));
        }
        if ($slug = $search['tag'] ?? null) {
            $q->whereHas('content.tags', fn ($x) => $x->where('slug', $slug));
        }

        return view('website.index', ['items' => $q->paginate(self::perPage())->withQueryString(), 'kind' => $kind, 'categories' => Category::where('type', $kind === 'blog' ? 'post' : 'project')->get()]);
    }

    /** Site-wide search over published articles and projects in the active locale (title, excerpt, body). */
    public function search(Request $request, string $locale)
    {
        $term = trim((string) ($request->validate(['q' => 'nullable|string|max:150'], [], ['q' => __('site.search_label')])['q'] ?? ''));
        $results = null;
        if (mb_strlen($term) >= 2) {
            $ids = function (string $kind) use ($locale, $term) {
                $class = $kind === 'blog' ? PostTranslation::class : ProjectTranslation::class;
                $query = $class::published()->where('locale', $locale);
                self::whereLike($query, ['title', 'excerpt', 'body'], $term);

                return $query->toBase()->select(['id', DB::raw("'".$kind."' as kind"), 'first_published_at', 'published_at']);
            };
            $results = $ids('blog')->unionAll($ids('projects'))->orderByDesc('first_published_at')->orderByDesc('published_at')->orderBy('id')
                ->paginate(self::perPage())->withQueryString();
            $models = collect(['blog', 'projects'])->mapWithKeys(fn ($kind) => [$kind => self::query($kind, $locale)->whereKey($results->getCollection()->where('kind', $kind)->pluck('id'))->get()->keyBy('id')]);
            $results->setCollection($results->getCollection()->map(fn ($row) => $models[$row->kind][$row->id]?->setAttribute('search_kind', $row->kind))->filter()->values());
        }

        return response()->view('website.search', ['results' => $results, 'term' => $term])->header('X-Robots-Tag', 'noindex, follow');
    }

    public function show(string $locale, string $kind, string $slug)
    {
        abort_unless(in_array($kind, ['blog', 'projects']), 404);
        $item = self::query($kind, $locale)->where('slug', $slug)->first();
        if (! $item) {
            $alias = DB::table('content_slug_aliases')->where('content_type', $kind === 'blog' ? 'post' : 'project')->where('locale', $locale)->where('slug', $slug)->first();
            $target = $alias ? self::query($kind, $locale)->whereKey($alias->translation_id)->first() : null;
            abort_unless($target, 404);

            return redirect()->route('site.show', [$locale, $kind, $target->slug], 301)->header('Cache-Control', 'no-store');
        }
        request()->attributes->set('analytics_content', ['content_type' => $kind === 'blog' ? 'post' : 'project', 'content_id' => $item->content->id, 'translation_id' => $item->id, 'title' => $item->title]);
        $translations = $item->content->translations()->published()->get()->keyBy('locale');

        $relatedProjects = $kind === 'projects'
            ? self::query('projects', $locale)->where('id', '!=', $item->id)->limit(self::RELATED_PROJECTS)->get()
            : collect();

        return view('website.show', compact('item', 'kind', 'translations', 'relatedProjects'));
    }

    /**
     * Published pages by slug. Unknown slugs fall back to a page code (old /about, /privacy links) or to the
     * same page's slug in another locale (language switcher), answered with a 301 to the current slug.
     */
    public function page(string $locale, string $page)
    {
        $published = fn () => PageTranslation::published()->where('locale', $locale)->with('page');
        $translation = $published()->where('slug', $page)->first();
        if (! $translation) {
            $pageId = Page::where('code', $page)->value('id') ?? PageTranslation::published()->where('slug', $page)->value('page_id');
            $target = $pageId ? $published()->where('page_id', $pageId)->first() : null;
            abort_unless($target, 404);

            return redirect()->route('site.page', [$locale, $target->slug], 301)->header('Cache-Control', 'no-store');
        }
        $translations = PageTranslation::published()->where('page_id', $translation->page_id)->get(['locale', 'slug']);
        $alternateLinks = $translations->mapWithKeys(fn ($t) => [$t->locale => route('site.page', [$t->locale, $t->slug])])->all();

        return view('website.page', ['page' => $translation, 'code' => $translation->page->code, 'alternateLinks' => $alternateLinks]);
    }

    public function author(string $locale, User $user)
    {
        abort_unless(PublicProfiles::available([$user->id], $locale), 404);
        $posts = self::query('blog', $locale)->whereHas('content', fn ($q) => $q->where('author_id', $user->id));
        $projects = self::query('projects', $locale)->whereHas('content', fn ($q) => $q->where(fn ($w) => $w->where('author_id', $user->id)->orWhereHas('members', fn ($m) => $m->whereKey($user->id))));

        $alternateLocales = array_values(array_filter(Locales::codes(), fn ($code) => $code === $locale || PublicProfiles::available([$user->id], $code)));

        return view('website.author', ['alternateLocales' => $alternateLocales, 'author' => $user, 'posts' => $posts->paginate(self::perPage(), ['*'], 'posts_page')->withQueryString(), 'projects' => $projects->paginate(self::perPage(), ['*'], 'projects_page')->withQueryString()]);
    }

    public function contact(string $locale)
    {
        return response()->view('website.contact')->header('Cache-Control', 'no-store, private');
    }

    public function send(ContactRequest $request, string $locale)
    {
        $data = $request->safe()->only(['name', 'email', 'subject', 'message']);
        app(ContactProtection::class)->submit($request, $data,
            fn () => DB::transaction(fn () => ContactMessage::create($data)));

        return back()->with('success', __('site.sent'));
    }

    public function tag(string $locale, Tag $tag)
    {
        $posts = self::query('blog', $locale)->whereHas('content.tags', fn ($q) => $q->whereKey($tag->id));
        $projects = self::query('projects', $locale)->whereHas('content.tags', fn ($q) => $q->whereKey($tag->id));

        return view('website.tag', ['tag' => $tag, 'posts' => $posts->paginate(self::perPage(), ['*'], 'posts_page')->withQueryString(), 'projects' => $projects->paginate(self::perPage(), ['*'], 'projects_page')->withQueryString()]);
    }
}
