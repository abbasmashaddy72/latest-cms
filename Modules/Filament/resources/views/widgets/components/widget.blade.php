<div {{ $attributes->gridColumn($this->getColumnSpan(), $this->getColumnStart())->class(['fi-wi-widget min-w-0']) }}>
    @php
        try {
            $widgetHelp = app(\Modules\Filament\Help\PageHelpRegistry::class)->forScopes([$this::class]);
        } catch (\Throwable $exception) {
            report($exception);
            $widgetHelp = null;
        }
    @endphp
    @if ($widgetHelp)
        <div class="flex justify-end pb-1">
            @include ('filament-infrastructure::help.page-help', ['help' => $widgetHelp])
        </div>
    @endif
    {{ $slot }}
</div>
