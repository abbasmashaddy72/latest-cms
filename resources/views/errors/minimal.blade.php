<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, follow" />
    <title>{{ $errorTitle ?? trim((string) View::yieldContent('title')) }}</title>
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
            width: min(36rem, 100%);
            padding: clamp(1.25rem, 5vw, 2.25rem);
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            background: white;
            box-shadow: 0 16px 48px #0f172a13;
            text-align: center;
        }
        .code {
            margin: 0;
            color: #1d4ed8;
            font-size: clamp(3.5rem, 17vw, 7rem);
            font-weight: 800;
            letter-spacing: -0.06em;
            line-height: 1;
        }
        h1 {
            margin: 1rem 0 0.5rem;
            font-size: clamp(1.25rem, 5vw, 1.6rem);
        }
        p {
            color: #475569;
            line-height: 1.6;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 0.75rem;
            margin-top: 1.5rem;
        }
        a,
        button,
        select {
            min-height: 2.75rem;
            border: 1px solid #cbd5e1;
            border-radius: 0.6rem;
            padding: 0.65rem 1rem;
            font: inherit;
        }
        a,
        button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #1d4ed8;
            color: white;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        a.secondary {
            background: white;
            color: #0f172a;
        }
        form {
            margin: 0;
        }
        .tenant-select {
            display: grid;
            gap: 0.5rem;
            margin-top: 1rem;
            text-align: left;
            font-size: 0.9rem;
        }
        .request {
            margin-top: 1.25rem;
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
            a.secondary,
            select {
                border-color: #475569;
                background: #0f172a;
                color: #f8fafc;
            }
        }
    </style>
</head>
<body>
    @php
        $code = $statusCode ?? (int) trim((string) View::yieldContent('code'));
        $title = $errorTitle ?? trim((string) View::yieldContent('message'));
        $description = $errorMessage ?? (__('http.statuses')[$code][1] ?? __('blade.minimal_again_description'));
        $requestId ??= request()->attributes->get('request_id');
    @endphp
    <main>
        <p class="code" aria-hidden="true">{{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $description }}</p>
        <div class="actions">
            <a href="/">{{ __('blade.go_home_label') }}</a>
        </div>
        @if (filled($requestId))
            <p class="request">{{ __('blade.403_reference_label', ['request_id' => $requestId]) }}</p>
        @endif
    </main>
</body>
</html>
