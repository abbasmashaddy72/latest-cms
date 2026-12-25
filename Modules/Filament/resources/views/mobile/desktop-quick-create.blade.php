@php
    use Filament\Facades\Filament;
    use Filament\Support\Facades\FilamentView;
    use Modules\Filament\Support\MobileUi;

    $panel = Filament::getCurrentPanel();
@endphp

@if ($panel && MobileUi::hasQuickCreate($panel) && auth($panel->getAuthGuard())->check())
    <div class="fi-internal-mobile-desktop-create">{{ FilamentView::renderHook(MobileUi::QUICK_CREATE_HOOK) }}</div>
@endif
