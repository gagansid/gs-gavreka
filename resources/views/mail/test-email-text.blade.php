{{ $brand }} — {{ __('security.mail_test_heading', [], $mailLocale) }}

{{ __('security.mail_test_intro', ['brand' => $brand], $mailLocale) }}

{{ __('security.mail_test_meta_recipient', [], $mailLocale) }}: {{ $recipient->email }}
{{ __('security.mail_test_meta_sender', [], $mailLocale) }}: {{ $senderDisplay }}
{{ __('security.mail_test_meta_host', [], $mailLocale) }}: {{ $smtpSummary }}
{{ __('security.mail_test_meta_time', [], $mailLocale) }}: {{ $sentAt }} ({{ $timezone }})

—
{{ $brand }} ({{ $siteUrl }})
