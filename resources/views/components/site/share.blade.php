@props(['url' => null])
<button type="button" {{ $attributes->class(['btn btn-secondary share']) }} data-copy="{{ $url ?? url()->current() }}" data-copied="{{ __('site.link_copied') }}" data-requires-js><x-site.icon name="link" /><span>{{ __('site.copy_link') }}</span></button>
