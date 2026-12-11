<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('documents.verify_page_title') }} — {{ $companyName }}</title>
    <link rel="stylesheet" href="{{ asset('fonts/local-fonts.css') }}">
    <style>
        :root {
            --ink: #172033;
            --muted: #5a6578;
            --border: #d9e0ec;
            --surface: #ffffff;
            --subtle: #f5f7fb;
            --primary: {{ $primaryColor }};
            --success: #067647;
            --success-bg: #ecfdf3;
            --success-border: #abefc6;
            --danger: #b42318;
            --danger-bg: #fef3f2;
            --danger-border: #fecdca;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background: #eef2f7;
            color: var(--ink);
            font-family: 'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 14px;
            line-height: 1.55;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 28px 30px;
            box-shadow: 0 12px 32px rgb(15 23 42 / 0.07);
        }
        .top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 20px;
        }
        .brand-logo { height: 28px; width: auto; max-width: 150px; object-fit: contain; }
        .brand-name { font-size: 18px; font-weight: 800; color: var(--primary); }
        .lang-switch { display: flex; gap: 6px; }
        .lang-btn {
            padding: 4px 10px;
            border-radius: 6px;
            border: 1px solid var(--border);
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            color: var(--muted);
        }
        .lang-btn.active { border-color: var(--primary); color: var(--primary); background: #eef2ff; }
        .status-banner {
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .status-valid { background: var(--success-bg); border: 1px solid var(--success-border); color: var(--success); }
        .status-invalid { background: var(--danger-bg); border: 1px solid var(--danger-border); color: var(--danger); }
        .status-banner h1 { margin: 0 0 4px; font-size: 16px; font-weight: 700; }
        .status-banner p { margin: 0; font-size: 13px; }
        dl { margin: 0; display: grid; gap: 12px; }
        .fact {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eef1f6;
        }
        .fact:last-child { border-bottom: 0; padding-bottom: 0; }
        dt { color: var(--muted); font-size: 13px; }
        dd { margin: 0; font-weight: 600; text-align: right; word-break: break-word; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--primary); }
    </style>
</head>
<body>
    <main class="card">
        <div class="top-row">
            <div>
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $companyName }}" class="brand-logo">
                @else
                    <span class="brand-name">{{ $companyName }}</span>
                @endif
            </div>
            <div class="lang-switch">
                <a href="{{ $idUrl }}" class="lang-btn {{ $locale === 'id' ? 'active' : '' }}">ID</a>
                <a href="{{ $enUrl }}" class="lang-btn {{ $locale === 'en' ? 'active' : '' }}">EN</a>
            </div>
        </div>

        @if ($isValid)
            <div class="status-banner status-valid">
                <h1>{{ __('documents.verify_valid_title') }}</h1>
                <p>{{ __('documents.verify_valid_desc') }}</p>
            </div>
            <dl>
                <div class="fact">
                    <dt>{{ __('documents.field_issuer') }}</dt>
                    <dd>{{ $issuer }}</dd>
                </div>
                <div class="fact">
                    <dt>{{ __('documents.field_kind') }}</dt>
                    <dd>{{ $kind }}</dd>
                </div>
                <div class="fact">
                    <dt>{{ __('documents.field_number') }}</dt>
                    <dd class="mono">{{ $number }}</dd>
                </div>
                <div class="fact">
                    <dt>{{ __('documents.field_issued') }}</dt>
                    <dd>{{ $issued }}</dd>
                </div>
                @if (filled($status))
                    <div class="fact">
                        <dt>{{ __('documents.field_status') }}</dt>
                        <dd>{{ $status }}</dd>
                    </div>
                @endif
            </dl>
        @else
            <div class="status-banner status-invalid">
                <h1>{{ __('documents.verify_invalid_title') }}</h1>
                <p>{{ __('documents.verify_invalid_desc') }}</p>
            </div>
        @endif
    </main>
</body>
</html>
