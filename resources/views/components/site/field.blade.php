{{--
    Form field without native constraint validation: requirements live in data-rules and the messages use the same
    translation keys as the server (validation.*), so client and server errors read identically in each language.
--}}
@props(['name', 'label', 'type' => 'text', 'multiline' => false, 'autocomplete' => 'off', 'inputmode' => null, 'minlength' => null, 'maxlength' => null, 'rules' => 'required', 'hint' => null, 'counter' => null, 'wide' => false])
@php
    $error = $errors->first($name);
    $attribute = \Illuminate\Support\Str::lower($label);
    $messages = array_filter([
        'required' => __('validation.required', ['attribute' => $attribute]),
        'email' => str_contains($rules, 'email') ? __('validation.email', ['attribute' => $attribute]) : null,
        'min' => $minlength ? __('validation.min.string', ['attribute' => $attribute, 'min' => $minlength]) : null,
        'max' => $maxlength ? __('validation.max.string', ['attribute' => $attribute, 'max' => $maxlength]) : null,
        'links' => str_contains($rules, 'links') ? __('site.contact_links') : null,
    ]);
    $describedBy = trim(($hint ? $name.'-hint ' : '').$name.'-error'.($counter ? ' '.$name.'-counter' : ''));
    $common = ['id' => $name, 'name' => $name, 'aria-describedby' => $describedBy, 'data-rules' => $rules];
@endphp
<div {{ $attributes->class(['field', 'field-wide' => $wide]) }} data-field>
    <label class="field-label" for="{{ $name }}">{{ $label }}</label>
    @if($hint)<p class="field-hint" id="{{ $name }}-hint">{{ $hint }}</p>@endif
    @if($multiline)
        <textarea rows="5" @foreach($common as $key => $value) {{ $key }}="{{ $value }}" @endforeach @if(str_contains($rules, 'required')) aria-required="true" @endif @if($maxlength) maxlength="{{ $maxlength }}" data-max="{{ $maxlength }}" @endif @if($minlength) data-min="{{ $minlength }}" @endif @foreach($messages as $rule => $message) data-msg-{{ $rule }}="{{ $message }}" @endforeach @if($error) aria-invalid="true" @endif>{{ old($name) }}</textarea>
    @else
        <input type="{{ $type }}" autocomplete="{{ $autocomplete }}" value="{{ old($name) }}" @foreach($common as $key => $value) {{ $key }}="{{ $value }}" @endforeach @if($inputmode) inputmode="{{ $inputmode }}" @endif @if(str_contains($rules, 'required')) aria-required="true" @endif @if($maxlength) maxlength="{{ $maxlength }}" data-max="{{ $maxlength }}" @endif @if($minlength) data-min="{{ $minlength }}" @endif @foreach($messages as $rule => $message) data-msg-{{ $rule }}="{{ $message }}" @endforeach @if($error) aria-invalid="true" @endif>
    @endif
    <p class="field-error" id="{{ $name }}-error" data-field-error @if(! $error) hidden @endif><x-site.icon name="alert-circle" /><span>{{ $error }}</span></p>
    @if($counter)<p class="field-counter" id="{{ $name }}-counter" data-counter data-max="{{ $counter }}">{{ mb_strlen((string) old($name)) }} / {{ number_format($counter, 0, ',', '.') }}</p>@endif
</div>
