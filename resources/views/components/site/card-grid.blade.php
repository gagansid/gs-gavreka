{{-- Columns follow the number of items (1 = horizontal feature card, 2 = two columns, 3+ = three columns). --}}
@props(['items', 'kind', 'showType' => false, 'term' => null, 'horizontalSingle' => true])
@php($list = $items instanceof \Illuminate\Contracts\Pagination\Paginator ? $items->getCollection() : collect($items))
@php($count = $list->count())
<div {{ $attributes->class(['card-grid']) }} data-count="{{ min($count, 3) }}">
    @foreach($list as $entry)
        <x-site.card :item="$entry" :kind="$kind" :show-type="$showType" :term="$term" :horizontal="$horizontalSingle && $count === 1" />
    @endforeach
</div>
