import fs from 'node:fs';
import path from 'node:path';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { launchChromium } from '../../../../scripts/browser/launch.mjs';
const require = createRequire(import.meta.url);
const { chromium } = require(
    require.resolve('playwright', {
        paths: [process.cwd(), process.env.CODEX_PRIMARY_RUNTIME_NODE_MODULES].filter(Boolean),
    }),
);
const root = process.cwd();
const fixtureDirectory = process.env.BROWSER_FIXTURE_DIRECTORY || path.join(root, 'storage/framework/testing');
const fixtureSourceDirectory = path.join(root, 'storage/framework/testing/browser-fixtures');
const fixtureCandidates = fs.existsSync(fixtureSourceDirectory)
    ? fs
          .readdirSync(fixtureSourceDirectory, { withFileTypes: true })
          .filter((entry) => entry.isFile() && /^infrastructure-form-[a-f0-9]+\.html$/.test(entry.name))
          .map((entry) => path.join(fixtureSourceDirectory, entry.name))
          .sort((left, right) => fs.statSync(right).mtimeMs - fs.statSync(left).mtimeMs)
    : [];
const fixture = process.env.BROWSER_FIXTURE_DIRECTORY
    ? path.join(fixtureDirectory, 'infrastructure-form.html')
    : fixtureCandidates[0];
if (!fixture || !fs.existsSync(fixture))
    throw new Error('Run php artisan test --filter=FilamentInfrastructureTest to render the fixture first.');
const out = fixtureDirectory;
const html =
    '<!doctype html><html><head><link rel="stylesheet" href="/styles.css"><link rel="stylesheet" href="/leaflet.css"></head><body style="padding:32px"><script src="/leaflet.js"></script>' +
    fs.readFileSync(fixture, 'utf8') +
    '</body></html>';
const browser = await launchChromium(chromium);
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
await page.route('**/*', (route) => {
    const url = new URL(route.request().url());
    const assets = {
        '/styles.css': 'public/css/filament/filament/app.css',
        '/leaflet.css': 'public/vendor/leaflet/leaflet.css',
        '/leaflet.js': 'public/vendor/leaflet/leaflet.js',
    };
    if (url.hostname === 'test.local')
        return route.fulfill({
            body: assets[url.pathname] ? fs.readFileSync(path.join(root, assets[url.pathname])) : html,
            contentType: url.pathname.endsWith('.css')
                ? 'text/css'
                : url.pathname.endsWith('.js')
                  ? 'application/javascript'
                  : 'text/html',
        });
    if (url.hostname.includes('nominatim'))
        return route.fulfill({
            json: url.pathname.includes('reverse')
                ? { display_name: 'Test address' }
                : [{ lat: '19.076', lon: '72.878', display_name: 'Office' }],
        });
    return route.abort();
});
await page.goto('http://test.local');
const results = await page.evaluate(async () => {
    const results = [];
    const elements = [...document.querySelectorAll('[x-data]')].filter((element) =>
        /startCamera\(|useCurrentLocation\(|\blocations:/.test(element.getAttribute('x-data')),
    );
    const wire = { $entangle: () => null };
    const components = elements.map((element) => {
        const component = new Function('$wire', 'return (' + element.getAttribute('x-data') + ')')(wire);
        component.$el = element;
        component.$refs = Object.fromEntries(
            [...element.querySelectorAll('[x-ref]')].map((e) => [e.getAttribute('x-ref'), e]),
        );
        component.$nextTick = async (callback) => callback?.();
        component.$watch = () => {};
        component.$dispatch = () => {};
        return component;
    });
    const camera = components.find((c) => c.startCamera);
    const picker = components.find((c) => c.useCurrentLocation);
    const map = components.find((c) => c.locations);
    if (!camera || !picker || !map) throw new Error('Missing rendered components.');
    results.push('Alpine expressions parse in Chromium');
    camera.$refs.video.play = async () => {};
    Object.defineProperty(navigator, 'mediaDevices', {
        configurable: true,
        value: {
            getUserMedia: async () => {
                throw new DOMException('Denied', 'NotAllowedError');
            },
        },
    });
    await camera.startCamera();
    if (!camera.error.includes('denied')) throw new Error('Camera denial must be visible.');
    results.push('Camera permission denial');
    let stopped = 0;
    let constraints;
    navigator.mediaDevices.getUserMedia = async (request) => {
        constraints = request;
        const stream = new MediaStream();
        stream.getTracks = () => [{ stop: () => stopped++ }];
        return stream;
    };
    await camera.startCamera();
    await camera.switchCamera();
    if (constraints.video.facingMode.ideal !== 'user') throw new Error('Switch camera failed.');
    results.push('Camera switching');
    Object.defineProperties(camera.$refs.video, { videoWidth: { value: 1920 }, videoHeight: { value: 1080 } });
    const draw = CanvasRenderingContext2D.prototype.drawImage;
    CanvasRenderingContext2D.prototype.drawImage = () => {};
    camera.capture();
    CanvasRenderingContext2D.prototype.drawImage = draw;
    if (!camera.state?.data.startsWith('data:image/jpeg;base64,') || camera.active || stopped < 2)
        throw new Error('Capture state or stream cleanup failed.');
    results.push('Camera capture and cleanup');
    camera.captureEnabled = false;
    const previous = camera.state;
    await camera.startCamera();
    camera.capture();
    if (camera.state !== previous) throw new Error('Disabled camera captured.');
    results.push('Disabled capture guard');
    camera.captureEnabled = true;
    let resolve;
    navigator.mediaDevices.getUserMedia = () =>
        new Promise((r) => {
            resolve = r;
        });
    const pending = camera.startCamera();
    camera.destroy();
    const stream = new MediaStream();
    let lateStopped = false;
    stream.getTracks = () => [{ stop: () => (lateStopped = true) }];
    resolve(stream);
    await pending;
    if (!lateStopped || camera.active) throw new Error('Late stream leaked after destroy.');
    results.push('Pending camera request cleanup');
    picker.ensureState();
    await picker.initializeMap();
    if (!picker.map) throw new Error('Leaflet initialization failed.');
    await picker.selectManualCoordinates(19.076, 72.878, 'Office');
    if (picker.state.location_source !== 'map') throw new Error('Manual map selection failed.');
    results.push('Generic map selection without GPS prerequisite');
    picker.search = 'Office';
    await picker.searchLocation();
    await picker.selectSearchResult(picker.results[0]);
    if (picker.state.location_source !== 'search') throw new Error('Search source failed.');
    results.push('Search and Nominatim result handling');
    Object.defineProperty(navigator, 'geolocation', {
        configurable: true,
        value: {
            getCurrentPosition: (success) => success({ coords: { latitude: 19.08, longitude: 72.88, accuracy: 10 } }),
        },
    });
    await picker.useCurrentLocation();
    if (picker.state.location_source !== 'gps' || picker.state.current_latitude !== 19.08)
        throw new Error('GPS state failed.');
    results.push('GPS coordinate and accuracy state');
    const a = picker.distanceMeters(19, 72, 19, 72);
    if (Math.abs(a) > 0.01) throw new Error('Distance calculation failed.');
    await map.init();
    if (!map.map) throw new Error('LocationMap did not initialize.');
    map.destroy();
    picker.destroy();
    if (map.map !== null) throw new Error('Map teardown failed.');
    results.push('LocationMap rendering and teardown');
    return results;
});
assert.equal(results.length, 10);
await page.locator('[role="radiogroup"] input[value="emerald"]').check();
assert.equal(await page.locator('[role="radiogroup"] input[value="emerald"]').isChecked(), true);
assert.equal(await page.locator('[role="radiogroup"] input:checked').count(), 1);
results.push('Theme card selection');
await page.locator('[role="radiogroup"]').screenshot({ path: path.join(out, 'themes-light.png') });
await page.evaluate(() => document.documentElement.classList.add('dark'));
await page.locator('[role="radiogroup"]').screenshot({ path: path.join(out, 'themes-dark.png') });
await page.setViewportSize({ width: 390, height: 1000 });
assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= 390), true);
results.push('Mobile width without horizontal overflow');
fs.writeFileSync(
    path.join(out, 'browser-results.json'),
    JSON.stringify(
        {
            tests: results,
            count: results.length,
            mode: 'Chromium with mocked GPS, camera and Nominatim; physical devices not exercised',
        },
        null,
        2,
    ),
);
console.log(JSON.stringify({ passed: results.length, tests: results }, null, 2));
await browser.close();
