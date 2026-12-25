(() => {
    if (window.Insure360ErrorContext) return;
    let steps = [];
    const identifier = (value) =>
        typeof value === 'string' && /^[A-Za-z_$][A-Za-z0-9_$ .:\\-]{0,190}$/.test(value) ? value : null;
    const field = (value) =>
        identifier(value) && !/password|secret|token|otp|card_number|cvv/i.test(value)
            ? value.replace(/\.\d+(?=\.|$)/g, '.item')
            : null;
    const remember = (kind, target) => {
        if (!target) return;
        const last = steps.at(-1);
        if (
            kind === 'input' &&
            last?.kind === kind &&
            last?.target === target &&
            Date.now() - Date.parse(last.at) < 1000
        )
            return;
        steps.push({ kind, target, at: new Date().toISOString() });
        steps = steps.slice(-10);
    };
    const action = (element) => {
        for (const attribute of [
            'wire:click',
            'wire:click.prevent.stop',
            'wire:click.prevent',
            'wire:click.stop',
            'x-on:click',
            '@click',
        ]) {
            const expression = element.getAttribute(attribute);
            if (!expression) continue;
            if (
                ['x-on:click', '@click'].includes(attribute) &&
                !/^\s*\$wire\.[A-Za-z_$][A-Za-z0-9_$]*\s*\(/.test(expression)
            )
                continue;
            const method = expression.match(/^\s*(?:\$wire\.)?([A-Za-z_$][A-Za-z0-9_$]*)/)?.[1];
            const named =
                method === 'mountAction'
                    ? expression.match(/mountAction\(['"]([A-Za-z_][A-Za-z0-9_.:-]*)['"]/)?.[1]
                    : null;
            return (
                { applyTableFilters: 'Apply filters', resetTableFiltersForm: 'Reset filters' }[method] ||
                identifier(named ? `${method}:${named}` : method)
            );
        }
        if (element.getAttribute('aria-haspopup') === 'listbox') return field(element.id);
        const label = (
            element.getAttribute('aria-label') ||
            element.getAttribute('title') ||
            element.textContent ||
            ''
        ).trim();
        return /^(Filter|Filters|Apply filters|Reset|Clear|Save|Create|Edit|View|Delete|Close|Cancel|Next|Previous|Back|Submit|With deleted records|Without deleted records|Only deleted records)$/i.test(
            label,
        )
            ? label
            : null;
    };
    document.addEventListener(
        'click',
        (event) => {
            const element = event.target?.closest?.('button, [role="button"], [role="option"]');
            if (!element || element.closest('#insure360-request-error')) return;
            remember('click', action(element));
        },
        true,
    );
    for (const kind of ['change', 'input']) {
        document.addEventListener(
            kind,
            (event) => {
                const element = event.target;
                if (
                    !element?.matches?.('input,select,textarea') ||
                    element.type === 'password' ||
                    element.type === 'hidden'
                )
                    return;
                remember(kind, field(element.id || element.name));
            },
            true,
        );
    }
    document.addEventListener('livewire:navigated', () => {
        steps = [];
    });
    const snapshot = (payload, panel = null) => {
        let body;
        try {
            body = typeof payload === 'string' ? JSON.parse(payload) : payload;
        } catch {
            body = null;
        }
        const calls = [];
        for (const component of (Array.isArray(body?.components) ? body.components : []).slice(0, 5)) {
            let memo;
            try {
                memo = (typeof component.snapshot === 'string' ? JSON.parse(component.snapshot) : component.snapshot)
                    ?.memo;
            } catch {
                memo = null;
            }
            const fields = Object.keys(component.updates || {})
                .map(field)
                .filter(Boolean)
                .slice(0, 10);
            const pending =
                Array.isArray(component.calls) && component.calls.length ? component.calls : [{ method: '$commit' }];
            for (const call of pending) {
                if (calls.length >= 5) break;
                const named = ['mountAction', 'callTableColumnAction', 'callTableAction'].includes(call.method)
                    ? identifier(call.params?.[0])
                    : null;
                calls.push({
                    component: identifier(memo?.name),
                    method: identifier(call.method),
                    action: named,
                    fields,
                });
            }
        }
        const recent = steps.filter((step) => Date.now() - Date.parse(step.at) <= 120000).map((step) => ({ ...step }));
        const latest = recent.at(-1);
        return {
            panel,
            occurred_at: new Date().toISOString(),
            trigger: latest && Date.now() - Date.parse(latest.at) <= 3000 ? { ...latest } : null,
            steps: recent,
            calls,
        };
    };
    window.Insure360ErrorContext = Object.freeze({ snapshot });
})();
