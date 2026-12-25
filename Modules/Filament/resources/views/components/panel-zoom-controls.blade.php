<div
    x-data="{
        steps: [67, 75, 80, 90, 100, 110, 125, 150],
        value: 100,
        suggestion: false,
        key: 'insure360:panel-zoom:v1:' + {{ \Illuminate\Support\Js::from($storageKey) }},
        init() {
            try {
                const stored = Number(localStorage.getItem(this.key));
                if (this.steps.includes(stored)) this.value = stored;
            } catch (e) {}
            this.apply();
            this.suggestion = this.value === 100 && window.innerWidth <= 1280 && window.devicePixelRatio >= 1.25;
        },
        apply() {
            document.documentElement.style.zoom = this.value / 100;
            try { localStorage.setItem(this.key, String(this.value)); } catch (e) {}
        },
        setZoom(value) {
            if (!this.steps.includes(value)) return;
            this.value = value;
            this.apply();
            this.suggestion = false;
        },
        zoomOut() {
            const current = this.steps.indexOf(this.value);
            if (current > 0) this.setZoom(this.steps[current - 1]);
        },
        zoomIn() {
            const current = this.steps.indexOf(this.value);
            if (current < this.steps.length - 1) this.setZoom(this.steps[current + 1]);
        }
    }"
    class="space-y-4">
    <div class="flex items-center justify-center gap-3">
        <x-filament::button
            type="button"
            color="gray"
            class="min-h-11 min-w-11"
            icon="heroicon-o-minus"
            aria-label="{{ __('filament-infrastructure::blade.panel_zoom_display_label') }}"
            x-on:click="zoomOut()"
            x-bind:disabled="value <= 67" />
        <x-filament::button
            type="button"
            color="primary"
            class="min-h-11 min-w-20 tabular-nums"
            aria-label="{{ __('filament-infrastructure::blade.reset_zoom_label') }}"
            x-on:click="setZoom(100)"
            x-text="value + '%'" />
        <x-filament::button
            type="button"
            color="gray"
            class="min-h-11 min-w-11"
            icon="heroicon-o-plus"
            aria-label="{{ __('filament-infrastructure::blade.panel_zoom_label') }}"
            x-on:click="zoomIn()"
            x-bind:disabled="value >= 150" />
    </div>

    <p class="text-center text-sm text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::blade.panel_zoom_adjust_description') }}</p>

    <div x-show="suggestion" x-cloak class="flex justify-center">
        <x-filament::button type="button" color="gray" size="sm" x-on:click="setZoom(80)"> {{ __('filament-infrastructure::blade.panel_zoom_compact_label') }} </x-filament::button>
    </div>
</div>
