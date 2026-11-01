{{--
    Gavreka filter panel (docs/ADMIN-UI-STANDARD.md § Filter): a collapsible card between the table
    toolbar and the rows. Filters are deferred; the footer always reads "Atur ulang · Terapkan filter".
--}}
@props([
    'applyAction',
    'form',
    'headingTag' => 'h3',
    'resetAction' => null,
    'resetActionPosition' => null,
])

@php
    use Filament\Tables\Enums\FiltersResetActionPosition;

    $resetActionPosition ??= FiltersResetActionPosition::Header;
    $isCollapsible = $attributes->has('x-show');
    $hasFooterReset = ($resetActionPosition === FiltersResetActionPosition::Footer) && $resetAction?->isVisible();
@endphp

<div
    @if ($isCollapsible)
        x-collapse.duration.200ms
    @endif
    {{ $attributes->class(['fi-ta-filters', 'gs-ta-filters-collapsible' => $isCollapsible]) }}
>
    <div class="fi-ta-filters-inner">
        <div class="fi-ta-filters-header">
            <{{ $headingTag }} class="fi-ta-filters-heading">
                {{ __('filament-tables::table.filters.heading') }}
            </{{ $headingTag }}>

            @if (($resetActionPosition === FiltersResetActionPosition::Header) && $resetAction?->isVisible())
                <div>{{ $resetAction->defaultView($resetAction::LINK_VIEW) }}</div>
            @endif
        </div>

        {{ $form }}

        @if ($applyAction->isVisible() || $hasFooterReset)
            <div class="fi-ta-filters-actions-ctn">
                @if ($hasFooterReset)
                    {{ $resetAction }}
                @endif

                @if ($applyAction->isVisible())
                    {{ $applyAction }}
                @endif
            </div>
        @endif
    </div>
</div>
