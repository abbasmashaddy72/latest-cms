@php
    $itemActive = isset($item['active_path']) && request()->is($item['active_path']);
@endphp
<a
    class="fi-internal-mobile-nav__item {{ $itemActive ? 'fi-internal-mobile-nav__item--active' : '' }}"
    href="{{ $item['url'] }}"
    wire:navigate
    @if ($itemActive) aria-current="page" @endif>
    <x-filament::icon :icon="$item['icon'] ?? 'heroicon-o-squares-2x2'" class="fi-internal-mobile-nav__icon" />
    <span>{{ __($item['label']) }}</span>
</a>
