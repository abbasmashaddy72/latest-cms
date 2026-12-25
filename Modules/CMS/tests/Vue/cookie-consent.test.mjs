import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const script = fs.readFileSync(
    new URL('../../../Filament/resources/assets/cookie-consent.js', import.meta.url),
    'utf8',
);
function browser(cookie = '', overrides = {}) {
    const events = new Map(),
        windowEvents = new Map(),
        dialogs = [{ style: {} }],
        published = [];
    let stored = cookie,
        written;
    const document = {
        currentScript: {
            dataset: {
                cookieConsentOptions: JSON.stringify({
                    name: 'laravel_cookie_consent',
                    lifetime: 7300,
                    domain: '.example.test',
                    secure: true,
                    sameSite: 'lax',
                    ...overrides,
                }),
            },
        },
        querySelectorAll: () => dialogs,
        addEventListener: (name, handler) => events.set(name, handler),
        get cookie() {
            return stored;
        },
        set cookie(value) {
            written = value;
            stored = value.split(';')[0];
        },
    };
    const window = {
        addEventListener: (name, handler) => windowEvents.set(name, handler),
        dispatchEvent: (event) => published.push(event),
    };
    const context = vm.createContext({
        document,
        window,
        CustomEvent: class {
            constructor(type, options) {
                this.type = type;
                this.detail = options.detail;
            }
        },
    });
    const run = () => vm.runInContext(script, context);
    run();
    return { window, document, dialogs, events, windowEvents, published, run, written: () => written };
}

test('one consent action persists the legacy preference with shared domain, expiry and security flags', () => {
    const page = browser();
    assert.equal(page.window.cookieConsent.accepted(), false);
    page.events.get('click')({ target: { closest: () => ({}) } });
    assert.match(page.written(), /^laravel_cookie_consent=1;expires=.+;path=\//);
    assert.match(page.written(), /;domain=\.example.test;secure;samesite=lax$/);
    assert.equal(page.window.cookieConsent.accepted(), true);
    assert.equal(page.dialogs[0].style.display, 'none');
    assert.equal(page.published[0].type, 'cookie-consent:changed');
    assert.equal(page.published[0].detail.accepted, true);
    assert.equal(page.window.laravelCookieConsent, page.window.cookieConsent);
});

test('reload and repeat initialization reuse consent without registering duplicate handlers', () => {
    const page = browser('other=1; laravel_cookie_consent=1');
    assert.equal(page.dialogs[0].style.display, 'none');
    const click = page.events.get('click');
    page.run();
    assert.equal(page.events.get('click'), click);
    assert.equal(page.written(), undefined);
    assert.equal(browser('laravel_cookie_consent=0').window.cookieConsent.accepted(), false);
    assert.equal(browser('other_laravel_cookie_consent=1').window.cookieConsent.accepted(), false);
});

test('Vue navigation, Livewire navigation and another tab use the same cookie without another storage system', () => {
    const page = browser();
    page.document.cookie = 'laravel_cookie_consent=1';
    page.events.get('livewire:navigated')();
    assert.equal(page.dialogs[0].style.display, 'none');
    page.dialogs.push({ style: {} });
    page.windowEvents.get('focus')();
    assert.equal(page.dialogs[1].style.display, 'none');
    page.dialogs.push({ style: {} });
    page.windowEvents.get('pageshow')();
    assert.equal(page.dialogs[2].style.display, 'none');
});

test('host-only and HTTP development cookies omit unsupported domain and secure attributes', () => {
    const page = browser('', { domain: null, secure: false, sameSite: null });
    page.window.cookieConsent.consentWithCookies();
    assert.doesNotMatch(page.written(), /;domain=|;secure|;samesite=/);
});
