(() => {
    if (window.Insure360Diagnostics) return;
    let events = 0;
    const configuration = () => window.Insure360DiagnosticConfig || {};
    const ranks = {
        debug: 100,
        info: 200,
        notice: 250,
        warning: 300,
        error: 400,
        critical: 500,
        alert: 550,
        emergency: 600,
    };
    const setting = (module, feature, event) => {
        const node = configuration().modules?.[module]?.[feature];
        return event && node?.events?.[event] ? node.events[event] : node;
    };
    const enabled = (module, feature, event = null) => setting(module, feature, event)?.enabled === true;
    const emit = (module, feature, event, level = 'debug', metadata = {}) => {
        const config = configuration();
        if (!enabled(module, feature, event) || events >= config.maxEvents || !/^[a-z0-9_.-]{1,100}$/.test(event))
            return;
        const threshold = ranks[setting(module, feature, event)?.level || 'debug'];
        if (threshold === undefined || (ranks[level] ?? 0) < threshold) return;
        const safe = {};
        for (const key of ['status', 'duration_ms']) {
            if (Number.isFinite(metadata[key])) safe[key] = metadata[key];
        }
        const requestId = metadata.request_id || config.request_id;
        if (typeof requestId === 'string' && /^[a-f0-9-]{36}$/.test(requestId)) safe.request_id = requestId;
        if (typeof config.panel === 'string' && /^[a-z0-9_-]{1,64}$/.test(config.panel)) safe.panel = config.panel;
        events++;
        const method =
            { debug: 'debug', info: 'info', notice: 'info', warning: 'warn', error: 'error' }[level] || 'debug';
        console[method]('[Insure360]', {
            event,
            module,
            category: `frontend.${feature}`,
            outcome: /failed|error|rejected/.test(event) ? 'failed' : 'observed',
            ...safe,
        });
    };
    window.Insure360Diagnostics = Object.freeze({ enabled, emit });
    document.addEventListener('livewire:navigated', () => {
        events = 0;
        observeRequests();
    });
    window.addEventListener('error', (event) => {
        const module = configuration().module;
        // Alpine expression errors are handled once, without recording the expression.
        if (event.error?.expression !== undefined) emit(module, 'alpine', 'alpine.expression_failed', 'error');
        else emit(module, 'javascript', 'browser.error', 'error');
    });
    window.addEventListener('unhandledrejection', () =>
        emit(configuration().module, 'javascript', 'browser.promise_rejected', 'error'),
    );
    document.addEventListener('alpine:initialized', () => emit(configuration().module, 'alpine', 'alpine.initialized'));
    const moduleFor = (component) => {
        const owner = component?.effects?.insure360Diagnostics?.module;
        if (configuration().modules?.[owner]) return owner;
        const name = component?.name || component?.snapshot?.memo?.name || '';
        const prefix = name.split('.')[0].toLowerCase().replaceAll('-', '');
        const module = configuration().aliases?.[prefix] || prefix;
        return configuration().modules?.[module] ? module : configuration().module;
    };
    const registerLivewire = () => {
        if (registerLivewire.registered || !window.Livewire) return;
        registerLivewire.registered = true;
        window.Livewire.hook('commit', ({ component, succeed, fail }) => {
            const module = moduleFor(component);
            const start = performance.now();
            succeed(({ effects }) =>
                emit(effects?.insure360Diagnostics?.module || module, 'livewire', 'livewire.response', 'debug', {
                    duration_ms: Math.round(performance.now() - start),
                    request_id: effects?.insure360Diagnostics?.request_id,
                }),
            );
            fail(() =>
                emit(module, 'livewire', 'livewire.failed', 'warning', {
                    duration_ms: Math.round(performance.now() - start),
                }),
            );
        });
        window.Livewire.hook('request', ({ respond, fail }) => {
            respond(({ response }) => {
                const id = response?.headers?.get('X-Request-ID');
                if (typeof id === 'string' && /^[a-f0-9-]{36}$/.test(id)) configuration().request_id = id;
            });
            // Request failures can happen before individual commits receive a response.
            fail(({ status }) =>
                emit(configuration().module, 'requests', 'browser.request_failed', 'warning', { status }),
            );
        });
    };
    document.addEventListener('livewire:init', registerLivewire, { once: true });
    registerLivewire();
    let requestObserver = null;
    const observeRequests = () => {
        const active = Object.values(configuration().modules || {}).some(
            (features) =>
                features.requests?.enabled ||
                Object.values(features.requests?.events || {}).some((event) => event.enabled),
        );
        if (!active) {
            requestObserver?.disconnect();
            requestObserver = null;
            return;
        }
        if (requestObserver || !('PerformanceObserver' in window)) return;
        requestObserver = new PerformanceObserver((list) => {
            for (const entry of list.getEntries()) {
                if (entry.initiatorType === 'fetch' || entry.initiatorType === 'xmlhttprequest') {
                    emit(configuration().module, 'requests', 'browser.request_completed', 'debug', {
                        duration_ms: Math.round(entry.duration),
                    });
                }
            }
        });
        try {
            requestObserver.observe({ type: 'resource', buffered: false });
        } catch {
            requestObserver.disconnect();
            requestObserver = null;
        }
    };
    observeRequests();
})();
