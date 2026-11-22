@props(['tone' => 'info', 'title' => null])
@php($icon = ['success' => 'check-circle', 'error' => 'alert-circle', 'warning' => 'alert-circle'][$tone] ?? 'info')
<div {{ $attributes->class(['alert', 'alert-'.$tone]) }} role="{{ $tone === 'error' ? 'alert' : 'status' }}">
    <x-site.icon :name="$icon" />
    <div>@if($title)<p class="alert-title">{{ $title }}</p>@endif<p>{{ $slot }}</p></div>
</div>
