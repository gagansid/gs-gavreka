@props(['name' => 'arrow-up-right'])
<svg {{ $attributes->class(['site-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('arrow-right')<path d="M4 12h16m-6-6 6 6-6 6" />@break
        @case('arrow-left')<path d="M20 12H4m6-6-6 6 6 6" />@break
        @case('arrow-up')<path d="M12 20V4m-6 6 6-6 6 6" />@break
        @case('chevron-left')<path d="m15 18-6-6 6-6" />@break
        @case('chevron-right')<path d="m9 18 6-6-6-6" />@break
        @case('chevron-down')<path d="m6 9 6 6 6-6" />@break
        @case('chevron-up')<path d="m18 15-6-6-6 6" />@break
        @case('menu')<path d="M4 7h16M4 12h16M4 17h16" />@break
        @case('close')<path d="m6 6 12 12M6 18 18 6" />@break
        @case('search')<circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 4 4" />@break
        @case('layers')<path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5" />@break
        @case('book')<path d="M12 5v15m0-15C9 3 5 3 2 4v15c3-1 7-1 10 1 3-2 7-2 10-1V4c-3-1-7-1-10 1Z" />@break
        @case('message')<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l-2 2V11.5A8.5 8.5 0 0 1 10.5 3h2a8.5 8.5 0 0 1 8.5 8.5Z" /><path d="M7 9h9M7 13h6" />@break
        @case('mail')<rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" />@break
        @case('globe')<circle cx="12" cy="12" r="9" /><ellipse cx="12" cy="12" rx="4" ry="9" /><path d="M3 12h18" />@break
        @case('check')<path d="m5 12 4 4L19 6" />@break
        @case('play')<path d="M8 5.5v13l11-6.5-11-6.5Z" />@break
        @case('zoom-in')<circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 4 4M10.5 8v5M8 10.5h5" />@break
        @case('zoom-out')<circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 4 4M8 10.5h5" />@break
        @case('maximize')<path d="M14 4h6v6M10 20H4v-6M20 4l-7 7M4 20l7-7" />@break
        @case('alert-circle')<circle cx="12" cy="12" r="9" /><path d="M12 7.5v5.5M12 16.25v.01" />@break
        @case('check-circle')<circle cx="12" cy="12" r="9" /><path d="m8 12.5 2.75 2.75L16.5 9.5" />@break
        @case('info')<circle cx="12" cy="12" r="9" /><path d="M12 11v5.5M12 7.75v.01" />@break
        @case('eye')<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="3" />@break
        @case('link')<path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1" /><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1" />@break
        @case('copy')<rect x="8" y="8" width="12" height="12" rx="2" /><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2" />@break
        @case('clock')<circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />@break
        @case('calendar')<rect x="3" y="5" width="18" height="16" rx="2" /><path d="M8 3v4M16 3v4M3 10h18" />@break
        @case('user')<circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" />@break
        @case('users')<circle cx="9" cy="8" r="3.5" /><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5" />@break
        @case('tag')<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9Z" /><circle cx="7.5" cy="7.5" r="1.5" />@break
        @case('rss')<path d="M5 11a8 8 0 0 1 8 8M5 5a14 14 0 0 1 14 14" /><circle cx="6" cy="18" r="1" />@break
        @case('filter')<path d="M4 5h16l-6 7v6l-4 2v-8L4 5Z" />@break
        @case('x-circle')<circle cx="12" cy="12" r="9" /><path d="m9 9 6 6M15 9l-6 6" />@break
        @case('image')<rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="m21 16-5-5-9 9" />@break
        @case('code')<path d="m8 7-5 5 5 5M16 7l5 5-5 5" />@break
        @case('github')<path d="M9 19c-4 1.5-4-2-6-2.5m12 5v-3.5a3 3 0 0 0-.8-2.3c2.7-.3 5.5-1.3 5.5-6a4.6 4.6 0 0 0-1.3-3.2 4.3 4.3 0 0 0-.1-3.2s-1-.3-3.4 1.3a11.7 11.7 0 0 0-6 0C6.5 2.5 5.5 2.8 5.5 2.8a4.3 4.3 0 0 0-.1 3.2A4.6 4.6 0 0 0 4 9.2c0 4.6 2.8 5.7 5.5 6a3 3 0 0 0-.8 2.3V22" />@break
        @case('linkedin')<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-4 0v7h-4v-7a6 6 0 0 1 6-6Z" /><rect x="2" y="9" width="4" height="12" /><circle cx="4" cy="4" r="2" />@break
        @case('instagram')<rect x="2.5" y="2.5" width="19" height="19" rx="5" /><circle cx="12" cy="12" r="4" /><path d="M17.5 6.5h.01" />@break
        @case('star')<path d="m12 3 2.8 5.67 6.26.91-4.53 4.41 1.07 6.24L12 17.27 6.4 20.23l1.07-6.24L2.94 9.58l6.26-.91L12 3Z" />@break
        @default<path d="M7 17 17 7M8 7h9v9" />
    @endswitch
</svg>
