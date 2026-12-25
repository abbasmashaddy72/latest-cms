<table class="w-full border-collapse text-sm">
    @php
        $chunkSize = $chunkSize ?? 2;

        $widthClasses = [
            1 => 'w-full',
            2 => 'w-1/2',
            3 => 'w-1/3',
            4 => 'w-1/4',
            5 => 'w-1/5',
            6 => 'w-1/6',
            12 => 'w-1/12',
        ];

        $cellClass = $widthClasses[$chunkSize] ?? 'w-1/2';
    @endphp

    @foreach ($data->chunk($chunkSize) as $chunk)
        <tr>
            @foreach ($chunk as $label => $value)
                <td class="align-top font-semibold text-gray-800">{{ $label }}: <span class="pr-2 font-medium text-gray-700">{{ $value }}</span></td>
            @endforeach

            @php
                $remainingCells = $chunkSize - $chunk->count();
            @endphp

            @if ($remainingCells > 0)
                <td colspan="{{ $remainingCells }}"></td>
            @endif
        </tr>
    @endforeach
</table>
