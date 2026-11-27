{{ __($isRegression ? 'error_logs.mail_heading_regressed' : 'error_logs.mail_heading_critical', ['code' => $errorLog->reference_code], $mailLocale) }}

{{ __('error_logs.mail_intro', ['name' => $recipient->name], $mailLocale) }}

- {{ __('error_logs.fields.reference_code', [], $mailLocale) }}: {{ $errorLog->reference_code }}
- {{ __('error_logs.fields.severity', [], $mailLocale) }}: {{ $severityLabel }}
- {{ __('error_logs.fields.source', [], $mailLocale) }}: {{ $sourceLabel }}
- {{ __('error_logs.fields.last_occurred_at', [], $mailLocale) }}: {{ $occurredAtDisplay }} ({{ $timezone }})
- {{ __('error_logs.fields.occurrence_count', [], $mailLocale) }}: x{{ $errorLog->occurrence_count }}
- {{ __('error_logs.fields.summary', [], $mailLocale) }}: {{ $errorLog->title }}
@if ($detailUrl)

{{ __('error_logs.open_detail', [], $mailLocale) }}: {{ $detailUrl }}
@endif

{{ __('error_logs.mail_security_note', [], $mailLocale) }}
