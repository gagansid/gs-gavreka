{{ $brand }} — {{ $headingLine }}

{{ __('client.mail_event_greeting', ['name' => $recipientName], $mailLocale) }},

{{ $bodyText }}
@if ($meta !== [])

@foreach ($meta as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
@endif
@if (filled($ctaUrl) && filled($ctaLabel))

{{ $ctaLabel }}:
{{ $ctaUrl }}
@endif

—
{{ $brand }} ({{ $siteUrl }})
