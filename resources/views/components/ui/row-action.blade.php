@props([
    'icon',
    'label',
    'tone' => 'gray',
    'href' => null,
    'target' => null,
])

@php
    $resolvedTone = in_array($tone, ['primary', 'info', 'success', 'warning', 'danger', 'gray'], true) ? $tone : 'gray';
@endphp

@if ($href)
    <a
        href="{{ $href }}"
        @if ($target) target="{{ $target }}" rel="noopener noreferrer" @endif
        aria-label="{{ $label }}"
        x-tooltip="{ content: @js($label), theme: $store.theme }"
        {{ $attributes->class(['gv-row-action', 'gv-tone-'.$resolvedTone]) }}
    >
        <x-filament::icon :icon="$icon" class="fi-icon" />
    </a>
@else
    <button
        type="button"
        aria-label="{{ $label }}"
        x-tooltip="{ content: @js($label), theme: $store.theme }"
        {{ $attributes->class(['gv-row-action', 'gv-tone-'.$resolvedTone]) }}
    >
        <x-filament::icon :icon="$icon" class="fi-icon" />
    </button>
@endif
