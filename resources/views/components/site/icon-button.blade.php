@props(['href' => null, 'label', 'icon', 'tone' => null, 'round' => false, 'type' => 'button'])
@php($classes = ['btn-icon', 'is-'.$tone => (bool) $tone, 'is-round' => $round])
@if($href)
<a href="{{ $href }}" aria-label="{{ $label }}" title="{{ $label }}" {{ $attributes->class($classes) }}><x-site.icon :name="$icon" /></a>
@else
<button type="{{ $type }}" aria-label="{{ $label }}" title="{{ $label }}" {{ $attributes->class($classes) }}><x-site.icon :name="$icon" /></button>
@endif
