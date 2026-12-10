@php
    $logo = \App\Support\Brand::logoPath();
    $brandName = \App\Support\Brand::name();
@endphp
@if($logo)<img src="{{ asset('storage/'.$logo) }}" alt="{{ $brandName }}" style="height:32px;width:auto;max-width:190px;object-fit:contain">@elseif(\App\Support\Brand::isDefaultIdentity($brandName))
<div class="gavreka-brand"><img src="{{ asset('brand/mark.svg') }}" width="30" height="30" alt=""><span class="brand-word">{{ $brandName }}<span class="brand-dot">.</span></span></div>
@else
<div class="gavreka-brand"><span class="brand-word">{{ $brandName }}<span class="brand-dot">.</span></span></div>
@endif
