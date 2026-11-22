@props(['icon' => 'layers', 'title', 'description' => null, 'heading' => 'h2'])
<div {{ $attributes->class(['empty-state']) }}>
    <span class="empty-icon" aria-hidden="true"><x-site.icon :name="$icon" /></span>
    <{{ $heading }}>{{ $title }}</{{ $heading }}>
    @if($description)<p>{{ $description }}</p>@endif
    @if($slot->isNotEmpty())<div class="empty-actions">{{ $slot }}</div>@endif
</div>
