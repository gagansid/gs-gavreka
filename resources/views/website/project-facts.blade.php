<section class="project-details" aria-labelledby="project-details-title">
    <div class="project-details-header"><h2 id="project-details-title"><x-site.icon name="layers" />{{ __('site.project_details') }}</h2>@if($item->content->status)<span class="badge">{{ $item->content->status->label }}</span>@endif</div>
    <dl class="project-facts">
        @if($item->content->technologies)
            <div class="project-fact"><dt>{{ __('site.technologies') }}</dt><dd>@foreach($item->content->technologies as $technology)<span class="technology-chip">{{ $technology }}</span>@endforeach</dd></div>
        @endif
        @if($item->content->demo_url || $item->content->repository_url)
            <div class="project-fact"><dt>{{ __('site.project_links') }}</dt><dd class="project-links">@if($item->content->demo_url)<a class="button" href="{{ $item->content->demo_url }}" rel="noopener noreferrer">{{ __('site.demo') }}<x-site.icon /></a>@endif @if($item->content->repository_url)<a class="text-link" href="{{ $item->content->repository_url }}" rel="noopener noreferrer">{{ __('site.repository') }}<x-site.icon /></a>@endif</dd></div>
        @endif
        @if($item->content->members->isNotEmpty())
            <div class="project-fact"><dt>{{ __('site.team') }}</dt><dd>@foreach($item->content->members as $member)@if(in_array((string) $member->id, $profiles ?? [], true))<a class="project-member" href="{{ route('site.author', [app()->getLocale(), $member->id]) }}"><span class="member-initial" aria-hidden="true">{{ Str::upper(Str::substr($member->name, 0, 1)) }}</span>{{ $member->name }}</a>@else<span class="project-member"><span class="member-initial" aria-hidden="true">{{ Str::upper(Str::substr($member->name, 0, 1)) }}</span>{{ $member->name }}</span>@endif @endforeach</dd></div>
        @endif
    </dl>
</section>
