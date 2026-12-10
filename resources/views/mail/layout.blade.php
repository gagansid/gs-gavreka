<!DOCTYPE html>
<html lang="{{ $mailLocale ?? app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $emailTitle ?? $brand }}</title>
    <style>
        @media only screen and (max-width: 620px) {
            .gv-mail-shell { padding: 16px 10px !important; }
            .gv-mail-pad { padding-left: 20px !important; padding-right: 20px !important; }
            .gv-mail-code { font-size: 26px !important; letter-spacing: 6px !important; padding-left: 6px !important; }
            .gv-mail-header-stack { display: block !important; width: 100% !important; text-align: left !important; }
            .gv-mail-badge-wrap { padding-top: 10px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:'Plus Jakarta Sans',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;-webkit-font-smoothing:antialiased;">
@if (! empty($preheader))
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">
        {{ $preheader }}
    </div>
@endif

@php($accentColor = \App\Support\Brand::primaryColor())
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f1f5f9;">
    <tr>
        <td align="center" class="gv-mail-shell" style="padding:36px 16px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
                {{-- Top corporate brand accent bar --}}
                <tr>
                    <td style="height:4px;line-height:4px;font-size:4px;background-color:{{ $accentColor }};">&nbsp;</td>
                </tr>

                {{-- Executive Header --}}
                <tr>
                    <td class="gv-mail-pad" style="padding:26px 36px 22px;border-bottom:1px solid #eef2f7;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td class="gv-mail-header-stack" valign="middle" align="left">
                                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                        <tr>
                                            <td valign="middle" style="padding-right:10px;">
                                                <div style="width:30px;height:30px;line-height:30px;text-align:center;border-radius:7px;background-color:{{ $accentColor }};color:#ffffff;font-size:15px;font-weight:800;letter-spacing:-0.3px;">
                                                    {{ mb_strtoupper(mb_substr($brand, 0, 1)) }}
                                                </div>
                                            </td>
                                            <td valign="middle">
                                                <span style="font-size:20px;font-weight:800;letter-spacing:-0.5px;color:#0f172a;">{{ $brand }}<span style="color:{{ $accentColor }};">.</span></span>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                                @if (! empty($categoryLabel))
                                    <td class="gv-mail-header-stack gv-mail-badge-wrap" valign="middle" align="right">
                                        <span style="display:inline-block;padding:5px 12px;border-radius:999px;background-color:#eef2ff;border:1px solid #dbe4ff;color:{{ $accentColor }};font-size:11px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;">
                                            {{ $categoryLabel }}
                                        </span>
                                    </td>
                                @endif
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Body Content --}}
                <tr>
                    <td class="gv-mail-pad" style="padding:32px 36px 30px;">
                        @yield('content')
                    </td>
                </tr>

                {{-- Corporate Footer --}}
                <tr>
                    <td class="gv-mail-pad" style="padding:22px 36px 26px;background-color:#f8fafc;border-top:1px solid #e2e8f0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td style="font-size:12.5px;line-height:19px;color:#64748b;padding-bottom:10px;">
                                    {{ $footerNote ?? __('security.mail_automated_notice', ['brand' => $brand], $mailLocale ?? app()->getLocale()) }}
                                </td>
                            </tr>
                            <tr>
                                <td style="font-size:12px;line-height:18px;color:#94a3b8;border-top:1px solid #e2e8f0;padding-top:12px;">
                                    <strong style="color:#475569;font-weight:600;">{{ $brand }}</strong>
                                    @if (! empty($siteUrl))
                                        &nbsp;&middot;&nbsp;
                                        <a href="{{ $siteUrl }}" style="color:#2d4282;text-decoration:none;">{{ preg_replace('#^https?://#', '', $siteUrl) }}</a>
                                    @endif
                                    @if (! empty($contactEmail))
                                        &nbsp;&middot;&nbsp;
                                        {{ __('security.mail_contact_support', [], $mailLocale ?? app()->getLocale()) }}:
                                        <a href="mailto:{{ $contactEmail }}" style="color:#2d4282;text-decoration:none;">{{ $contactEmail }}</a>
                                    @endif
                                    <br>
                                    &copy; {{ date('Y') }} {{ $brand }}. {{ __('security.mail_all_rights', [], $mailLocale ?? app()->getLocale()) }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
