<x-filament-panels::page>
    <x-filament::section heading="{{ __('developer::blade.authorization_decision_heading') }}">
        <p class="mb-4 text-sm">{{ __('developer::blade.permission_inspector_access_help') }}</p>
        <form wire:submit="inspect" class="space-y-4">
            {{ $this->form }}
            <x-filament::button type="submit">{{ __('developer::blade.permission_inspect_decision') }}</x-filament::button>
        </form>
    </x-filament::section>
    @if ($decision)
        <x-filament::section heading="{{ __('developer::blade.permission_result_heading') }}">
            <pre class="text-sm break-all whitespace-pre-wrap">{{ json_encode($decision, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </x-filament::section>
    @endif
</x-filament-panels::page>
