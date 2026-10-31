<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
@php
$options=$getOptions();$groups=[];
foreach($options as $id=>$name) {$module=explode('.',$name)[0];$groups[$module][]=['id'=>(string)$id,'name'=>$name];}
$disabled=$isDisabled();
@endphp
<div class="gv-permissions" x-data="{ state:$wire.entangle(@js($getStatePath())), search:'', groups:@js($groups), disabled:@js($disabled), ids(){return Object.values(this.groups).flat().map(x=>x.id)}, has(ids){return ids.length>0 && ids.every(id=>(this.state||[]).includes(id))}, partial(ids){return !this.has(ids)&&ids.some(id=>(this.state||[]).includes(id))}, toggle(ids,on){if(this.disabled)return;this.state=on?[...new Set([...(this.state||[]),...ids])]:(this.state||[]).filter(id=>!ids.includes(id))} }">
<div class="gv-permission-toolbar"><input type="search" class="fi-input gv-search" x-model.debounce.200ms="search" placeholder="{{ __('ui.search') }}" aria-label="{{ __('ui.search') }}"><label><input type="checkbox" class="fi-checkbox-input" :disabled="disabled" :checked="has(ids())" x-effect="$el.indeterminate=partial(ids())" @change="toggle(ids(),$event.target.checked)"> {{ __('ui.select_all') }}</label></div>
@foreach($groups as $module=>$items)
<section class="gv-permission-group" x-show="@js($module).includes(search.toLowerCase()) || groups[@js($module)].some(x=>x.name.toLowerCase().includes(search.toLowerCase()))">
<header><strong>{{ __('modules.'.$module) }}</strong><label><input type="checkbox" class="fi-checkbox-input" :disabled="disabled" :checked="has(groups[@js($module)].map(x=>x.id))" x-effect="$el.indeterminate=partial(groups[@js($module)].map(x=>x.id))" @change="toggle(groups[@js($module)].map(x=>x.id),$event.target.checked)"> {{ __('ui.select_all') }}</label></header>
<div class="gv-permission-options">@foreach($items as $item)<label x-show="@js($module).includes(search.toLowerCase()) || @js($item['name']).toLowerCase().includes(search.toLowerCase())"><input class="fi-checkbox-input" type="checkbox" value="{{ $item['id'] }}" x-model="state" :disabled="disabled"> <span>{{ __('permissions.'.substr($item['name'],strlen($module)+1)) }}</span></label>@endforeach</div>
</section>@endforeach
</div>
</x-dynamic-component>
