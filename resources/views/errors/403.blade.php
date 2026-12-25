<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ __('blade.403_permission_label') }}</title>
    <style>
        :root {
            color-scheme: light dark;
            font-family: ui-sans-serif, system-ui, sans-serif;
        }
        * {
            box-sizing: border-box;
        }
        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            padding: 1rem;
            background: #f1f5f9;
            color: #0f172a;
        }
        main {
            width: min(40rem, 100%);
            padding: clamp(1.25rem, 5vw, 2.25rem);
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            background: white;
            box-shadow: 0 16px 48px #0f172a13;
        }
        .pill {
            display: inline-block;
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
            background: #fffbeb;
            color: #92400e;
            font-size: 0.75rem;
            font-weight: 700;
        }
        h1 {
            margin: 1.25rem 0 0.5rem;
            font-size: clamp(1.5rem, 6vw, 2rem);
            letter-spacing: -0.025em;
        }
        p {
            color: #475569;
            line-height: 1.6;
        }
        nav {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-top: 1.5rem;
        }
        a {
            display: inline-flex;
            min-height: 2.75rem;
            align-items: center;
            justify-content: center;
            border-radius: 0.6rem;
            padding: 0.65rem 1rem;
            background: #1d4ed8;
            color: white;
            font-weight: 600;
            text-decoration: none;
        }
        a.secondary {
            border: 1px solid #cbd5e1;
            background: white;
            color: #0f172a;
        }
        .request {
            margin-top: 1rem;
            font-size: 0.8rem;
            color: #64748b;
            overflow-wrap: anywhere;
        }
        @media (prefers-color-scheme: dark) {
            body {
                background: #0f172a;
                color: #f8fafc;
            }
            main {
                border-color: #334155;
                background: #1e293b;
            }
            p,
            .request {
                color: #cbd5e1;
            }
            a.secondary {
                border-color: #475569;
                background: #0f172a;
                color: #f8fafc;
            }
        }
    </style>
</head>
<body>
    <main>
        <span class="pill">{{ __('blade.permission_required_label') }}</span>
        <h1>{{ __('blade.403_action_description') }}</h1>
        <p>{{ __('blade.403_access_description') }}</p>
        <nav aria-label="{{ __('blade.recovery_options_label') }}">
            <a href="{{ url('/') }}">{{ __('blade.403_go_label') }}</a>
            <a class="secondary" href="javascript:history.back()">{{ __('blade.go_back_label') }}</a>
        </nav>
        @if (filled($requestId ?? null))
            <p class="request">{{ __('blade.403_reference_label', ['request_id' => $requestId]) }}</p>
        @endif
    </main>
</body>
</html>
