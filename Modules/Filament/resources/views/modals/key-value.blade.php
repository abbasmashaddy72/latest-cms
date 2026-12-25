<div>
    <x-filament::modal id="statistics-detail" width="3xl" :heading="$title" sticky-header teleport="body" wire:ignore.self>
        <div class="max-h-[60vh] space-y-3 overflow-y-auto">
            @forelse ($data as $key => $value)
                @include ('filament-infrastructure::modals.data-item', ['key' => $key, 'value' => $value])
            @empty
                <p class="py-8 text-center text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::actions.modal.empty') }}</p>
            @endforelse
        </div>
    </x-filament::modal>
</div>
