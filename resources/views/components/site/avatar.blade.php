{{-- Decorative avatar: the name is always shown next to it. Sizes: sm 28px, md 40px, xl 96px. --}}
@props(['user' => null, 'name' => null, 'size' => 'sm'])
@php($name = $name ?? ($user?->name ?? ''))
@php($initials = collect(preg_split('/\s+/u', trim($name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->join(''))
<span {{ $attributes->class(['avatar', 'avatar-'.$size]) }} aria-hidden="true">@if($user?->avatar)<img src="{{ asset('storage/'.$user->avatar) }}" alt="" loading="lazy" decoding="async">@else{{ $initials ?: '•' }}@endif</span>
