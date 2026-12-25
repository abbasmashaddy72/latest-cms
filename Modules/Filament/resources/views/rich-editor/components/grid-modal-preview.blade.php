@php
    $columns = max(2, min(12, (int) $get('columns')));
    $asymmetric = (bool) $get('asymmetric');
@endphp

<div class="rounded-lg bg-gray-100 p-4 dark:bg-gray-950">
    <div class="grid gap-4" style="grid-template-columns: repeat({{ $columns }}, minmax(0, 1fr))">
        @if ($asymmetric)
            @foreach (['asymmetric_left', 'asymmetric_right'] as $side)
                <div
                    class="rounded-lg border border-dashed border-gray-400 bg-gray-300 p-0.5 text-center dark:border-gray-600 dark:bg-gray-800"
                    style="grid-column: span {{ max(1, min(12, (int) $get($side))) }};">
                    {{ $loop->iteration }}
                </div>
            @endforeach
        @else
            @foreach (range(1, $columns) as $column)
                <div class="rounded-lg border border-dashed border-gray-400 bg-gray-300 p-0.5 text-center dark:border-gray-600 dark:bg-gray-800">{{ $column }}</div>
            @endforeach
        @endif
    </div>
</div>
