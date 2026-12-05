@php
    $project = $item->content;
    $cover = $project->cover_image ? asset('storage/'.$project->cover_image) : null;
    $coverAlt = $project->coverAlt() ?: $item->title;
    $gallery = array_values($project->gallery ?? []);
    $video = \App\Support\VideoEmbed::parse($project->video_url ?? null);
    $position = $cover ? 1 : 0;
    $members = $project->members;
@endphp
<article aria-labelledby="content-title">
    <header class="project-header">
        <div class="site-container">
            <x-site.breadcrumbs :items="$crumbs" />
            <div class="project-heading">
                <div class="project-heading-text">
                    <p class="eyebrow">{{ $project->category?->label ?? __('site.projects') }}</p>
                    <h1 id="content-title">{{ $item->title }}</h1>
                    @if($item->excerpt)<p class="lead">{{ $item->excerpt }}</p>@endif
                    <div class="project-meta">
                        @if($project->author)<span class="project-meta-item"><x-site.avatar :user="$project->author" />{{ __('site.by') }}&nbsp;@if(in_array((string) $project->author_id, $profiles, true))<a class="byline-link" href="{{ route('site.author', [$locale, $project->author_id]) }}">{{ $project->author->name }}</a>@else{{ $project->author->name }}@endif</span>@endif
                        @if($project->status)<x-site.badge :tone="$project->status->color" dot>{{ $project->status->label }}</x-site.badge>@endif
                        @if($date)<span class="project-meta-item"><x-site.icon name="calendar" /><time datetime="{{ $date->toAtomString() }}">{{ $dateLabel }}</time></span>@endif
                        @if($members->isNotEmpty())
                            <span class="project-meta-item"><span class="avatar-stack">@foreach($members->take(4) as $member)<x-site.avatar :user="$member" />@endforeach</span>{{ trans_choice('site.count_members', $members->count(), ['count' => $members->count()]) }}</span>
                        @endif
                    </div>
                </div>
                @if($project->demo_url || $project->repository_url)
                    <div class="project-actions">
                        @if($project->demo_url)<x-site.button :href="$project->demo_url" icon="arrow-up-right" external>{{ __('site.demo') }}</x-site.button>@endif
                        @if($project->repository_url)<x-site.button :href="$project->repository_url" variant="secondary" icon-start="code" external>{{ __('site.repository') }}</x-site.button>@endif
                    </div>
                @endif
            </div>
        </div>
    </header>
    <div class="site-container project-layout">
        <div class="project-main">
            @if($cover || $video || $gallery)
                <div class="project-media">
                    @if($cover)
                        <x-site.media-trigger :href="$cover" :title="$coverAlt">
                            <x-site.media-frame :src="$cover" :alt="$coverAlt" priority />
                        </x-site.media-trigger>
                    @endif
                    @if($video || $gallery)
                        <ul class="media-grid" aria-label="{{ __('site.gallery') }}">
                            @if($video)
                                @php($position++)
                                <li><x-site.media-trigger class="media-tile" type="video" :zoom="false" :href="$video['watch']" :embed="$video['embed']" :provider="$video['provider']" :poster="$cover" :title="$item->title.' — '.__('site.video')">
                                    @if($cover)<img src="{{ $cover }}" alt="" loading="lazy" decoding="async" width="640" height="400">@endif
                                    <span class="media-badge"><x-site.icon name="play" />{{ __('site.video') }}</span>
                                </x-site.media-trigger></li>
                            @endif
                            @foreach($gallery as $index => $image)
                                @php($position++)
                                @php($alt = $project->galleryAlt($index) ?: $item->title.' — '.__('site.image_number', ['number' => $position]))
                                @php($hiddenCount = count($gallery) + ($video ? 1 : 0) - 8)
                                <li @class(['is-extra' => ($loop->index + ($video ? 1 : 0)) >= 8])><x-site.media-trigger @class(['media-tile', 'is-extra' => ($loop->index + ($video ? 1 : 0)) >= 8]) :zoom="false" :href="asset('storage/'.$image)" :title="$alt">
                                    <img src="{{ asset('storage/'.$image) }}" alt="{{ $alt }}" loading="lazy" decoding="async" width="640" height="400">
                                    @if($hiddenCount > 0 && ($loop->index + ($video ? 1 : 0)) === 7)<span class="media-more" aria-hidden="true">+{{ $hiddenCount }}</span>@endif
                                </x-site.media-trigger></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            <x-site.toc :items="$doc['toc']" variant="details" />
            <div class="prose" data-media-scope>{!! $doc['html'] !!}</div>
            @if(($testimonials ?? collect())->isNotEmpty())
                <section class="project-testimonials" aria-labelledby="project-testimonials-title">
                    <h2 class="project-testimonials-title" id="project-testimonials-title">{{ __('site.project_testimonials_title') }}</h2>
                    <div class="testimonial-grid" data-count="{{ min(2, $testimonials->count()) }}">
                        @foreach($testimonials as $testimonial)
                            <x-site.testimonial-card :testimonial="$testimonial" :show-project-link="false" />
                        @endforeach
                    </div>
                </section>
            @endif
            <footer class="content-footer">
                <div class="content-footer-row">
                    @if($project->tags->isNotEmpty())
                        <ul class="tag-list" aria-label="{{ __('site.tags') }}">@foreach($project->tags as $tag)<li><x-site.chip :href="route('site.tag', [$locale, $tag->slug])">{{ $tag->label }}</x-site.chip></li>@endforeach</ul>
                    @else<span></span>@endif
                    <x-site.share />
                </div>
            </footer>
        </div>
        <aside class="project-aside" aria-label="{{ __('site.project_details') }}">
            <div class="sticky-aside">
                <section class="facts-card" aria-labelledby="project-details-title">
                    <h2 class="facts-card-title" id="project-details-title"><x-site.icon name="layers" />{{ __('site.project_details') }}</h2>
                    <dl class="facts">
                        @if($project->status)<div class="fact"><dt>{{ __('site.status') }}</dt><dd><x-site.badge :tone="$project->status->color" dot>{{ $project->status->label }}</x-site.badge></dd></div>@endif
                        @if($project->category)<div class="fact"><dt>{{ __('site.category_label') }}</dt><dd>{{ $project->category->label }}</dd></div>@endif
                        @if($date)<div class="fact"><dt>{{ __('site.published') }}</dt><dd><time datetime="{{ $date->toAtomString() }}">{{ $dateLabel }}</time></dd></div>@endif
                        @if($project->technologies)<div class="fact"><dt>{{ __('site.technologies') }}</dt><dd>@foreach($project->technologies as $technology)<span class="tech-chip">{{ $technology }}</span>@endforeach</dd></div>@endif
                        @if($members->isNotEmpty())
                            <div class="fact"><dt>{{ __('site.team') }}</dt><dd><ul class="member-list">
                                @foreach($members as $member)
                                    <li>@if(in_array((string) $member->id, $profiles, true))<a class="member" href="{{ route('site.author', [$locale, $member->id]) }}"><x-site.avatar :user="$member" />{{ $member->name }}</a>@else<span class="member"><x-site.avatar :user="$member" />{{ $member->name }}</span>@endif</li>
                                @endforeach
                            </ul></dd></div>
                        @endif
                    </dl>
                </section>
                @if($relatedProjects->isNotEmpty())
                    <section class="related" aria-labelledby="related-projects-title">
                        <p class="eyebrow">{{ __('site.keep_exploring') }}</p>
                        <h2 class="related-title" id="related-projects-title">{{ __('site.other_projects') }}</h2>
                        <ul class="related-list">
                            @foreach($relatedProjects as $related)
                                <li><a class="related-item" href="{{ route('site.show', [$locale, 'projects', $related->slug]) }}">
                                    <span class="related-thumb">@if($related->content->cover_image)<img src="{{ asset('storage/'.$related->content->cover_image) }}" alt="" width="144" height="90" loading="lazy" decoding="async">@else<x-site.icon name="layers" />@endif</span>
                                    <span class="related-text"><small>{{ $related->content->category?->label ?? __('site.projects') }}</small><strong>{{ $related->title }}</strong></span>
                                </a></li>
                            @endforeach
                        </ul>
                        <a class="text-link" href="{{ route('site.index', [$locale, 'projects']) }}">{{ __('site.all_projects') }}<x-site.icon name="arrow-right" /></a>
                    </section>
                @endif
            </div>
        </aside>
    </div>
</article>
