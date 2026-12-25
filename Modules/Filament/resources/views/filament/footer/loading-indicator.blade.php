<div
    x-data="{ loading: false }"
    x-cloak
    x-show="loading"
    x-on:insure360-tab-loading.window="loading = $event.detail.loading"
    role="status"
    aria-live="polite"
    class="pointer-events-none fixed top-4 left-1/2 z-40 -translate-x-1/2">
    <div
        class="flex items-center gap-2 rounded-full bg-white px-4 py-2 text-sm text-gray-700 shadow ring-1 ring-gray-950/10 dark:bg-gray-900 dark:text-gray-200 dark:ring-white/10">
        <x-filament::loading-indicator class="h-4 w-4" />
        {{ __('filament-infrastructure::blade.loading') }}…
    </div>
</div>
<script>
    (() => {
        if (window.__insure360TabLoading) return;
        window.__insure360TabLoading = true;
        let pending = 0;
        let selected = null;
        let timer;
        let navigating = false;
        const finish = () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                if (pending || navigating) return;
                document.querySelectorAll('[data-tab-loading]').forEach((tab) => {
                    tab.removeAttribute('data-tab-loading');
                    tab.removeAttribute('aria-busy');
                });
                selected = null;
                window.dispatchEvent(new CustomEvent('insure360-tab-loading', { detail: { loading: false } }));
            }, 400);
        };
        document.addEventListener(
            'click',
            (event) => {
                const tab = event.target.closest?.('.fi-tabs-item');
                if (!tab || tab.matches('[disabled], [aria-disabled="true"]')) return;
                selected = tab;
                tab.setAttribute('data-tab-loading', '');
                tab.setAttribute('aria-busy', 'true');
                window.dispatchEvent(new CustomEvent('insure360-tab-loading', { detail: { loading: true } }));
                finish();
            },
            true,
        );
        const register = () => {
            if (!window.Livewire?.interceptRequest) return;
            window.Livewire.interceptRequest(({ onSend, onFinish }) => {
                onSend(() => {
                    pending++;
                    clearTimeout(timer);
                });
                onFinish(() => {
                    pending = Math.max(0, pending - 1);
                    if (selected) finish();
                });
            });
        };
        if (window.Livewire) register();
        else document.addEventListener('livewire:init', register, { once: true });
        document.addEventListener('livewire:navigating', () => {
            navigating = true;
        });
        document.addEventListener('livewire:navigated', () => {
            navigating = false;
            finish();
        });
        window.addEventListener('pageshow', () => {
            navigating = false;
            finish();
        });
    })();
</script>
