<x-filament-panels::page>
    <x-filament::section>{{ __('developer::blade.scheduler_history_scope_notice') }}</x-filament::section>
    {{ $this->content }} {{ $this->table }}
</x-filament-panels::page>
