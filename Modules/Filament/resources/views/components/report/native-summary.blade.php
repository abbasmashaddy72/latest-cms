@if ($reportSummary ?? [])
    <div class="flex flex-wrap gap-4 p-4 text-sm" aria-label="{{ __('filament-infrastructure::blade.summary') }}">
        @foreach ($reportDefinitions as $column)
            @if (array_key_exists($column['field'], $reportSummary))
                <span>{{ $column['label'] }}: <strong>{{ $reportSummary[$column['field']] }}</strong></span>
            @endif
        @endforeach
    </div>
@endif
@if (collect($reportDefinitions)->contains(fn(array $column): bool => ($column['summary'] ?? null) === 'sum'))
    <div class="flex flex-wrap gap-4 p-4 text-sm" aria-label="{{ __('filament-infrastructure::blade.summary') }}">
        @foreach ($reportDefinitions as $column)
            @if (($column['summary'] ?? null) === 'sum')
                @php
                    $values = $reportDataRows->pluck($column['field'])->filter(fn($value): bool => is_numeric($value))->map(fn($value): string => (string) $value)->all();
                    $total = \Modules\Base\Support\MoneyHelpers::add(...$values);
                @endphp
                <span>{{ $column['label'] }}: <strong>{{ \Modules\Base\Support\MoneyHelpers::numberToIndianFormat($total, 2) }}</strong></span>
            @endif
        @endforeach
    </div>
@endif
