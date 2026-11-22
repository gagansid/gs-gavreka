@extends('website.layout')
@section('title', \App\Support\Seo::title(__('site.contact')))
@section('content')
@php
    $locale = app()->getLocale();
    $email = $site->get('contact_email');
    $socials = collect(['github' => 'GitHub', 'linkedin' => 'LinkedIn', 'instagram' => 'Instagram'])->filter(fn ($label, $key) => filled($site->get('social_'.$key)));
    $formError = $errors->first('form') ?: $errors->first('form_token') ?: ($errors->has('website') ? __('site.contact_rejected') : null);
    $fields = ['name', 'email', 'subject', 'message'];
@endphp
<x-site.page-header :breadcrumbs="[[$site->get('site_name', 'Gavreka'), route('site.home', $locale)], [__('site.contact'), null]]" :eyebrow="__('site.cta_label')" :title="__('site.contact_heading')" :lead="__('site.contact_desc')" />
<section class="section section-tight">
    <div class="site-container contact-layout">
        <div class="contact-info">
            <h2 class="contact-info-title">{{ __('site.contact_methods') }}</h2>
            @if($email)
                <div class="contact-method">
                    <span class="contact-method-icon" aria-hidden="true"><x-site.icon name="mail" /></span>
                    <span class="contact-method-text"><small>{{ __('site.email') }}</small><a href="mailto:{{ $email }}">{{ $email }}</a></span>
                    <x-site.icon-button icon="copy" :label="__('site.copy_email')" data-copy="{{ $email }}" data-copied="{{ __('site.email_copied') }}" data-requires-js />
                </div>
            @endif
            @foreach($socials as $key => $label)
                <div class="contact-method">
                    <span class="contact-method-icon" aria-hidden="true"><x-site.icon :name="$key" /></span>
                    <span class="contact-method-text"><small>{{ $label }}</small><a href="{{ $site->get('social_'.$key) }}" rel="noopener noreferrer">{{ preg_replace('~^https?://(www\.)?~', '', rtrim($site->get('social_'.$key), '/')) }}</a></span>
                </div>
            @endforeach
            @if(! $email && $socials->isEmpty())<p class="contact-note">{{ __('site.contact_methods_empty') }}</p>@endif
        </div>
        <div class="form-card" id="contact-form">
            @if(session('success'))
                <div class="success-panel" role="status" tabindex="-1" data-autofocus>
                    <span class="success-icon" aria-hidden="true"><x-site.icon name="check-circle" /></span>
                    <h2>{{ __('site.sent_title') }}</h2>
                    <p>{{ session('success') }}</p>
                    <x-site.button :href="route('site.contact', $locale)" variant="secondary" icon-start="message">{{ __('site.send_another') }}</x-site.button>
                </div>
            @else
                <h2 class="form-card-title">{{ __('site.contact_form_title') }}</h2>
                <p class="form-desc">{{ __('site.contact_form_desc') }}</p>
                <p class="required-note">{{ __('site.required_fields') }}</p>
                @if($formError)<x-site.alert tone="error">{{ $formError }}</x-site.alert>@endif
                <form method="post" action="{{ route('site.contact.send', $locale) }}" novalidate data-validate>
                    @csrf
                    <input type="hidden" name="form_token" value="{{ app(\App\Services\ContactProtection::class)->token(request()) }}">
                    <div class="error-summary" data-error-summary tabindex="-1" @if(collect($fields)->contains(fn ($field) => $errors->has($field))) role="alert" @else hidden @endif>
                        <p class="error-summary-title"><x-site.icon name="alert-circle" />{{ __('site.error_summary') }}</p>
                        <ul data-error-list>@foreach($fields as $field)@if($errors->has($field))<li><a href="#{{ $field }}">{{ $errors->first($field) }}</a></li>@endif @endforeach</ul>
                    </div>
                    <div class="form-grid">
                        <x-site.field name="name" :label="__('site.name')" autocomplete="name" maxlength="150" />
                        <x-site.field name="email" type="email" :label="__('site.email')" autocomplete="email" inputmode="email" maxlength="254" rules="required|email" />
                        <x-site.field name="subject" :label="__('site.subject')" maxlength="200" wide />
                        <x-site.field name="message" :label="__('site.message')" multiline minlength="10" maxlength="10000" counter="10000" rules="required|min|links" wide />
                    </div>
                    <div class="honeypot" aria-hidden="true" inert><label>{{ __('site.honeypot_label') }}<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    @if(app(\App\Services\Turnstile::class)->enabled('contact'))
                        <x-turnstile surface="contact" />
                        @error('cf-turnstile-response')<p class="field-error" role="alert"><x-site.icon name="alert-circle" /><span>{{ $message }}</span></p>@enderror
                    @endif
                    <div class="form-actions">
                        <x-site.button type="submit" icon="arrow-right" data-submit data-busy-label="{{ __('site.sending') }}">{{ __('site.send') }}</x-site.button>
                    </div>
                    <p class="form-privacy">{{ __('site.contact_privacy') }} <a href="{{ route('site.page', [$locale, 'privacy']) }}">{{ __('site.privacy') }}</a></p>
                </form>
            @endif
        </div>
    </div>
</section>
@endsection
