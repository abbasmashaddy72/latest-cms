import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync('Modules/Filament/resources/assets/request-error-context.js', 'utf8');
const fixture = () => {
    const events = {};
    let now = Date.parse('2026-10-25T16:30:00.000Z');
    class Clock extends Date {
        constructor(...args) {
            super(...(args.length ? args : [now]));
        }
        static now() {
            return now;
        }
    }
    const window = {};
    vm.runInNewContext(source, {
        window,
        Date: Clock,
        document: {
            addEventListener: (name, fn) => {
                events[name] = fn;
            },
        },
    });
    const click = (expression, label = '', attribute = 'wire:click') =>
        events.click({
            target: {
                closest: () => ({
                    getAttribute: (name) => (name === attribute ? expression : name === 'aria-label' ? label : null),
                    textContent: label,
                    closest: () => null,
                }),
            },
        });
    return {
        events,
        click,
        snapshot: (body) => JSON.parse(JSON.stringify(window.Insure360ErrorContext.snapshot(body, 'insure360'))),
        advance: (ms) => {
            now += ms;
        },
    };
};
const request = () => ({
    components: [
        {
            snapshot: JSON.stringify({
                memo: { name: 'Modules\\InMotor\\ListMotorPolicies' },
                data: { password: 'SNAPSHOT-SECRET' },
            }),
            updates: { 'tableDeferredFilters.trashed.value': 'FIELD-SECRET', 'data.password': 'PASSWORD-SECRET' },
            calls: [
                {
                    method: 'mountAction',
                    params: ['edit_response_drawer', { password: 'ARGUMENT-SECRET', email: 'private@example.test' }],
                },
            ],
        },
    ],
});

test('captures method, action and field identifiers without reading values, arguments or snapshot data', () => {
    const f = fixture();
    f.click("mountAction('edit_response_drawer', {token:'EXPRESSION-SECRET'})");
    f.events.input({
        target: {
            id: 'tableFiltersForm.trashed.value',
            type: 'text',
            matches: () => true,
            get value() {
                throw new Error('Input values must not be read');
            },
        },
    });
    const captured = f.snapshot(JSON.stringify(request()));
    assert.equal(captured.calls[0].method, 'mountAction');
    assert.equal(captured.calls[0].action, 'edit_response_drawer');
    assert.deepEqual(captured.calls[0].fields, ['tableDeferredFilters.trashed.value']);
    assert.equal(captured.trigger.target, 'tableFiltersForm.trashed.value');
    assert.doesNotMatch(JSON.stringify(captured), /SECRET|private@example|params|password/);
});

test('does not collect arbitrary button labels or sensitive field names', () => {
    const f = fixture();
    f.click(null, 'Private Customer Name');
    f.events.change({ target: { id: 'data.password', type: 'password', matches: () => true } });
    assert.deepEqual(f.snapshot(request()).steps, []);
});

test('background requests are not attributed to an old click', () => {
    const f = fixture();
    f.click('applyTableFilters');
    f.advance(4000);
    const context = f.snapshot(request());
    assert.equal(context.trigger, null);
    assert.equal(context.steps.length, 1);
});

test('request context is frozen before another concurrent click', () => {
    const f = fixture();
    f.click('applyTableFilters');
    const first = f.snapshot(request());
    f.click('resetTableFiltersForm');
    assert.equal(first.trigger.target, 'Apply filters');
    assert.equal(f.snapshot(request()).trigger.target, 'Reset filters');
});

test('capture is bounded and navigation clears the history', () => {
    const f = fixture();
    for (let n = 0; n < 15; n++) f.click(`action${n}`);
    const context = f.snapshot({ components: Array.from({ length: 20 }, () => request().components[0]) });
    assert.equal(context.steps.length, 10);
    assert.equal(context.calls.length, 5);
    f.events['livewire:navigated']();
    assert.deepEqual(f.snapshot(request()).steps, []);
    assert.equal(f.snapshot('invalid JSON').calls.length, 0);
});

test('known deleted-record options are identifiable without capturing arbitrary customer labels', () => {
    const f = fixture();
    f.click(null, 'Only deleted records');
    f.click(null, 'Confidential Customer Name');
    assert.equal(f.snapshot(request()).trigger.target, 'Only deleted records');
    assert.equal(f.snapshot(request()).steps.length, 1);
});

test('Alpine-bound Livewire buttons identify their action without storing arguments', () => {
    const f = fixture();
    f.click("$wire.mountAction('edit_response_drawer', {response:123, token:'ARGUMENT-SECRET'})", '', 'x-on:click');
    const captured = f.snapshot(request());
    assert.equal(captured.trigger.target, 'mountAction:edit_response_drawer');
    assert.doesNotMatch(JSON.stringify(captured), /ARGUMENT-SECRET|response:123/);
});

test('repeated clicks remain distinct for manual double-click reproduction', () => {
    const f = fixture();
    f.click('applyTableFilters');
    f.click('applyTableFilters');
    assert.equal(f.snapshot(request()).steps.length, 2);
});

const feedbackFixture = (origin = 'https://insure360.test') => {
    const elements = new Map();
    const element = (id) => {
        if (!elements.has(id))
            elements.set(id, {
                hidden: true,
                textContent: '',
                elements: Object.fromEntries(
                    ['error_code', 'path', 'request_id', 'error_context', 'submission_key', 'local_error_id'].map(
                        (name) => [name, {}],
                    ),
                ),
                focus() {},
                removeAttribute(name) {
                    delete this[name];
                },
            });
        return elements.get(id);
    };
    let requestHook;
    let failure;
    let connectionFailure;
    let copied;
    let prevented = false;
    const script = fs
        .readFileSync('Modules/Filament/resources/views/components/request-feedback.blade.php', 'utf8')
        .match(/<script>([\s\S]*?)<\/script>/)[1]
        .split('\n')
        .filter((line) => !line.includes('{!!'))
        .join('\n')
        .replace('@js ($panelZoomStorageKey)', '"test"')
        .replace(/{{ [^\n]+config\('app.url'\)[^\n]+ }}/, '"https://insure360.test"')
        .replace(/{{ [^\n]+getCurrentPanel[^\n]+ }}/, '"central"')
        .replace(
            /{{ [^\n]+http.statuses[^\n]+ }}/,
            '{"400":["Invalid request","Try again"],"500":["Request failed","Check the record"],"503":["Service unavailable","Try later"]}',
        )
        .replace(/{{ [^\n]+http.reasons[^\n]+ }}/, '{"client_provisioning":["Workspace setup","Wait for setup"]}')
        .replace(/{{ [^\n]+http.connection_lost[^\n]+ }}/, '["Connection interrupted","Check your connection"]');
    const window = {
        location: { pathname: '/cadmin/clients', origin },
        Insure360ErrorContext: { snapshot: () => ({}) },
        Livewire: {
            interceptRequest: (callback) => {
                requestHook = callback;
            },
        },
    };
    vm.runInNewContext(script, {
        window,
        URL,
        localStorage: { getItem: () => null },
        document: { getElementById: element, addEventListener() {} },
        navigator: {
            clipboard: {
                writeText: async (text) => {
                    copied = text;
                },
            },
        },
    });
    requestHook({
        request: { payload: {} },
        onError: (callback) => {
            failure = callback;
        },
        onFailure: (callback) => {
            connectionFailure = callback;
        },
    });
    return {
        element,
        copied: () => copied,
        disconnect: (error) => connectionFailure({ error }),
        fail(url, status = 500, code = null) {
            prevented = false;
            failure({
                response: {
                    status,
                    ok: false,
                    headers: new Map([
                        ['X-Request-ID', 'original-request'],
                        ['X-Local-Error-URL', url],
                        ['Content-Type', 'application/json'],
                    ]),
                },
                body: JSON.stringify({ code, message: 'untrusted exception text' }),
                preventDefault: () => {
                    prevented = true;
                },
            });
            return prevented;
        },
    };
};

test('failed save opens and copies the saved original error URL without replaying a request', async () => {
    const page = feedbackFixture();
    const url = 'https://insure360.test/_local/error-pages/original?signature=valid';
    assert.equal(page.fail(url), true);
    assert.equal(page.element('insure360-request-error-debug').href, url);
    assert.equal(page.element('insure360-request-error-report').elements.local_error_id.value, 'original');
    assert.equal(page.element('insure360-request-error-debug').hidden, false);
    assert.equal(page.element('insure360-request-error-debug').textContent, 'Open 500 error page');
    await page.element('insure360-request-error-copy').onclick();
    assert.equal(page.copied(), url);
});

test('error link controls stay hidden when capture is unavailable or belongs to another origin', () => {
    const page = feedbackFixture();
    page.fail('');
    assert.equal(page.element('insure360-request-error-debug').hidden, true);
    page.fail('https://other.example/error');
    assert.equal(page.element('insure360-request-error-debug').hidden, true);
    assert.equal(page.element('insure360-request-error-copy').hidden, true);
});

test('Client errors link to the configured Central snapshot reader only', async () => {
    const page = feedbackFixture('https://demo-client.insure360.test');
    const url = 'https://insure360.test/_local/error-pages/original?signature=valid';
    page.fail(url);
    assert.equal(page.element('insure360-request-error-debug').hidden, false);
    assert.equal(page.element('insure360-request-error-debug').href, url);
    await page.element('insure360-request-error-copy').onclick();
    assert.equal(page.copied(), url);
    page.fail('https://demo-client.insure360.test/_local/error-pages/original?signature=valid');
    assert.equal(page.element('insure360-request-error-debug').hidden, true);
    page.fail('https://insure360.test/another-page');
    assert.equal(page.element('insure360-request-error-debug').hidden, true);
});

test('known failure codes use safe guidance and connection failures are not reported as HTTP 503', () => {
    const page = feedbackFixture();
    page.fail('', 503, 'client_provisioning');
    assert.equal(page.element('insure360-request-error-title').textContent, 'Workspace setup');
    assert.equal(page.element('insure360-request-error-message').textContent, 'Wait for setup');
    page.fail('', 503, 'unknown_internal_code');
    assert.equal(page.element('insure360-request-error-title').textContent, 'Service unavailable');
    page.disconnect(new TypeError('Failed to fetch'));
    assert.equal(page.element('insure360-request-error-title').textContent, 'Connection interrupted');
    assert.equal(page.element('insure360-request-error-report').hidden, true);
});
