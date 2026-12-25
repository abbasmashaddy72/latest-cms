import { onBeforeUnmount, ref, watch } from 'vue';
export function useFormVerification(form, t) {
    const state = ref('idle'),
        error = ref('');
    let controller,
        pending,
        payload,
        expiryTimer,
        expires = 0;
    function reset() {
        controller?.abort();
        clearTimeout(expiryTimer);
        pending = null;
        payload = null;
        expires = 0;
        state.value = 'idle';
        error.value = '';
    }
    async function solve() {
        state.value = 'verifying';
        error.value = '';
        controller = new AbortController();
        const signal = controller.signal;
        try {
            if (!globalThis.crypto?.subtle) {
                state.value = 'error';
                error.value = t('verification_unavailable');
                return null;
            }
            if (!form.value.challenge || form.value.preview) throw new Error(t('captcha_failed'));
            const response = await fetch(form.value.challenge, {
                credentials: 'same-origin',
                signal,
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                state.value = 'error';
                error.value = t(response.status === 429 ? 'too_many_requests' : 'verification_unavailable');
                return null;
            }
            const challenge = await response.json().catch(() => null);
            if (
                challenge?.algorithm !== 'SHA-256' ||
                !/^[a-f0-9]{64}$/.test(challenge.challenge) ||
                typeof challenge.salt !== 'string' ||
                !Number.isInteger(challenge.maxnumber) ||
                challenge.maxnumber < 1 ||
                challenge.maxnumber > 10000
            )
                throw new Error(t('captcha_failed'));
            const encoder = new TextEncoder();
            for (let number = 0; number <= challenge.maxnumber; number++) {
                if (signal.aborted) throw new DOMException('Aborted', 'AbortError');
                const bytes = await crypto.subtle.digest('SHA-256', encoder.encode(challenge.salt + number));
                if (signal.aborted) throw new DOMException('Aborted', 'AbortError');
                const hash = Array.from(new Uint8Array(bytes), (value) => value.toString(16).padStart(2, '0')).join('');
                if (hash !== challenge.challenge) continue;
                payload = btoa(JSON.stringify({ ...challenge, number }));
                expires = Math.min(Date.now() + 285000, Number(challenge.expires_at) * 1000 - 2000);
                if (!Number.isFinite(expires) || expires <= Date.now()) throw new Error(t('captcha_failed'));
                state.value = 'verified';
                expiryTimer = setTimeout(() => {
                    reset();
                    error.value = t('verification_expired');
                }, expires - Date.now());
                return payload;
            }
            throw new Error(t('captcha_failed'));
        } catch (failure) {
            if (failure.name !== 'AbortError') {
                state.value = 'error';
                error.value = t(failure instanceof TypeError ? 'verification_unavailable' : 'captcha_failed');
            }
            return null;
        }
    }
    function verify() {
        if (state.value === 'verified' && expires > Date.now()) return Promise.resolve(payload);
        if (pending) return pending;
        if (state.value === 'verified') reset();
        const operation = solve().finally(() => {
            if (pending === operation) pending = null;
        });
        pending = operation;
        return operation;
    }
    watch(() => [form.value.id, form.value.challenge, form.value.preview], reset);

    onBeforeUnmount(reset);
    return { state, error, verify, reset };
}
