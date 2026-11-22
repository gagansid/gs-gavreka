@props(['id', 'name' => 'q', 'value' => '', 'placeholder' => '', 'invalid' => false, 'describedby' => null])
<div class="search-field" data-search-field>
    <x-site.icon name="search" />
    <input id="{{ $id }}" type="search" name="{{ $name }}" value="{{ $value }}" placeholder="{{ $placeholder }}" autocomplete="off" enterkeyhint="search" {{ $attributes }} @if($invalid) aria-invalid="true" @endif @if($describedby) aria-describedby="{{ $describedby }}" @endif>
    <button type="button" class="search-clear" data-search-clear data-requires-js aria-label="{{ __('site.clear_search') }}" title="{{ __('site.clear_search') }}" @if((string) $value === '') hidden @endif><x-site.icon name="close" /></button>
</div>
