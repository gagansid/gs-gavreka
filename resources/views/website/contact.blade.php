@extends('website.layout')
@section('title', \App\Support\Seo::title(__('site.contact')))
@section('content')
<section class="site-container section contact-grid">
    <div>
        <p class="eyebrow"><span class="eyebrow-line"></span>{{ __('site.cta_label') }}</p>
        <h1 class="page-title">{{ __('site.contact_heading') }}</h1>
        <p class="section-desc">{{ __('site.contact_desc') }}</p>
        @if($site->get('contact_email'))<a class="text-link contact-email" href="mailto:{{ $site->get('contact_email') }}"><x-site.icon name="mail" />{{ $site->get('contact_email') }}</a>@endif
    </div>
    <form class="contact-form" method="post" action="{{ route('site.contact.send', app()->getLocale()) }}">
        @csrf
        <input type="hidden" name="form_token" value="{{ app(\App\Services\ContactProtection::class)->token(request()) }}">
        <h2>{{ __('site.contact_form_title') }}</h2>
        <p class="form-description">{{ __('site.contact_form_desc') }}</p>
        <p class="required-note">{{ __('site.required_fields') }}</p>
        @if(session('success'))<p class="notice" role="status">{{ session('success') }}</p>@endif
        @if($errors->has('form') || $errors->has('form_token') || $errors->has('website'))
            <p class="notice notice-error" role="alert">{{ $errors->first('form') ?: ($errors->first('form_token') ?: __('site.contact_rejected')) }}</p>
        @endif
        <div class="form-fields">
        @foreach(['name', 'email', 'subject', 'message'] as $field)
            <div @class(['form-field', 'form-field-wide' => in_array($field, ['subject', 'message'])])>
                <label for="{{ $field }}">{{ __('site.'.$field) }}</label>
                @if($field === 'message')
                    <textarea id="{{ $field }}" name="{{ $field }}" required minlength="10" maxlength="10000" rows="4" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>{{ old($field) }}</textarea>
                @else
                    <input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" autocomplete="{{ match($field) { 'name' => 'name', 'email' => 'email', default => 'off' } }}" value="{{ old($field) }}" required maxlength="{{ $field === 'subject' ? 200 : ($field === 'email' ? 254 : 150) }}" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                @endif
                @error($field)<small class="field-error" id="{{ $field }}-error">{{ $message }}</small>@enderror
            </div>
        @endforeach
        </div>
        <div class="honeypot" aria-hidden="true" inert><label>{{ __('site.honeypot_label') }}<input name="website" tabindex="-1" autocomplete="off"></label></div>
        @if(app(\App\Services\Turnstile::class)->enabled('contact'))
            <x-turnstile surface="contact" />
            @error('cf-turnstile-response')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        @endif
        <button class="button" type="submit">{{ __('site.send') }}<x-site.icon name="arrow-right" /></button>
        <p class="form-privacy">{{ __('site.contact_privacy') }} <a href="{{ route('site.page', [app()->getLocale(), 'privacy']) }}">{{ __('site.privacy') }}</a></p>
    </form>
</section>
@endsection
