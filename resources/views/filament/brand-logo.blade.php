@php($logo=app(\App\Services\SiteSettings::class)->get('logo'))
@if($logo)<img src="{{ asset('storage/'.$logo) }}" alt="Gavreka" style="height:32px;width:auto;max-width:190px;object-fit:contain">@else
<div class="gavreka-brand"><img src="{{ asset('brand/mark.svg') }}" width="30" height="30" alt=""><span class="brand-word">Gavreka<span class="brand-dot">.</span></span></div>
@endif
