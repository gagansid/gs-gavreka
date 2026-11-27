@extends('mail.layout', [
    'locale' => $mailLocale,
    'brand' => $brand,
    'siteUrl' => $siteUrl,
    'contactEmail' => $contactEmail,
    'eyebrow' => __('error_logs.mail_eyebrow', ['severity' => $severityLabel], $mailLocale),
    'heading' => __($isRegression ? 'error_logs.mail_heading_regressed' : 'error_logs.mail_heading_critical', ['code' => $errorLog->reference_code], $mailLocale),
])

@section('content')
    <p style="margin:0 0 16px;color:#334155;font-size:15px;line-height:1.6;">
        {{ __('error_logs.mail_intro', ['name' => $recipient->name], $mailLocale) }}
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 20px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;">
        <tr>
            <td style="padding:14px 16px;font-size:14px;color:#1e293b;line-height:1.65;">
                <div><strong>{{ __('error_logs.fields.reference_code', [], $mailLocale) }}:</strong> {{ $errorLog->reference_code }}</div>
                <div><strong>{{ __('error_logs.fields.severity', [], $mailLocale) }}:</strong> {{ $severityLabel }}</div>
                <div><strong>{{ __('error_logs.fields.source', [], $mailLocale) }}:</strong> {{ $sourceLabel }}</div>
                <div><strong>{{ __('error_logs.fields.last_occurred_at', [], $mailLocale) }}:</strong> {{ $occurredAtDisplay }} ({{ $timezone }})</div>
                <div><strong>{{ __('error_logs.fields.occurrence_count', [], $mailLocale) }}:</strong> &times;{{ $errorLog->occurrence_count }}</div>
                <div style="margin-top:8px;"><strong>{{ __('error_logs.fields.summary', [], $mailLocale) }}:</strong><br>{{ $errorLog->title }}</div>
            </td>
        </tr>
    </table>

    @if ($detailUrl)
        <p style="margin:0 0 16px;">
            <a href="{{ $detailUrl }}" style="display:inline-block;padding:10px 18px;border-radius:6px;background:#2d4282;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;">
                {{ __('error_logs.open_detail', [], $mailLocale) }}
            </a>
        </p>
    @endif

    <p style="margin:0;color:#64748b;font-size:13px;line-height:1.6;">
        {{ __('error_logs.mail_security_note', [], $mailLocale) }}
    </p>
@endsection
