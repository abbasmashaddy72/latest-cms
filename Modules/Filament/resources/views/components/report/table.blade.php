@props ([
    'columns' => [],
    'rows' => [],
    'emptyMessage' => 'No records found.',
    'hiddenColumns' => [],
    'summary' => [],
])

@php
    $nativeRows = collect($rows)
        ->map(function ($row) use ($columns): array {
            $record = is_array($row) ? $row : ($row instanceof \Illuminate\Contracts\Support\Arrayable ? $row->toArray() : (array) $row);
            $cells = [];
            foreach ($columns as $column) {
                data_set($cells, $column['field'], data_get($record, $column['field']));
            }
            if (isset($record['_row_class'])) {
                $cells['_row_class'] = $record['_row_class'];
            }
            return $cells;
        })
        ->all();
    $nativeKey = 'report-table-' . hash('sha256', json_encode([$columns, $nativeRows, $hiddenColumns, $summary], JSON_THROW_ON_ERROR));
@endphp
@livewire (\Modules\Filament\Widgets\ReportTable::class,
    ['reportColumns' => $columns, 'reportRows' => $nativeRows, 'hiddenColumns' => $hiddenColumns, 'emptyMessage' => $emptyMessage, 'reportSummary' => $summary],
    key($nativeKey))
