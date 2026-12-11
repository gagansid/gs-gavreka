<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $documentType }} {{ $documentNumber }} — {{ $companyName }}</title>
    <link rel="stylesheet" href="{{ asset('fonts/local-fonts.css') }}">
    <style>
        @page { size: A4; margin: 14mm; }
        :root {
            --ink: #172033;
            --muted: #5a6578;
            --border: #d9e0ec;
            --surface: #ffffff;
            --subtle: #f5f7fb;
            --primary: {{ $primaryColor }};
            --success: #008a34;
            --warning: #b45309;
            --danger: #d12f2f;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px 16px 40px;
            background: #eef2f7;
            color: var(--ink);
            font-family: 'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            font-size: 13.5px;
            line-height: 1.55;
        }
        .toolbar {
            max-width: 820px;
            margin: 0 auto 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .toolbar-group { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 36px;
            padding: 0 14px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--ink);
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-primary { background: var(--primary); border-color: var(--primary); color: #ffffff; }
        .btn-active { border-color: var(--primary); color: var(--primary); background: #eef2ff; }
        .sheet {
            max-width: 820px;
            margin: 0 auto;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 36px 40px;
            box-shadow: 0 12px 32px rgb(15 23 42 / 0.06);
        }
        .warning-ribbon {
            margin-bottom: 20px;
            padding: 10px 14px;
            border-radius: 8px;
            border: 1.5px dashed #d97706;
            background: #fffbeb;
            color: #92400e;
            font-weight: 700;
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .doc-head {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            padding-bottom: 22px;
            border-bottom: 2px solid var(--primary);
        }
        .brand-block { max-width: 440px; }
        .brand-logo { display: block; height: 34px; width: auto; max-width: 180px; object-fit: contain; margin-bottom: 8px; }
        .brand-name { font-size: 20px; font-weight: 800; color: var(--primary); letter-spacing: -0.02em; }
        .brand-sub { color: var(--muted); font-size: 12.5px; margin-top: 2px; white-space: pre-line; }
        .doc-title-box { text-align: right; }
        .doc-title {
            margin: 0;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--ink);
        }
        .doc-number {
            margin-top: 4px;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 13.5px;
            font-weight: 600;
            color: var(--primary);
        }
        .stamp {
            display: inline-block;
            margin-top: 10px;
            padding: 4px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }
        .stamp-success { border: 2px solid var(--success); color: var(--success); background: #ecfdf3; }
        .stamp-warning, .stamp-sandbox { border: 1.5px solid var(--warning); color: var(--warning); background: #fffbeb; }
        .stamp-danger { border: 1.5px solid var(--danger); color: var(--danger); background: #fef2f2; }
        .stamp-info { border: 1.5px solid var(--primary); color: var(--primary); background: #eef2ff; }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            margin: 24px 0;
        }
        .meta-card {
            padding: 14px 16px;
            border-radius: 8px;
            background: var(--subtle);
            border: 1px solid var(--border);
        }
        .meta-card h2 {
            margin: 0 0 8px;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--muted);
        }
        .meta-card p { margin: 3px 0; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 18px 0 22px;
        }
        th {
            text-align: left;
            padding: 10px 12px;
            background: var(--subtle);
            border-top: 1px solid var(--border);
            border-bottom: 1px solid var(--border);
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--muted);
        }
        td {
            padding: 12px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }
        th.num, td.num {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        tfoot .sub-row td {
            border-bottom: 1px solid var(--border);
            color: var(--muted);
            font-size: 13px;
            padding: 8px 12px;
        }
        tfoot .total-row td {
            border-top: 2px solid var(--ink);
            border-bottom: none;
            font-weight: 700;
            font-size: 15px;
            padding-top: 14px;
        }
        .info-panel {
            margin-top: 18px;
            padding: 14px 16px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: #fafbfd;
        }
        .info-panel h3 { margin: 0 0 8px; font-size: 13px; color: var(--ink); }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px 16px;
            font-size: 13px;
        }
        .info-grid p { margin: 2px 0; }
        .footer-note {
            margin-top: 18px;
            padding: 12px 14px;
            border-radius: 8px;
            background: var(--subtle);
            color: var(--muted);
            font-size: 12.5px;
            white-space: pre-line;
        }
        .bottom-verify-band {
            margin-top: 26px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-end;
            gap: 24px;
        }
        .signatures-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 28px;
            flex: 1;
        }
        .sig-box {
            min-width: 150px;
            text-align: center;
        }
        .sig-role { font-size: 12px; color: var(--muted); margin-bottom: 52px; }
        .sig-name { font-weight: 700; font-size: 13px; border-top: 1px solid var(--ink); padding-top: 6px; }
        .sig-title { font-size: 11.5px; color: var(--muted); }
        .qr-verify-box {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--subtle);
            max-width: 280px;
        }
        .qr-svg { width: 72px; height: 72px; flex: none; background: #fff; padding: 3px; border-radius: 4px; border: 1px solid var(--border); }
        .qr-svg svg { width: 100%; height: 100%; display: block; }
        .qr-copy { font-size: 11.5px; line-height: 1.4; color: var(--muted); }
        .qr-copy strong { display: block; color: var(--ink); font-size: 12px; margin-bottom: 2px; }
        .doc-foot {
            margin-top: 26px;
            padding-top: 14px;
            border-top: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 8px;
            color: var(--muted);
            font-size: 12px;
        }
        .doc-foot a { color: var(--primary); text-decoration: none; }
        @media (max-width: 640px) {
            .sheet { padding: 22px 18px; }
            .meta-grid, .info-grid { grid-template-columns: 1fr; }
            .doc-title-box { text-align: left; }
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { max-width: none; border: none; border-radius: 0; box-shadow: none; padding: 0; }
            .meta-card, .info-panel, .qr-verify-box, .stamp, .warning-ribbon, th {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar" role="region" aria-label="Document actions">
        <div class="toolbar-group">
            @if (filled($backUrl))
                <a href="{{ $backUrl }}" class="btn">{{ __('documents.back') }}</a>
            @else
                <button type="button" class="btn" onclick="if (window.history.length > 1) { window.history.back(); } else { window.close(); }">
                    {{ __('documents.back') }}
                </button>
            @endif
        </div>
        <div class="toolbar-group">
            @if (! empty($localeUrls['id']) && ! empty($localeUrls['en']))
                <a href="{{ $localeUrls['id'] }}" class="btn {{ $locale === 'id' ? 'btn-active' : '' }}">ID</a>
                <a href="{{ $localeUrls['en'] }}" class="btn {{ $locale === 'en' ? 'btn-active' : '' }}">EN</a>
            @endif
            <button type="button" class="btn btn-primary" onclick="window.print()">
                {{ __('documents.print_pdf') }}
            </button>
        </div>
    </div>

    <article class="sheet">
        @if (filled($bannerWarning))
            <div class="warning-ribbon">{{ $bannerWarning }}</div>
        @endif

        <header class="doc-head">
            <div class="brand-block">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $companyName }}" class="brand-logo">
                @endif
                <div class="brand-name">{{ $companyName }}</div>
                @if (filled($companyAddress))
                    <div class="brand-sub">{{ $companyAddress }}</div>
                @endif
                @if (filled($companyPhone) || filled($companyEmail))
                    <div class="brand-sub">{{ implode(' · ', array_filter([$companyPhone, $companyEmail])) }}</div>
                @endif
                @if (filled($companyTaxId))
                    <div class="brand-sub">{{ __('client.billing_tax_id_short') }}: {{ $companyTaxId }}</div>
                @endif
            </div>
            <div class="doc-title-box">
                <h1 class="doc-title">{{ $documentType }}</h1>
                <div class="doc-number">{{ $documentNumber }}</div>
                @if (filled($stampLabel))
                    <span class="stamp stamp-{{ $stampTone }}">{{ $stampLabel }}</span>
                @endif
            </div>
        </header>

        @if (filled($recipientName) || $metadata !== [])
            <section class="meta-grid">
                @if (filled($recipientName))
                    <div class="meta-card">
                        <h2>{{ $recipientHeading ?: __('documents.recipient') }}</h2>
                        <p><strong>{{ $recipientName }}</strong></p>
                        @foreach ($recipientLines as $line)
                            <p>{{ $line }}</p>
                        @endforeach
                    </div>
                @endif
                @if ($metadata !== [])
                    <div class="meta-card">
                        <h2>{{ $metadataHeading ?: __('documents.document_details') }}</h2>
                        @foreach ($metadata as $label => $val)
                            <p><strong>{{ $label }}:</strong> {{ $val }}</p>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        @if ($columns !== [])
            <table>
                <thead>
                    <tr>
                        @foreach ($columns as $col)
                            <th class="{{ $col['align'] === 'right' ? 'num' : '' }}">{{ $col['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            @foreach ($columns as $idx => $col)
                                @php $cell = $row[$col['key']] ?? ''; @endphp
                                <td class="{{ $col['align'] === 'right' ? 'num' : '' }}">
                                    @if ($idx === 0 && is_array($cell))
                                        <strong>{{ $cell['title'] ?? '' }}</strong>
                                        @if (! empty($cell['subtitle']))
                                            <div style="color: var(--muted); margin-top: 3px; white-space: pre-line;">{{ $cell['subtitle'] }}</div>
                                        @endif
                                    @else
                                        {{ is_scalar($cell) ? $cell : '' }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                @if ($totals !== [])
                    <tfoot>
                        @foreach ($totals as $tot)
                            <tr class="{{ $tot['emphasis'] ? 'total-row' : 'sub-row' }}">
                                <td colspan="{{ max(1, count($columns) - 1) }}">{{ $tot['label'] }}</td>
                                <td class="num">{{ $tot['value'] }}</td>
                            </tr>
                        @endforeach
                    </tfoot>
                @endif
            </table>
        @endif

        @if ($infoItems !== [])
            <section class="info-panel">
                @if (filled($infoHeading))
                    <h3>{{ $infoHeading }}</h3>
                @endif
                <div class="info-grid">
                    @foreach ($infoItems as $k => $v)
                        <p><strong>{{ $k }}:</strong> {{ $v }}</p>
                    @endforeach
                </div>
            </section>
        @endif

        @if (filled($notes))
            <aside class="footer-note">{{ $notes }}</aside>
        @endif

        @if ($signatures !== [] || $verificationQrSvg !== null)
            <section class="bottom-verify-band">
                <div class="signatures-grid">
                    @foreach ($signatures as $sig)
                        <div class="sig-box">
                            <div class="sig-role">{{ $sig['role'] }}</div>
                            <div class="sig-name">{{ $sig['name'] }}</div>
                            @if ($sig['title'])
                                <div class="sig-title">{{ $sig['title'] }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($verificationQrSvg !== null)
                    <div class="qr-verify-box">
                        <div class="qr-svg" aria-hidden="true">{!! $verificationQrSvg !!}</div>
                        <div class="qr-copy">
                            <strong>{{ __('documents.qr_verified_heading') }}</strong>
                            <span>{{ $verificationCaption }}</span>
                        </div>
                    </div>
                @endif
            </section>
        @endif

        <footer class="doc-foot">
            <div>
                <div>{{ __('documents.generated_by', ['company' => $companyName]) }}</div>
                @if ($termsUrl)
                    <div style="margin-top: 4px;">
                        <a href="{{ $termsUrl }}" target="_blank" rel="noopener">{{ __('site.terms') }}</a>
                    </div>
                @endif
            </div>
            <span>{{ $printedAt }} ({{ $zone }})</span>
        </footer>
    </article>
</body>
</html>
