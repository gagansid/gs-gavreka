@php
    use App\Support\Money;

    $isReceipt = $type === 'receipt';
    $docTitle = $isReceipt ? __('client.doc_receipt_title') : __('client.doc_invoice_title');
    $docNumber = $isReceipt ? (string) $term->receipt_number : (string) $term->invoice_number;
    $statusCode = $term->statusCode();
    $isSandbox = $term->isSandboxPaid();
    $currency = Money::normalizeCurrency($term->currency);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $docTitle }} {{ $docNumber }} — {{ $billingCompanyName }}</title>
    <link rel="stylesheet" href="{{ asset('fonts/local-fonts.css') }}">
    <style>
        @page {
            size: A4;
            margin: 14mm;
        }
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
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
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
            position: relative;
        }
        .sandbox-ribbon {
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
            font-size: 24px;
            font-weight: 800;
            letter-spacing: 0.05em;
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
        .stamp-paid { border: 2px solid var(--success); color: var(--success); background: #ecfdf3; }
        .stamp-sandbox { border: 2px solid #d97706; color: #b45309; background: #fffbeb; }
        .stamp-unpaid { border: 1.5px solid var(--warning); color: var(--warning); background: #fffbeb; }
        .stamp-refunded { border: 1.5px solid var(--danger); color: var(--danger); background: #fef2f2; }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            margin: 24px 0;
        }
        .meta-box {
            padding: 14px 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--subtle);
        }
        .meta-box h2 {
            margin: 0 0 8px;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--muted);
        }
        .meta-box p { margin: 2px 0; }
        .meta-box strong { color: var(--ink); }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            font-size: 13.5px;
        }
        thead th {
            text-align: left;
            padding: 10px 12px;
            background: var(--subtle);
            border-top: 1px solid var(--border);
            border-bottom: 1.5px solid var(--border);
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--muted);
        }
        tbody td {
            padding: 12px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }
        tfoot td {
            padding: 8px 12px;
            border-bottom: 1px solid var(--border);
        }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .sub-row td { color: var(--muted); font-size: 12.5px; }
        .total-row td {
            background: var(--subtle);
            font-weight: 800;
            font-size: 15px;
            color: var(--primary);
            border-top: 1.5px solid var(--primary);
            border-bottom: 1.5px solid var(--primary);
            padding: 12px;
        }
        .summary-strip {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-top: 16px;
        }
        .summary-cell {
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--surface);
        }
        .summary-cell small {
            display: block;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--muted);
        }
        .summary-cell strong {
            display: block;
            margin-top: 2px;
            font-size: 14px;
            font-variant-numeric: tabular-nums;
            color: var(--ink);
        }
        .info-panel {
            margin-top: 18px;
            padding: 14px 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--subtle);
        }
        .info-panel h3 { margin: 0 0 8px; font-size: 13px; color: var(--ink); }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px 16px;
        }
        .info-grid p { margin: 0; font-size: 13px; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; }
        .bank-list { display: grid; gap: 10px; }
        .bank-item { padding-top: 8px; border-top: 1px solid var(--border); }
        .bank-item:first-child { padding-top: 0; border-top: 0; }
        .footer-note {
            margin-top: 18px;
            padding: 12px 14px;
            border-left: 3px solid var(--primary);
            background: var(--subtle);
            font-size: 12.5px;
            color: var(--muted);
            white-space: pre-line;
        }
        .doc-foot {
            margin-top: 24px;
            padding-top: 14px;
            border-top: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            font-size: 12px;
            color: var(--muted);
        }
        .doc-policy-links { display: flex; flex-wrap: wrap; gap: 12px; }
        .doc-policy-links a { color: var(--primary); text-decoration: none; font-weight: 600; }
        .doc-policy-links a:hover { text-decoration: underline; }
        @media (max-width: 640px) {
            .sheet { padding: 22px 18px; }
            .doc-title-box { text-align: left; }
            .meta-grid, .summary-strip, .info-grid { grid-template-columns: 1fr; }
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet {
                box-shadow: none;
                border: 0;
                border-radius: 0;
                padding: 0;
                max-width: none;
            }
            .info-panel, .meta-box, .summary-strip, .footer-note { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div class="toolbar-group">
            <a href="{{ $idUrl }}" class="btn {{ $locale === 'id' ? 'btn-active' : '' }}">Bahasa Indonesia</a>
            <a href="{{ $enUrl }}" class="btn {{ $locale === 'en' ? 'btn-active' : '' }}">English</a>
        </div>
        <div class="toolbar-group">
            <button type="button" class="btn btn-primary" onclick="window.print()">
                {{ $isReceipt ? __('client.print_receipt') : __('client.print_invoice') }}
            </button>
        </div>
    </div>

    <article class="sheet">
        @if ($isSandbox)
            <div class="sandbox-ribbon">
                [SANDBOX TEST] — {{ __('client.doc_sandbox_notice') }}
            </div>
        @endif

        <header class="doc-head">
            <div class="brand-block">
                <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="brand-logo">
                <div class="brand-name">{{ $billingCompanyName }}</div>
                @if (filled($billingAddress))
                    <div class="brand-sub">{{ $billingAddress }}</div>
                @endif
                @if (filled($contactEmail) || filled($billingPhone))
                    <div class="brand-sub">{{ implode(' · ', array_filter([$contactEmail, $billingPhone])) }}</div>
                @endif
                @if (filled($billingTaxId))
                    <div class="brand-sub">{{ __('client.doc_merchant_tax_id') }}: <span class="mono">{{ $billingTaxId }}</span></div>
                @endif
            </div>
            <div class="doc-title-box">
                <h1 class="doc-title">{{ $docTitle }}</h1>
                <div class="doc-number">{{ $docNumber }}</div>
                @if ($isSandbox)
                    <span class="stamp stamp-sandbox">{{ __('client.stamp_sandbox_test') }}</span>
                @elseif ($statusCode === 'paid')
                    <span class="stamp stamp-paid">{{ __('client.stamp_paid') }}</span>
                @elseif ($statusCode === 'refunded')
                    <span class="stamp stamp-refunded">{{ __('client.stamp_refunded') }}</span>
                @else
                    <span class="stamp stamp-unpaid">{{ $term->status?->label ?? strtoupper($statusCode) }}</span>
                @endif
            </div>
        </header>

        <section class="meta-grid">
            <div class="meta-box">
                <h2>{{ __('client.doc_billed_to') }}</h2>
                <p><strong>{{ filled($buyerProfile?->company_name) ? $buyerProfile->company_name : ($buyerProfile?->display_name ?? $buyerUser?->name ?? '—') }}</strong></p>
                @if (filled($buyerProfile?->company_name) && filled($buyerUser?->name))
                    <p>{{ $buyerUser->name }}</p>
                @endif
                @if (filled($buyerUser?->email))
                    <p>{{ $buyerUser->email }}</p>
                @endif
                @if (filled($buyerProfile?->billing_address))
                    <p style="white-space: pre-line;">{{ $buyerProfile->billing_address }}</p>
                @endif
                @if (filled($buyerProfile?->tax_id))
                    <p>{{ __('admin.fields.tax_id') }}: <span class="mono">{{ $buyerProfile->tax_id }}</span></p>
                @endif
            </div>

            <div class="meta-box">
                <h2>{{ __('client.doc_details') }}</h2>
                <p><strong>{{ __('client.project_code') }}:</strong> <span class="mono">{{ $project->code }}</span></p>
                <p><strong>{{ __('client.project_title') }}:</strong> {{ $project->title }}</p>
                <p><strong>{{ __('client.invoice_number') }}:</strong> <span class="mono">{{ $term->invoice_number }}</span></p>
                @if (filled($term->receipt_number))
                    <p><strong>{{ __('client.receipt_number') }}:</strong> <span class="mono">{{ $term->receipt_number }}</span></p>
                @endif
                <p><strong>{{ __('client.issued_at') }}:</strong> {{ $term->issued_at?->timezone($zone)->translatedFormat($dateFormat) ?? '—' }}</p>
                @if ($term->due_date)
                    <p><strong>{{ __('client.due_date') }}:</strong> {{ $term->due_date->translatedFormat($dateFormat) }}</p>
                @endif
                @if ($term->paid_at)
                    <p><strong>{{ __('client.paid_at') }}:</strong> {{ $term->paid_at->timezone($zone)->translatedFormat($dateTimeFormat) }}</p>
                @endif
            </div>
        </section>

        <table>
            <thead>
                <tr>
                    <th>{{ __('client.doc_item_description') }}</th>
                    <th class="num">{{ __('client.term_percentage') }}</th>
                    <th class="num">{{ __('client.term_amount') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <strong>{{ $term->title }}</strong>
                        @if (filled($term->description))
                            <div style="color: var(--muted); margin-top: 4px; white-space: pre-line;">{{ $term->description }}</div>
                        @endif
                        @if ($term->milestone)
                            <div style="color: var(--muted); margin-top: 4px; font-size: 12.5px;">
                                {{ __('client.milestone') }}: {{ $term->milestone->title }}
                            </div>
                        @endif
                    </td>
                    <td class="num">
                        {{ $term->percentage !== null ? number_format((float) $term->percentage, 2).'%' : '—' }}
                    </td>
                    <td class="num">{{ Money::format((int) $term->amount, $currency) }}</td>
                </tr>
            </tbody>
            <tfoot>
                @if ($termTaxBreakdown !== null && $termTaxBreakdown['tax_amount'] > 0)
                    <tr class="sub-row">
                        <td colspan="2">{{ __('client.doc_taxable_base') }}</td>
                        <td class="num">{{ Money::format($termTaxBreakdown['taxable_base'], $currency) }}</td>
                    </tr>
                    <tr class="sub-row">
                        <td colspan="2">
                            {{ __('client.doc_tax_line', [
                                'rate' => rtrim(rtrim(number_format($taxPercent, 2, '.', ''), '0'), '.'),
                                'mode' => __('client.tax_mode_'.$taxMode),
                            ]) }}
                        </td>
                        <td class="num">{{ Money::format($termTaxBreakdown['tax_amount'], $currency) }}</td>
                    </tr>
                @endif
                <tr class="total-row">
                    <td colspan="2">{{ $isReceipt ? __('client.doc_total_paid') : __('client.doc_total_due') }}</td>
                    <td class="num">{{ Money::format((int) $term->amount, $currency) }}</td>
                </tr>
            </tfoot>
        </table>

        <section class="summary-strip" aria-label="{{ __('client.doc_contract_summary') }}">
            <div class="summary-cell">
                <small>{{ __('client.kpi_project_active_value') }}</small>
                <strong>{{ Money::format($projectSummary['active_total'], $currency) }}</strong>
            </div>
            <div class="summary-cell">
                <small>{{ __('client.kpi_paid_total') }}</small>
                <strong>{{ Money::format($projectSummary['production_paid_total'], $currency) }}</strong>
            </div>
            <div class="summary-cell">
                <small>{{ __('client.kpi_remaining_balance') }}</small>
                <strong>{{ Money::format($projectSummary['remaining_total'], $currency) }}</strong>
            </div>
        </section>

        @if ($term->isPaid() || $term->isRefunded())
            <section class="info-panel">
                <h3>{{ __('client.doc_payment_record') }}</h3>
                <div class="info-grid">
                    <p>
                        <strong>{{ __('client.payment_method_label') }}:</strong>
                        {{ $term->paymentGateway?->label ?? __('client.paid_mode_'.($term->paid_mode ?: 'manual')) }}
                    </p>
                    <p>
                        <strong>{{ __('client.payment_mode_label') }}:</strong>
                        {{ __('client.paid_mode_'.($term->paid_mode ?: 'manual')) }}
                    </p>
                    @if ($settledTransaction)
                        <p>
                            <strong>{{ __('client.order_id') }}:</strong>
                            <span class="mono">{{ $settledTransaction->order_id }}</span>
                        </p>
                        @if (filled($settledTransaction->provider_reference))
                            <p>
                                <strong>{{ __('client.doc_gateway_ref') }}:</strong>
                                <span class="mono">{{ $settledTransaction->provider_reference }}</span>
                            </p>
                        @endif
                        @if (filled($settledTransaction->payment_channel))
                            <p>
                                <strong>{{ __('client.doc_payment_channel') }}:</strong>
                                {{ strtoupper((string) $settledTransaction->payment_channel) }}
                            </p>
                        @endif
                    @endif
                    @if ($approvedSubmission)
                        @if (filled($approvedSubmission->sender_bank_name))
                            <p>
                                <strong>{{ __('client.sender_bank_name') }}:</strong>
                                {{ $approvedSubmission->sender_bank_name }}
                            </p>
                        @endif
                        @if (filled($approvedSubmission->sender_account_name))
                            <p>
                                <strong>{{ __('client.sender_account_name') }}:</strong>
                                {{ $approvedSubmission->sender_account_name }}
                            </p>
                        @endif
                        @if ($approvedSubmission->transfer_date)
                            <p>
                                <strong>{{ __('client.transfer_date') }}:</strong>
                                {{ $approvedSubmission->transfer_date->translatedFormat($dateFormat) }}
                            </p>
                        @endif
                    @endif
                    @if ($term->verifier)
                        <p>
                            <strong>{{ __('client.verified_by') }}:</strong> {{ $term->verifier->name }}
                        </p>
                    @endif
                </div>
                @if ($term->isRefunded() && filled($term->refund_reason))
                    <p style="margin: 8px 0 0; color: var(--danger);">
                        <strong>{{ __('client.refund_reason') }}:</strong> {{ $term->refund_reason }}
                    </p>
                @endif
            </section>
        @elseif ($manualGateways->isNotEmpty())
            <section class="info-panel">
                <h3>{{ __('client.doc_manual_transfer_instructions') }}</h3>
                <div class="bank-list">
                    @foreach ($manualGateways as $gw)
                        @php $details = $gw->manualTransferDetails($locale); @endphp
                        <div class="bank-item">
                            <strong>{{ $gw->label }}</strong>
                            @if (filled($details['bank_name']))
                                <div>{{ $details['bank_name'] }} — <span class="mono" style="font-weight: 700;">{{ $details['account_number'] }}</span> ({{ $details['account_holder'] }})</div>
                            @endif
                            @if (filled($details['instructions']))
                                <div style="color: var(--muted); font-size: 12.5px; margin-top: 2px; white-space: pre-line;">{{ $details['instructions'] }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @if (filled($billingFooterNote))
            <aside class="footer-note">{{ $billingFooterNote }}</aside>
        @endif

        @if (! empty($verificationQrSvg))
            <div style="margin-top: 20px; display: flex; justify-content: flex-end;">
                <div style="display: flex; align-items: center; gap: 12px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; background: var(--subtle); max-width: 280px;">
                    <div style="width: 68px; height: 68px; flex: none; background: #fff; padding: 3px; border-radius: 4px; border: 1px solid var(--border);" aria-hidden="true">{!! $verificationQrSvg !!}</div>
                    <div style="font-size: 11.5px; line-height: 1.4; color: var(--muted);">
                        <strong style="display: block; color: var(--ink); font-size: 12px; margin-bottom: 2px;">{{ __('documents.qr_verified_heading') }}</strong>
                        <span>{{ __('documents.qr_scan_caption') }}</span>
                    </div>
                </div>
            </div>
        @endif

        <footer class="doc-foot">
            <div>
                <div>{{ __('client.doc_generated_notice', ['site' => $billingCompanyName]) }}</div>
                @if ($termsUrl || $refundUrl)
                    <div class="doc-policy-links" style="margin-top: 4px;">
                        @if ($termsUrl)<a href="{{ $termsUrl }}" target="_blank" rel="noopener">{{ __('site.terms') }}</a>@endif
                        @if ($refundUrl)<a href="{{ $refundUrl }}" target="_blank" rel="noopener">{{ __('site.refund') }}</a>@endif
                    </div>
                @endif
            </div>
            <span>{{ now()->timezone($zone)->translatedFormat($dateTimeFormat) }} ({{ $zone }})</span>
        </footer>
    </article>
</body>
</html>
