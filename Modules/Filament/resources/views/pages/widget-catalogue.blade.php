<x-filament-panels::page>
    <div class="space-y-6">
        @if (count($dashboardChoices = $this->dashboardChoices()) > 1)
            <x-filament::tabs>
                @foreach ($dashboardChoices as $id => $choice)
                    <x-filament::tabs.item tag="a" :href="$choice['url']" :active="$dashboard === $id" wire:key="catalogue-tab-{{ $id }}">
                        {{ $choice['label'] }}
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        @endif
        {{-- Dashboard layout scope --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ __('filament-infrastructure::blade.widget_layout_preferences') }}
            </x-slot>

            <x-slot name="description">
                {{ __('filament-infrastructure::blade.widget_layout_priority_help') }}
            </x-slot>

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="button" :color="$scope === 'personal' ? 'primary' : 'gray'" wire:click="changeScope('personal')">
                    {{ __('filament-infrastructure::blade.widget_my_dashboard') }}
                </x-filament::button>

                @if ($this->canManageGlobalLayout())
                    <x-filament::button type="button" :color="$scope === 'global' ? 'primary' : 'gray'" wire:click="changeScope('global')">
                        {{ __('filament-infrastructure::blade.widget_global_defaults') }}
                    </x-filament::button>
                @endif
            </div>
        </x-filament::section>

        <form wire:submit="saveLayout" class="space-y-6">
            {{-- Main layout: 6 columns --}}
            <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-6">
                {{-- Available widgets: 4/6 width, 3 cards per row --}}
                <div class="min-w-0 xl:col-span-4">
                    <x-filament::section>
                        <x-slot name="heading">
                            {{ __('filament-infrastructure::blade.available_dashboard_widgets') }}
                        </x-slot>

                        <x-slot name="description">
                            {{ __('filament-infrastructure::blade.dashboard_widget_selection_help') }}
                        </x-slot>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            @forelse ($catalogue as $id => $entry)
                                <div wire:key="widget-catalogue-{{ $id }}" class="flex min-w-0 flex-col gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                                    <label class="flex cursor-pointer items-start gap-3">
                                        <input
                                            type="checkbox"
                                            wire:model.live="selected"
                                            value="{{ $id }}"
                                            class="text-primary-600 focus:ring-primary-600 mt-1 rounded border-gray-300"
                                            @disabled (!$this->canEditScope()) />

                                        <span class="min-w-0 text-sm font-medium break-words text-gray-950 dark:text-white">{{ $entry['definition']->getLabel() }}</span>
                                    </label>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-filament::badge color="gray"> {{ $entry['owner'] }} </x-filament::badge>

                                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::blade.refresh_every_label', ['seconds' => $entry['definition']->refreshSeconds]) }}</span>
                                    </div>

                                    <div class="mt-auto pt-2">
                                        <x-filament::button
                                            type="button"
                                            size="sm"
                                            icon="heroicon-o-eye"
                                            :color="$preview === $id ? 'primary' : 'gray'"
                                            wire:click="previewWidget('{{ $id }}')"
                                            wire:loading.attr="disabled"
                                            wire:target="previewWidget">
                                            {{ __('filament-infrastructure::blade.widget_catalogue_preview') }}
                                        </x-filament::button>
                                    </div>
                                </div>
                            @empty
                                <p class="text-sm text-gray-500 sm:col-span-2 lg:col-span-3 dark:text-gray-400">{{ __('filament-infrastructure::blade.no_widgets_are_available') }}</p>
                            @endforelse
                        </div>
                    </x-filament::section>
                </div>

                {{-- Widget order: 2/6 width --}}
                <div class="min-w-0 xl:col-span-2">
                    <x-filament::section>
                        <x-slot name="heading">
                            {{ __('filament-infrastructure::blade.widget_widget_order') }}
                        </x-slot>

                        <x-slot name="description">
                            {{ __('filament-infrastructure::blade.arrange_selected_widgets_in') }}
                        </x-slot>

                        <ol aria-label="{{ __('filament-infrastructure::blade.widget_order_label') }}" class="space-y-2">
                            @forelse ($selected as $index => $id)
                                @if (isset($catalogue[$id]))
                                    <li
                                        wire:key="selected-widget-{{ $id }}"
                                        class="flex min-w-0 items-center justify-between gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                        <div class="flex min-w-0 flex-1 items-center gap-2">
                                            <span class="text-xs text-gray-400 tabular-nums">{{ $index + 1 }}.</span>

                                            <span class="min-w-0 text-sm font-medium break-words text-gray-950 dark:text-white">{{ $catalogue[$id]['definition']->getLabel() }}</span>
                                        </div>

                                        @if ($this->canEditScope())
                                            <div class="flex shrink-0 items-center gap-1">
                                                <x-filament::icon-button
                                                    type="button"
                                                    icon="heroicon-o-arrow-up"
                                                    color="gray"
                                                    wire:click="moveWidget('{{ $id }}', -1)"
                                                    wire:loading.attr="disabled"
                                                    :disabled="$index === 0"
                                                    :label="__('filament-infrastructure::blade.move_earlier_label', ['value_1' => $catalogue[$id]['definition']->getLabel()])" />

                                                <x-filament::icon-button
                                                    type="button"
                                                    icon="heroicon-o-arrow-down"
                                                    color="gray"
                                                    wire:click="moveWidget('{{ $id }}', 1)"
                                                    wire:loading.attr="disabled"
                                                    :disabled="$index === count($selected) - 1"
                                                    :label="__('filament-infrastructure::blade.move_later_label', ['value_1' => $catalogue[$id]['definition']->getLabel()])" />
                                            </div>
                                        @endif
                                    </li>
                                @endif
                            @empty
                                <li class="text-sm text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::blade.no_widgets_selected') }}</li>
                            @endforelse
                        </ol>

                        @if ($this->canEditScope())
                            <div class="mt-5 flex flex-wrap gap-3">
                                <x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled" wire:target="saveLayout">
                                    {{ __('filament-infrastructure::blade.widget_catalogue_save') }} {{
                                        $scope === 'global'
                                            ? __('filament-infrastructure::blade.global_defaults_label')
                                            : __('filament-infrastructure::blade.my_layout_label')
                                    }}
                                </x-filament::button>

                                <x-filament::button
                                    type="button"
                                    color="gray"
                                    icon="heroicon-o-arrow-path"
                                    wire:click="resetLayout"
                                    wire:confirm="Reset the selected scope to its defaults?"
                                    wire:loading.attr="disabled"
                                    wire:target="resetLayout">
                                    {{ __('filament-infrastructure::blade.widget_catalogue_reset') }}
                                </x-filament::button>
                            </div>
                        @endif
                    </x-filament::section>
                </div>
            </div>

            @error ('selected')
                <p role="alert" class="text-danger-600 text-sm">{{ $message }}</p>
            @enderror

            @error ('ids')
                <p role="alert" class="text-danger-600 text-sm">{{ $message }}</p>
            @enderror
        </form>

        {{-- Full-width widget preview --}}
        <x-filament::section>
            <x-slot name="heading">
                {{ __('filament-infrastructure::blade.live_widget_preview') }}
            </x-slot>

            <x-slot name="description">
                {{ __('filament-infrastructure::blade.preview_an_individual_widget') }}
            </x-slot>

            @if ($previewWidgets !== [])
                <div wire:key="widget-preview-{{ $preview }}" class="w-full min-w-0 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $previewLabel }}</span>

                        <x-filament::icon-button
                            type="button"
                            icon="heroicon-o-x-mark"
                            color="gray"
                            wire:click="clearPreview"
                            label="{{ __('filament-infrastructure::blade.close_preview_label') }}" />
                    </div>

                    <div class="w-full min-w-0">
                        <div wire:key="widget-preview-{{ $this->preview }}">
                            <x-filament-widgets::widgets :widgets="$previewWidgets" :columns="1" />
                        </div>
                    </div>
                </div>
            @elseif ($preview !== null)
                <div class="space-y-3">
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::blade.widget_availability_failure_notice') }}</p>

                    <x-filament::button type="button" size="sm" color="gray" wire:click="clearPreview">
                        {{ __('filament-infrastructure::blade.widget_clear_preview') }}
                    </x-filament::button>
                </div>
            @else
                <div class="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-gray-300 px-4 py-10 text-center dark:border-gray-700">
                    <x-heroicon-o-eye class="h-8 w-8 text-gray-400" />

                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::blade.select_a_widget_or') }}</p>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
