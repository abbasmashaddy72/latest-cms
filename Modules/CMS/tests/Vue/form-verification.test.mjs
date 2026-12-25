import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { createRenderer, h, nextTick, ref } from 'vue';
import { useFormVerification } from '../../resources/assets/js/composables/formVerification.js';

function mountVerification(options = {}) {
    const renderer = createRenderer({
        createElement: () => ({ children: [] }),
        createText: (text) => ({ text }),
        createComment: (text) => ({ text }),
        setText: (node, text) => {
            node.text = text;
        },
        setElementText: (node, text) => {
            node.text = text;
        },
        parentNode: () => null,
        nextSibling: () => null,
        patchProp: () => {},
        insert: (node, parent) => {
            parent.children.push(node);
        },
        remove: () => {},
    });
    const form = ref({ id: 1, challenge: '/challenge', preview: false, ...options });
    let verification;
    const app = renderer.createApp({
        setup() {
            verification = useFormVerification(form, (key) => key);
            return () => h('div');
        },
    });
    app.mount({ children: [] });
    return { form, verification, unmount: () => app.unmount() };
}

function challenge(expiresAt) {
    return {
        algorithm: 'SHA-256',
        salt: 'fixture-salt-',
        challenge: createHash('sha256').update('fixture-salt-4').digest('hex'),
        maxnumber: 6,
        expires_at: expiresAt,
        signature: 'signed-fixture',
    };
}

test('verification solves the challenge once, reuses the pending operation, and expires the cached proof', async (t) => {
    let now = 1761900000000;
    let expire;
    let delay;
    t.mock.method(Date, 'now', () => now);
    t.mock.method(globalThis, 'setTimeout', (callback, milliseconds) => {
        expire = callback;
        delay = milliseconds;
        return 1;
    });
    t.mock.method(globalThis, 'clearTimeout', () => {});
    const fetch = t.mock.method(globalThis, 'fetch', async () => ({
        ok: true,
        json: async () => challenge((now + 60000) / 1000),
    }));
    const mounted = mountVerification();
    t.after(mounted.unmount);
    const first = mounted.verification.verify();
    assert.equal(mounted.verification.verify(), first);
    const payload = await first;
    assert.equal(JSON.parse(atob(payload)).number, 4);
    assert.equal(JSON.parse(atob(payload)).signature, 'signed-fixture');
    assert.equal(mounted.verification.state.value, 'verified');
    assert.equal(await mounted.verification.verify(), payload);
    assert.equal(fetch.mock.callCount(), 1);
    assert.equal(delay, 58000);
    now += 58000;
    expire();
    assert.equal(mounted.verification.state.value, 'idle');
    assert.equal(mounted.verification.error.value, 'verification_expired');
});

for (const [name, response, message] of [
    ['rate limit', { ok: false, status: 429 }, 'too_many_requests'],
    ['malformed challenge', { ok: true, json: async () => ({ algorithm: 'unsupported' }) }, 'captcha_failed'],
    ['expired challenge', { ok: true, json: async () => challenge(1) }, 'captcha_failed'],
]) {
    test(`${name} remains retryable and never produces a verification payload`, async (t) => {
        t.mock.method(globalThis, 'fetch', async () => response);
        const mounted = mountVerification();
        t.after(mounted.unmount);
        assert.equal(await mounted.verification.verify(), null);
        assert.equal(mounted.verification.state.value, 'error');
        assert.equal(mounted.verification.error.value, message);
        assert.equal(await mounted.verification.verify(), null);
    });
}

test('changing the form cancels an in-flight proof and prevents stale success from being applied', async (t) => {
    let resolve;
    let signal;
    t.mock.method(globalThis, 'fetch', (_url, options) => {
        signal = options.signal;
        return new Promise((done) => {
            resolve = done;
        });
    });
    const mounted = mountVerification();
    t.after(mounted.unmount);
    const pending = mounted.verification.verify();
    mounted.form.value.id = 2;
    await nextTick();
    assert.equal(signal.aborted, true);
    resolve({ ok: true, json: async () => challenge(Date.now() / 1000 + 60) });
    assert.equal(await pending, null);
    assert.equal(mounted.verification.state.value, 'idle');
    assert.equal(mounted.verification.error.value, '');
});

test('preview verification never requests a public challenge', async (t) => {
    const fetch = t.mock.method(globalThis, 'fetch', () => {
        throw new Error('Preview requested the network');
    });
    const mounted = mountVerification({ preview: true });
    t.after(mounted.unmount);
    assert.equal(await mounted.verification.verify(), null);
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(mounted.verification.state.value, 'error');
});

test('unmount cancels an in-flight request and clears verification state', async (t) => {
    let signal;
    t.mock.method(
        globalThis,
        'fetch',
        (_url, options) =>
            new Promise((_resolve, reject) => {
                signal = options.signal;
                signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
            }),
    );
    const mounted = mountVerification();
    const pending = mounted.verification.verify();
    mounted.unmount();
    assert.equal(signal.aborted, true);
    assert.equal(await pending, null);
    assert.equal(mounted.verification.state.value, 'idle');
});
