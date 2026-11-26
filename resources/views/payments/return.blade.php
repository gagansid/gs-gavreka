@php
    use App\Support\Money;

    $isPaid = $term->isPaid();
    $isSandbox = $transaction->isSandbox();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('client.payment_return_page_title') }} — {{ $siteName }}</title>
    <style>
        :root {
            --bg: #f4f6fa;
            --surface: #ffffff;
            --border: #dfe4ee;
            --text: #1b2434;
            --muted: #5d687b;
            --primary: #2d4282;
            --success: #008a34;
            --warning: #b45309;
            --danger: #d12f2f;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: 20px;
        }
        .card {
            width: min(560px, 100%);
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgb(15 23 42 / 0.06);
        }
        .head {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .brand { font-weight: 700; font-size: 16px; color: var(--primary); }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-success { background: #ecfdf3; color: var(--success); border: 1px solid #a7f3d0; }
        .badge-warning { background: #fffbeb; color: var(--warning); border: 1px solid #fde68a; }
        .badge-sandbox { background: #fef3c7; color: #92400e; border: 1px solid #f59e0b; }
        .body { padding: 24px; display: grid; gap: 16px; }
        h1 { margin: 0; font-size: 20px; line-height: 1.3; }
        p { margin: 0; font-size: 14px; line-height: 1.6; color: var(--muted); }
        .sandbox-alert {
            padding: 10px 14px;
            border-radius: 8px;
            background: #fffbeb;
            border: 1px solid #f59e0b;
            color: #92400e;
            font-size: 13px;
            font-weight: 500;
        }
        dl {
            margin: 0;
            display: grid;
            gap: 10px;
            padding: 14px 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: #f9fafc;
            font-size: 13.5px;
        }
        dl > div { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        dt { color: var(--muted); }
        dd { margin: 0; font-weight: 600; text-align: right; font-variant-numeric: tabular-nums; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; justify-content: flex-end; padding-top: 8px; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 38px;
            padding: 0 16px;
            border-radius: 6px;
            font-size: 13.5px;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid var(--border);
            color: var(--text);
            background: var(--surface);
        }
        .btn-primary { background: var(--primary); border-color: var(--primary); color: #ffffff; }
    </style>
</head>
<body>
    <main class="card">
        <header class="head">
            <span class="brand">{{ $siteName }}</span>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                @if ($isSandbox)
                    <span class="badge badge-sandbox">[SANDBOX]</span>
                @endif
                <span class="badge {{ $isPaid ? 'badge-success' : 'badge-warning' }}">
                    {{ $isPaid ? __('client.payment_return_status_paid') : __('client.payment_return_status_verifying') }}
                </span>
            </div>
        </header>
        <div class="body">
            <div>
                <h1>{{ $isPaid ? __('client.payment_return_paid_heading') : __('client.payment_return_verifying_heading') }}</h1>
                <p style="margin-top:6px;">
                    {{ $isPaid ? __('client.payment_return_paid_desc') : __('client.payment_return_verifying_desc') }}
                </p>
            </div>

            @if ($isSandbox)
                <div class="sandbox-alert" role="status">
                    {{ __('client.sandbox_transaction_warning') }}
                </div>
            @endif

            <dl>
                <div>
                    <dt>{{ __('client.invoice_number') }}</dt>
                    <dd class="mono">{{ $term->invoice_number }}</dd>
                </div>
                <div>
                    <dt>{{ __('client.order_id') }}</dt>
                    <dd class="mono">{{ $transaction->order_id }}</dd>
                </div>
                <div>
                    <dt>{{ __('client.payment_gateway_label') }}</dt>
                    <dd>{{ $gateway?->label ?? strtoupper($transaction->driver) }}</dd>
                </div>
                <div>
                    <dt>{{ __('client.term_amount') }}</dt>
                    <dd>{{ Money::format((int) $transaction->amount, $transaction->currency) }}</dd>
                </div>
                @if ($isPaid && filled($term->receipt_number))
                    <div>
                        <dt>{{ __('client.receipt_number') }}</dt>
                        <dd class="mono">{{ $term->receipt_number }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('client.paid_at') }}</dt>
                        <dd>{{ $term->paid_at?->timezone($zone)->translatedFormat($dateTimeFormat) }}</dd>
                    </div>
                @endif
            </dl>

            <div class="actions">
                <a href="{{ url()->current() }}" class="btn">{{ __('client.refresh_status_btn') }}</a>
                @if ($receiptUrl)
                    <a href="{{ $receiptUrl }}" target="_blank" rel="noopener noreferrer" class="btn">{{ __('client.print_receipt') }}</a>
                @endif
                <a href="{{ $projectUrl }}" class="btn btn-primary">{{ __('client.back_to_project_payments') }}</a>
            </div>
        </div>
    </main>
</body>
</html>
