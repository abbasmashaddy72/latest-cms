@php
    $page = \Livewire\Livewire::current();
    $panelUrl = \Filament\Facades\Filament::getCurrentPanel()?->getUrl();
    $showBack = app(\Modules\Filament\Navigation\BackNavigation::class)->shouldRender($page);
@endphp

@if ($panelUrl)
    {{-- Updated on every SPA page swap; used to reject external / other-panel history. --}}
    <span data-insure360-panel-root="{{ $panelUrl }}" hidden aria-hidden="true"></span>

    <script data-navigate-once>
        (() => {
            'use strict';

            // One listener set per tab, retained when Livewire swaps the page body.
            if (window.Insure360SpaBack) {
                return;
            }

            const STATE_KEY = '__insure360SpaBack';
            const BUTTON_SELECTOR = '[data-insure360-history-back]';
            let pendingNavigation = null;

            const panelRoot = () => document.querySelector('[data-insure360-panel-root]')?.dataset.insure360PanelRoot ?? null;

            const normalizedRoot = (raw) => {
                if (!raw) {
                    return null;
                }

                try {
                    const url = new URL(raw, window.location.href);
                    const path = url.pathname.replace(/\/+$/, '') || '/';

                    return { origin: url.origin, path, key: `${url.origin}${path}` };
                } catch {
                    return null;
                }
            };

            const withinPanel = (raw, panel = normalizedRoot(panelRoot())) => {
                if (!raw || !panel) {
                    return false;
                }

                try {
                    const url = new URL(raw, window.location.href);

                    return url.origin === panel.origin && (panel.path === '/' || url.pathname === panel.path || url.pathname.startsWith(`${panel.path}/`));
                } catch {
                    return false;
                }
            };

            const currentMarker = () => {
                const state = window.history.state;

                return state && typeof state === 'object' ? state[STATE_KEY] : null;
            };

            const recordPrevious = (previous, panel = normalizedRoot(panelRoot())) => {
                if (!panel || !withinPanel(previous, panel) || new URL(previous, window.location.href).href === window.location.href) {
                    return;
                }

                // Preserve Livewire's alpine.snapshotIdx / history state.
                const state = window.history.state;

                try {
                    window.history.replaceState(
                        {
                            ...(state && typeof state === 'object' ? state : {}),
                            [STATE_KEY]: { previous: new URL(previous, window.location.href).href, panel: panel.key },
                        },
                        '',
                        window.location.href,
                    );
                } catch {
                    // Restricted browsing contexts must not break page rendering.
                }
            };

            const canGoBack = () => {
                const panel = normalizedRoot(panelRoot());
                const marker = currentMarker();

                return Boolean(
                    panel &&
                    marker?.panel === panel.key &&
                    withinPanel(marker.previous, panel) &&
                    new URL(marker.previous, window.location.href).href !== window.location.href &&
                    window.history.length > 1,
                );
            };

            const refresh = () => {
                const enabled = canGoBack();

                document.querySelectorAll(BUTTON_SELECTOR).forEach((button) => {
                    button.style.display = enabled ? '' : 'none';
                    button.disabled = !enabled;
                });
            };

            const goBack = () => {
                if (!canGoBack()) {
                    refresh();
                    return;
                }

                window.history.back();
            };

            // A full-page navigation has a real Referer; an SPA visit does not.
            // Apply this fallback only on the initial document load, never after popstate.
            const previousFromFullNavigation = () => {
                if (currentMarker() || window.history.length <= 1) {
                    return;
                }

                if (withinPanel(document.referrer)) {
                    recordPrevious(document.referrer);
                }
            };

            // Fired before Livewire pushes the next history entry. Back/Forward
            // navigations have detail.history=true and already carry their marker.
            document.addEventListener('livewire:navigate', (event) => {
                const panel = normalizedRoot(panelRoot());
                const destination = event.detail?.url;

                pendingNavigation =
                    !event.detail?.history && panel && withinPanel(window.location.href, panel) && withinPanel(destination, panel)
                        ? { from: window.location.href, panel: panel.key }
                        : null;
            });

            // Executed on initial page load and after each Livewire page swap.
            document.addEventListener('livewire:navigated', () => {
                const panel = normalizedRoot(panelRoot());

                if (pendingNavigation && panel?.key === pendingNavigation.panel) {
                    recordPrevious(pendingNavigation.from, panel);
                }

                pendingNavigation = null;
                refresh();
            });

            document.addEventListener('click', (event) => {
                const button = event.target instanceof Element ? event.target.closest(BUTTON_SELECTOR) : null;

                if (!button) {
                    return;
                }

                event.preventDefault();
                goBack();
            });

            window.Insure360SpaBack = { canGoBack, goBack, refresh };

            previousFromFullNavigation();
            refresh();
        })();
    </script>

    @if ($showBack)
        <x-filament::button type="button" color="gray" icon="heroicon-o-arrow-left" size="sm" data-insure360-history-back style="display: none">
            {{ __('filament-infrastructure::actions.back') }}
        </x-filament::button>
    @endif
@endif
