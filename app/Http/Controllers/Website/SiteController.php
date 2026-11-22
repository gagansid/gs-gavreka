<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactRequest;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\PageTranslation;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use App\Models\Tag;
use App\Models\User;
use App\Services\ContactProtection;
use App\Services\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SiteController extends Controller
{
    private function query(string $kind, string $locale)
    {
        $class = $kind === 'blog' ? PostTranslation::class : ProjectTranslation::class;

        return $class::published()->where('locale', $locale)->with(['content.author', 'content.category', 'content.tags']);
    }

    public function home(string $locale)
    {
        return view('website.home', ['posts' => $this->query('blog', $locale)->latest('published_at')->limit(3)->get(), 'projects' => $this->query('projects', $locale)->latest('published_at')->limit(3)->get()]);
    }

    public function index(Request $request, string $locale, string $kind)
    {
        abort_unless(in_array($kind, ['blog', 'projects']), 404);
        $q = $this->query($kind, $locale);
        $search = $request->validate(['q' => 'nullable|string|max:150', 'category' => 'nullable|string|max:150', 'tag' => 'nullable|string|max:150']);
        if ($term = $search['q'] ?? null) {
            $q->where(fn ($x) => $x->where('title', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('excerpt', 'like', '%'.addcslashes($term, '%_\\').'%'));
        }
        if ($slug = $search['category'] ?? null) {
            $q->whereHas('content.category', fn ($x) => $x->where('slug', $slug));
        }
        if ($slug = $search['tag'] ?? null) {
            $q->whereHas('content.tags', fn ($x) => $x->where('slug', $slug));
        }
        $size = min(50, max(1, (int) app(SiteSettings::class)->get('posts_per_page', 9)));

        return view('website.index', ['items' => $q->latest('published_at')->paginate($size)->withQueryString(), 'kind' => $kind, 'categories' => Category::where('type', $kind === 'blog' ? 'post' : 'project')->get()]);
    }

    public function show(string $locale, string $kind, string $slug)
    {
        abort_unless(in_array($kind, ['blog', 'projects']), 404);
        $item = $this->query($kind, $locale)->where('slug', $slug)->first();
        if (! $item) {
            $alias = DB::table('content_slug_aliases')->where('content_type', $kind === 'blog' ? 'post' : 'project')->where('locale', $locale)->where('slug', $slug)->first();
            $target = $alias ? $this->query($kind, $locale)->whereKey($alias->translation_id)->first() : null;
            abort_unless($target, 404);

            return redirect()->route('site.show', [$locale, $kind, $target->slug], 301)->header('Cache-Control', 'no-store');
        }
        request()->attributes->set('analytics_content', ['content_type' => $kind === 'blog' ? 'post' : 'project', 'content_id' => $item->content->id, 'translation_id' => $item->id, 'title' => $item->title]);
        $translations = $item->content->translations()->published()->get()->keyBy('locale');

        $relatedProjects = $kind === 'projects'
            ? $this->query('projects', $locale)->where('id', '!=', $item->id)->latest('published_at')->limit(3)->get()
            : collect();

        return view('website.show', compact('item', 'kind', 'translations', 'relatedProjects'));
    }

    public function page(string $locale, string $code)
    {
        abort_unless(in_array($code, ['about', 'privacy']), 404);
        $page = PageTranslation::where('locale', $locale)->whereHas('page', fn ($q) => $q->where('code', $code))->firstOrFail();

        return view('website.page', compact('page', 'code'));
    }

    public function author(string $locale, User $user)
    {
        abort_unless($user->is_active, 404);

        return view('website.author', ['author' => $user, 'posts' => $this->query('blog', $locale)->whereHas('content', fn ($q) => $q->where('author_id', $user->id))->latest('published_at')->get(), 'projects' => $this->query('projects', $locale)->whereHas('content', fn ($q) => $q->where('author_id', $user->id)->orWhereHas('members', fn ($m) => $m->whereKey($user->id)))->get()]);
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
        return view('website.tag', ['tag' => $tag, 'posts' => $this->query('blog', $locale)->whereHas('content.tags', fn ($q) => $q->whereKey($tag->id))->get(), 'projects' => $this->query('projects', $locale)->whereHas('content.tags', fn ($q) => $q->whereKey($tag->id))->get()]);
    }
}
