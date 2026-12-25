<div class="mt-2">
    @if (!empty($headers) && count($headers))
        <table class="w-full table-auto overflow-hidden rounded-lg border border-gray-300 text-xs">
            <thead class="bg-gray-100">
                <tr>
                    @foreach ($headers as $header)
                        <th class="border-b border-gray-300 px-2 py-1 text-left font-medium text-gray-700">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @if (!empty($rows) && count($rows))
                    @foreach ($rows as $row)
                        <tr class="odd:bg-white even:bg-gray-50">
                            @foreach ($row as $key => $cell)
                                {{-- Check if this is the Description field --}}
                                @if ($key === 'description')
                                    @continue
                                @endif
                                <td class="border-t border-gray-300 px-2 py-1 text-gray-700">{{ $cell }}</td>
                            @endforeach
                        </tr>
                        {{-- Add a full-width row for the description --}}
                        @if (!empty($row['description']))
                            <tr class="odd:bg-white even:bg-gray-50">
                                <td colspan="{{ count($headers) }}" class="border-t border-gray-300 px-2 py-1 text-gray-600">
                                    <strong>{{ __('base::blade.table_description_label') }}</strong> {{ $row['description'] }}
                                </td>
                            </tr>
                        @endif
                    @endforeach
                @else
                    <tr>
                        <td
                            colspan="{{ count($headers) }}"
                            class="border-t border-gray-300 px-2 py-1 text-center text-gray-500">{{ __('base::blade.no_data_available_label') }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @else
        <p class="text-center text-xs text-gray-500">{{ __('base::blade.table_data_description') }}</p>
    @endif
</div>
