<div
    x-data="{
    open: false, busy: false, device: 'desktop', full: false, error: '', timer: null,
    async refresh() {
        if (!this.open || this.busy) return;
        this.busy = true; this.error = '';
        try {
            const html = await $wire.renderUnsavedPreview();
            if (typeof html !== 'string' || !html.includes('website-app')) {
                throw new Error('The preview did not return a rendered website.');
            }
            this.$refs.frame.srcdoc = html;
        } catch (e) {
            this.error = {{ \Illuminate\Support\Js::from(__('cms::labels.website.preview_failed')) }} + (e?.message ? ': ' + e.message : '');
        }
        finally { this.busy = false; }
    },
    show() { this.open = true; this.$nextTick(() => this.refresh()); },
    close() { this.open = false; this.$refs.trigger.focus(); }
}"
    x-init="
        const root = $el.closest('[wire\\:id]');
        const update = () => {
            if (open) {
                clearTimeout(timer);
                timer = setTimeout(() => refresh(), 800);
            }
        };
        root?.addEventListener('input', update);
        root?.addEventListener('change', update);
    "
    @cms-preview-open.window="show()"
    @keydown.escape.window="if (open) close();">
    <button
        x-ref="trigger"
        type="button"
        @click="show()"
        class="bg-primary-600 fixed top-1/2 right-0 z-40 rounded-l-xl px-4 py-3 font-semibold text-white shadow-xl"
        style="position: fixed; right: 0; top: 50%; z-index: 40"
        data-preview-trigger>
        {{ __('cms::actions.website.preview') }}
    </button>
    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            class="fixed inset-0 z-50 bg-gray-950/80"
            :class="full ? 'p-0' : 'p-3 md:p-6'"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('cms::actions.website.preview') }}"
            x-trap.inert.noscroll="open"
            @click.self="close()"
            style="z-index: 9999">
            <div class="flex h-full flex-col overflow-hidden rounded-xl bg-white shadow-2xl dark:bg-gray-900" :class="full ? '!rounded-none' : 'mx-auto max-w-screen-2xl'">
                <div class="flex flex-wrap items-center gap-3 border-b p-3 dark:border-gray-700">
                    <strong>{{ __('cms::labels.website.unsaved_preview') }}</strong>
                    <select x-model="device" class="rounded-lg border-gray-300 text-sm text-gray-950" aria-label="{{ __('cms::labels.website.device') }}">
                        <option value="desktop">{{ __('cms::labels.website.desktop') }}</option>
                        <option value="tablet">{{ __('cms::labels.website.tablet') }}</option>
                        <option value="mobile">{{ __('cms::labels.website.mobile') }}</option>
                    </select>
                    <x-filament::button color="gray" size="sm" x-on:click="full = !full">{{ __('cms::labels.website.full_screen') }}</x-filament::button>
                    <x-filament::button size="sm" x-on:click="refresh()" x-bind:disabled="busy">{{ __('cms::labels.website.refresh') }}</x-filament::button>
                    <span x-show="busy" role="status">{{ __('cms::labels.website.loading') }}</span>
                    <x-filament::button color="gray" class="ms-auto" size="sm" x-on:click="close()">{{ __('cms::actions.website.close') }}</x-filament::button>
                </div>
                <p x-show="error" x-text="error" role="alert" class="text-danger-600 p-3"></p>
                <div class="flex flex-1 justify-center overflow-auto bg-gray-200 p-2" style="min-height: 0">
                    <iframe
                        x-ref="frame"
                        title="{{ __('cms::actions.website.preview') }}"
                        sandbox="allow-scripts allow-same-origin"
                        referrerpolicy="same-origin"
                        class="h-full border-0 bg-white shadow"
                        style="height: 100%; min-height: 70vh"
                        :style="'width:' + (device === 'mobile' ? '390px' : device === 'tablet' ? '820px' : '100%')"
                        data-website-preview></iframe>
                </div>
            </div>
        </div>
    </template>
</div>
