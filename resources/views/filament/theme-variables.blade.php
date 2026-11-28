@php
    $sidebar = \App\Filament\Shared\Theme::hex('sidebar_color', '#2d4282');
    $primary = \App\Filament\Shared\Theme::hex('primary_color', '#2d4282');
    $text = \App\Filament\Shared\Theme::text($sidebar);
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<style @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
:root:not(.dark){--sidebar-bg:{{ $sidebar }};--sidebar-text:{{ $text === '#ffffff' ? '#b8c0d4' : $text }};--sidebar-text-hover:{{ $text }};--sidebar-accent:{{ \App\Filament\Shared\Theme::hex('accent_color', '#b8c0d4') }};--primary:{{ $primary }};--primary-btn:{{ $primary }};--primary-btn-hover:color-mix(in srgb, {{ $primary }} 85%, black);--primary-lt:color-mix(in srgb, {{ $primary }} 7%, transparent);--field-focus-ring:color-mix(in srgb, {{ $primary }} 14%, transparent);}
html.fi,body.fi-body{background-color:#f5f7fb;}
html.fi.dark,html.fi.dark body.fi-body{background-color:#0b1120;}
.fi-body.fi-body-has-sidebar-collapsible-on-desktop .fi-main-ctn,
.fi-body.fi-body-has-sidebar-fully-collapsible-on-desktop .fi-main-ctn{display:flex;opacity:1;transition:none;}
@media(min-width:64rem){
    html.fi:not(.gv-sidebar-collapsed) #fi-main-sidebar[x-cloak]{display:flex!important;width:var(--sidebar-width,252px);transform:none!important;background:var(--sidebar-bg,#2d4282);}
}
</style>
<script @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
(function(){try{if(localStorage.getItem('filament:sidebar:desktop_open')==='false'){document.documentElement.classList.add('gv-sidebar-collapsed');}var w=Number(localStorage.getItem('gavreka.sidebar.width'));if(w>=200&&window.innerWidth>=1024){document.documentElement.style.setProperty('--sidebar-width',Math.min(w,Math.floor(window.innerWidth*0.25))+'px');}}catch(e){}})();
</script>
