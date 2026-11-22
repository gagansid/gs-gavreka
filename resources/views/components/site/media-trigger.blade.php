{{-- Opens the media viewer. Without JavaScript it is a plain link to the original file. --}}
@props(['href', 'type' => 'image', 'title' => '', 'embed' => null, 'poster' => null, 'provider' => null, 'group' => 'content', 'zoom' => true])
<a href="{{ $href }}" {{ $attributes->class(['media-trigger' => $zoom]) }} data-media-trigger data-media-type="{{ $type }}" data-media-src="{{ $type === 'video' ? $embed : $href }}" data-media-group="{{ $group }}" data-media-title="{{ $title }}" @if($poster) data-media-poster="{{ $poster }}" @endif @if($provider) data-media-provider="{{ $provider }}" @endif aria-haspopup="dialog" aria-label="{{ ($type === 'video' ? __('site.play_video') : __('site.open_image')).($title !== '' ? ': '.$title : '') }}">
    {{ $slot }}
    @if($zoom)<span class="media-zoom" aria-hidden="true"><x-site.icon :name="$type === 'video' ? 'play' : 'zoom-in'" /></span>@endif
</a>
