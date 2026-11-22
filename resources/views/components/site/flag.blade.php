@props(['locale'])
<svg class="country-flag" viewBox="0 0 30 20" aria-hidden="true" focusable="false">
@if($locale === 'id')
<path fill="#fff" d="M0 0h30v20H0z"/><path fill="#d82432" d="M0 0h30v10H0z"/>
@else
<path fill="#234177" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="5" d="m0 0 30 20M30 0 0 20"/><path stroke="#ce3045" stroke-width="2" d="m0 0 30 20M30 0 0 20"/><path stroke="#fff" stroke-width="7" d="M15 0v20M0 10h30"/><path stroke="#ce3045" stroke-width="4" d="M15 0v20M0 10h30"/>
@endif
</svg>
