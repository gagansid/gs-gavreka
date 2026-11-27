@props([
    'percent' => 0,
    'tone' => 'primary',
    'step' => null,
    'items' => null,
    'animated' => false,
    'size' => 'md',
])

@php
    $pct = max(0, min(100, (int) $percent));
    $safeTone = \App\Filament\Shared\Badge::tone($tone);
    $sizeClass = in_array($size, ['sm', 'md', 'lg'], true) ? 'gv-progress-'.$size : 'gv-progress-md';
@endphp

<div {{ $attributes->class(['gv-progress', $sizeClass]) }}>
    <div class="gv-progress-top">
        <div
            class="gv-progress-track"
            role="progressbar"
            aria-valuenow="{{ $pct }}"
            aria-valuemin="0"
            aria-valuemax="100"
            @if ($step) aria-label="{{ $step }}" @endif
        >
            <div
                @class(['gv-progress-fill', 'gv-progress-tone-'.$safeTone, 'gv-progress-animated' => $animated && $pct < 100])
                style="width: {{ $pct }}%"
            ></div>
        </div>
        <span class="gv-progress-pct">{{ $pct }}%</span>
    </div>
    @if (filled($step) || filled($items))
        <div class="gv-progress-meta">
            @if (filled($step))
                <span class="gv-progress-step" title="{{ $step }}">{{ $step }}</span>
            @endif
            @if (filled($items))
                <span class="gv-progress-items">{{ $items }}</span>
            @endif
        </div>
    @endif
</div>
