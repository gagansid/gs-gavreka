@php($sidebar=\App\Filament\Shared\Theme::hex('sidebar_color','#1b2a55'))
<style>:root{--sidebar-bg:{{ $sidebar }};--sidebar-text:{{ \App\Filament\Shared\Theme::text($sidebar) }};--sidebar-accent:{{ \App\Filament\Shared\Theme::hex('accent_color','#a5b4fc') }};}</style>
