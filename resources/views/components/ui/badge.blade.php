@props(['label' => null, 'tone' => 'gray', 'icon' => null])
<span {{ $attributes->class(['gv-badge', 'gv-badge-'.\App\Filament\Shared\Badge::tone($tone)]) }}>
    @if($icon)<x-filament::icon :icon="$icon" />@endif
    {{ $label ?? $slot }}
</span>