{{-- translation-check-ignore --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="referrer" content="no-referrer" />
    <title>Local exception details</title>
</head>
<body>
    <main>
        <h1>Local exception details</h1>
        @if ($snapshot['reconstructed'] ?? false)
            <p>Recovered from the diagnostic log. The original exception page was unavailable.</p>
        @endif
        <dl>
            <dt>Original HTTP status</dt>
            <dd>{{ $snapshot['status'] }}</dd>
            <dt>Request reference</dt>
            <dd>{{ $snapshot['request_id'] ?? 'Unavailable' }}</dd>
            <dt>Exception</dt>
            <dd><code>{{ $snapshot['diagnostics']['exception_class'] }}</code></dd>
            <dt>Cause</dt>
            <dd>
                {{
                    match ($snapshot['diagnostics']['error_category']) {
                        'database.missing_table' => 'The database query referenced a table that does not exist.',
                        'database.unknown_column' => 'The database query referenced a column that does not exist.',
                        default => '',
                    }
                }}
                <code>{{ $snapshot['diagnostics']['error_category'] }}</code>
            </dd>
            @if (isset($snapshot['diagnostics']['sqlstate']))
                <dt>SQLSTATE</dt>
                <dd><code>{{ $snapshot['diagnostics']['sqlstate'] }}</code></dd>
            @endif
            @if (isset($snapshot['diagnostics']['technical_symbol']))
                <dt>Identifier</dt>
                <dd><code>{{ $snapshot['diagnostics']['technical_symbol'] }}</code></dd>
            @endif
            @if (isset($snapshot['diagnostics']['source_file']))
                <dt>Exception location</dt>
                <dd><code>{{ $snapshot['diagnostics']['source_file'] }}:{{ $snapshot['diagnostics']['source_line'] }}</code></dd>
            @endif
        </dl>
        @if (!empty($snapshot['trace']))
            <h2>Call locations</h2>
            <ol>
                @foreach ($snapshot['trace'] as $frame)
                    <li>
                        <code>{{ $frame['class'] ?? '' }}{{ !empty($frame['class']) && !empty($frame['function']) ? '::' : '' }}{{ $frame['function'] ?? '' }}</code>
                        @if (!empty($frame['file']))
                            <code>{{ $frame['file'] }}:{{ $frame['line'] ?? '' }}</code>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </main>
</body>
</html>
