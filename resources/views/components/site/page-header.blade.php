@props(['breadcrumbs' => [], 'eyebrow' => null, 'title', 'lead' => null, 'titleDot' => false])
<header {{ $attributes->class(['page-header']) }}>
    <div class="site-container">
        <div class="page-header-inner">
            <x-site.breadcrumbs :items="$breadcrumbs" />
            @if($eyebrow)<p class="eyebrow">{{ $eyebrow }}</p>@endif
            <h1>{{ $title }}@if($titleDot)<span class="title-dot" aria-hidden="true">.</span>@endif</h1>
            @if($lead)<p class="lead">{{ $lead }}</p>@endif
            @if($slot->isNotEmpty())<div class="page-header-extra">{{ $slot }}</div>@endif
        </div>
    </div>
</header>
