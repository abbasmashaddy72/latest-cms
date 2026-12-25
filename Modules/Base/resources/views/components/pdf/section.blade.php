<div class="mt-2 @if ($bordered ?? false) border border-blue-600 rounded-lg p-2 @endif">
    @isset ($title)
        <h2 class="border-b border-gray-300 pb-1 text-base font-semibold text-gray-700">{{ $title }}</h2>
    @endisset
    <div class="mt-2 table w-full text-xs text-gray-600">{{ $slot }}</div>
</div>
