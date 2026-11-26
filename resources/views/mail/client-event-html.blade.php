@php
    $accentBg = match ($tone) {
        'success' => '#f0fdf4',
        'warning' => '#fffbeb',
        'danger' => '#fef2f2',
        default => '#eef2ff',
    };
    $accentBorder = match ($tone) {
        'success' => '#16a34a',
        'warning' => '#d97706',
        'danger' => '#dc2626',
        default => '#2d4282',
    };
@endphp
@extends('mail.layout', [
    'mailLocale' => $mailLocale,
    'brand' => $brand,
    'siteUrl' => $siteUrl,
    'contactEmail' => $contactEmail,
    'emailTitle' => $subjectLine,
    'preheader' => \Illuminate\Support\Str::limit($bodyText, 120),
    'categoryLabel' => $categoryLabel,
])

@section('content')
    <h1 style="margin:0 0 12px;font-size:21px;font-weight:700;line-height:29px;letter-spacing:-0.3px;color:#0f172a;">
        {{ $headingLine }}
    </h1>

    <p style="margin:0 0 10px;font-size:14.5px;line-height:23px;color:#1e293b;font-weight:600;">
        {{ __('client.mail_event_greeting', ['name' => $recipientName], $mailLocale) }},
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;background-color:{{ $accentBg }};border:1px solid #e2e8f0;border-left:4px solid {{ $accentBorder }};border-radius:6px;">
        <tr>
            <td style="padding:14px 18px;font-size:14px;line-height:22px;color:#1e293b;">
                {!! nl2br(e($bodyText)) !!}
            </td>
        </tr>
    </table>

    @if ($meta !== [])
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;border:1px solid #e2e8f0;border-radius:8px;border-collapse:separate;overflow:hidden;">
            @foreach ($meta as $label => $value)
                <tr>
                    <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;@if (! $loop->last)border-bottom:1px solid #eef2f7;@endif width:38%;">
                        {{ $label }}
                    </td>
                    <td style="padding:10px 16px;font-size:13px;font-weight:600;color:#0f172a;background-color:#ffffff;@if (! $loop->last)border-bottom:1px solid #eef2f7;@endif word-break:break-word;">
                        {{ $value }}
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    @if (filled($ctaUrl) && filled($ctaLabel))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;">
            <tr>
                <td align="center">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td align="center" style="border-radius:8px;background-color:#2d4282;">
                                <a href="{{ $ctaUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:12px 26px;font-size:14px;font-weight:600;line-height:20px;color:#ffffff;text-decoration:none;border-radius:8px;background-color:#2d4282;">
                                    {{ $ctaLabel }}
                                </a>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <div style="padding-top:16px;border-top:1px solid #eef2f7;font-size:12px;line-height:19px;color:#64748b;">
            <p style="margin:0 0 6px;">{{ __('security.mail_fallback_link', [], $mailLocale) }}</p>
            <p style="margin:0;word-break:break-all;font-family:'SFMono-Regular',ui-monospace,Menlo,Monaco,Consolas,monospace;font-size:11.5px;color:#2d4282;">
                <a href="{{ $ctaUrl }}" style="color:#2d4282;text-decoration:underline;">{{ $ctaUrl }}</a>
            </p>
        </div>
    @endif
@endsection
