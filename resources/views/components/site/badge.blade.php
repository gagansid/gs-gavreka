{{-- Non-interactive label. Tones follow master status colours (gray, primary, info, success, warning, danger). --}}
@props(['tone' => null, 'dot' => false, 'icon' => null])
@php($tone = match ($tone) { 'primary', 'info', 'brand' => 'brand', 'success' => 'success', 'warning' => 'warning', 'danger' => 'danger', default => null })
<span {{ $attributes->class(['badge', 'badge-'.$tone => (bool) $tone, 'badge-dot' => $dot]) }}>@if($icon)<x-site.icon :name="$icon" />@endif{{ $slot }}</span>
