@php
    $sidebar=\App\Filament\Shared\Theme::hex('sidebar_color','#2d4282');
    $primary=\App\Filament\Shared\Theme::hex('primary_color','#2d4282');
    $text=\App\Filament\Shared\Theme::text($sidebar);
@endphp
<style>:root:not(.dark){--sidebar-bg:{{ $sidebar }};--sidebar-text:{{ $text === '#ffffff' ? '#b8c0d4' : $text }};--sidebar-text-hover:{{ $text }};--sidebar-accent:{{ \App\Filament\Shared\Theme::hex('accent_color','#b8c0d4') }};--primary:{{ $primary }};--primary-btn:{{ $primary }};--primary-btn-hover:color-mix(in srgb, {{ $primary }} 85%, black);--primary-lt:color-mix(in srgb, {{ $primary }} 7%, transparent);--field-focus-ring:color-mix(in srgb, {{ $primary }} 14%, transparent);}</style>
