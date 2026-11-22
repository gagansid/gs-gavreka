@props(['name' => 'arrow-up-right'])
<svg {{ $attributes->class(['site-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('arrow-right')<path d="M4 12h16m-6-6 6 6-6 6" />@break
        @case('arrow-left')<path d="M20 12H4m6-6-6 6 6 6" />@break
        @case('menu')<path d="M4 7h16M4 12h16M4 17h16" />@break
        @case('close')<path d="m6 6 12 12M6 18 18 6" />@break
        @case('search')<circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 4 4" />@break
        @case('layers')<path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5" />@break
        @case('book')<path d="M12 5v15m0-15C9 3 5 3 2 4v15c3-1 7-1 10 1 3-2 7-2 10-1V4c-3-1-7-1-10 1Z" />@break
        @case('message')<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l-2 2V11.5A8.5 8.5 0 0 1 10.5 3h2a8.5 8.5 0 0 1 8.5 8.5Z" /><path d="M7 9h9M7 13h6" />@break
        @case('mail')<rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" />@break
        @case('globe')<circle cx="12" cy="12" r="9" /><ellipse cx="12" cy="12" rx="4" ry="9" /><path d="M3 12h18" />@break
        @case('check')<path d="m5 12 4 4L19 6" />@break
        @default<path d="M6 18 18 6M6 6h12v12" />
    @endswitch
</svg>
