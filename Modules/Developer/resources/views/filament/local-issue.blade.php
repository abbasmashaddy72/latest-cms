<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ __('developer::actions.open_local_error') }} #{{ $record->getKey() }}</title>
    <style>
        :root {
            color-scheme: light dark;
        }
        body {
            margin: 2rem auto;
            max-width: 72rem;
            padding: 0 1rem;
            font:
                1rem/1.5 system-ui,
                sans-serif;
        }
        dl {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr));
            gap: 0.75rem;
        }
        dd {
            margin-left: 0;
            overflow-wrap: anywhere;
        }
        dt {
            font-weight: 600;
        }
        details {
            padding: 0.75rem 0;
        }
        summary {
            cursor: pointer;
        }
        table {
            text-align: start;
            overflow-wrap: anywhere;
        }
        pre {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
    </style>
</head>
<body>
    <main>
        <h1>{{ __('developer::labels.evidence') }} #{{ $record->getKey() }}</h1>
        <p>{{ $record->operation }} · {{ $observedAt }}</p>
        @if ($originalUrl)
            <p><a href="{{ $originalUrl }}">{{ __('developer::actions.open_original_error') }}</a></p>
        @endif
        @include ('developer::filament.issue-evidence', ['getState' => fn(): array => $evidence])
    </main>
</body>
</html>
