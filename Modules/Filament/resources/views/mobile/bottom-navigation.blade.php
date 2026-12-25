@php
    use Filament\Facades\Filament;
    use Modules\Filament\Support\MobileUi;

    $panel = Filament::getCurrentPanel();
    $show = $panel && MobileUi::enabledFor($panel) && auth($panel->getAuthGuard())->check();
@endphp

@if ($show)
    @php
        $dashboardUrl = $panel->getUrl();
        $dashboardActive = rtrim(url()->current(), '/') === rtrim($dashboardUrl, '/');
        $showCreate = MobileUi::hasQuickCreate($panel);
    @endphp
    <nav class="fi-internal-mobile-nav" aria-label="{{ __('Mobile navigation') }}" x-data>
        <a
            class="fi-internal-mobile-nav__item {{ $dashboardActive ? 'fi-internal-mobile-nav__item--active' : '' }}"
            href="{{ $dashboardUrl }}"
            wire:navigate
            @if ($dashboardActive) aria-current="page" @endif>
            <x-filament::icon icon="heroicon-o-home" class="fi-internal-mobile-nav__icon" />
            <span>{{ __('Dashboard') }}</span>
        </a>

        @foreach (MobileUi::additionalItems($panel) as $item)
            @include ('filament-infrastructure::mobile.link', ['item' => $item])
        @endforeach

        @if ($showCreate)
            <div
                class="fi-internal-mobile-nav__item fi-internal-mobile-nav__create"
                x-on:click="if (!$event.target.closest('button')) $el.querySelector('.quick-create-component .fi-dropdown-trigger > button')?.click();">
                @livewire ('quick-create-menu', [], key('mobile-quick-create-' . $panel->getId()))
                <span class="fi-internal-mobile-nav__label" aria-hidden="true">{{ __('Create') }}</span>
            </div>
        @endif

        @foreach (MobileUi::additionalItems($panel, 'after') as $item)
            @include ('filament-infrastructure::mobile.link', ['item' => $item])
        @endforeach

        <button
            type="button"
            class="fi-internal-mobile-nav__item"
            x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()"
            x-bind:aria-expanded="$store.sidebar.isOpen"
            aria-label="{{ __('Open menu') }}">
            <x-filament::icon icon="heroicon-o-bars-3" class="fi-internal-mobile-nav__icon" />
            <span>{{ __('Menu') }}</span>
        </button>
    </nav>
@endif
