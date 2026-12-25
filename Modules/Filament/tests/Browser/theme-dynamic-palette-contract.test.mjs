import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../../../', import.meta.url));
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const exists = (relative) => fs.existsSync(path.join(root, relative));
const themeRoot = 'Modules/Filament/resources/css/themes/';
const catalogue = JSON.parse(read(`${themeRoot}catalogue.json`));

// Source contract checks are intentionally dependency-free, so they can run before npm ci.
test('Sleek and Professional Blue are defaults; legacy keys are safely mapped', () => {
    assert.match(read('Modules/Filament/app/Settings/LookAndFeelSettings.php'), /\$appearance = 'sleek'/);
    assert.match(read('Modules/Tenant/app/Settings/ThemeSettings.php'), /\$theme_key = 'professional_blue'/);
    assert.doesNotMatch(read('Modules/Filament/app/Themes/ThemeRegistry.php'), /'default' => \['label' => 'Default'/);
    assert.match(read('Modules/Filament/app/Themes/ThemeRegistry.php'), /'qt5' => 'press-vellum'/);
    assert.match(
        read('Modules/Tenant/app/Providers/Internal/TenantSettingsServiceProvider.php'),
        /afterStateHydrated[\s\S]*professional_blue/,
    );
});

test('Every selectable appearance has one existing Vite CSS input and no Qt5 source', async () => {
    assert.equal(catalogue['platform-default'].label, 'Native Filament');
    assert.equal(catalogue['press-vellum'].label, 'Vellum');
    assert.equal(catalogue['qt5'], undefined);
    assert.equal(exists(`${themeRoot}qt5.css`), false);
    assert.equal(exists(`${themeRoot}qt5`), false);
    const { paths } = await import(path.join(root, 'Modules/Filament/vite.config.js'));
    for (const { asset } of Object.values(catalogue)) {
        assert.ok(exists(asset), `${asset} must exist`);
        assert.ok(paths.includes(asset), `${asset} must be a Vite input`);
    }
    assert.equal(paths.length, new Set(paths).size);
    assert.ok(!paths.some((asset) => /qt5\.css/.test(asset)));
    assert.ok(paths.includes('Modules/Filament/resources/css/compact.css'));
});

test('Vellum has no primary ramp or primary bridge, but preserves its layout', () => {
    const engine = read(`${themeRoot}press/resources/css/engine/engine.css`);
    const preset = read(`${themeRoot}press/resources/css/presets/vellum.css`);
    const rail = read(`${themeRoot}press/resources/css/engine/rail.css`);
    for (const css of [engine, preset, rail]) {
        assert.doesNotMatch(css, /--press-primary-/);
        assert.doesNotMatch(css, /--primary-\d+:\s*/);
    }
    assert.equal(exists(`${themeRoot}press/resources/css/press-vellum.css`), false);
    assert.equal(exists(`${themeRoot}noreviq/resources/dist/noreviq.css`), false);
    assert.doesNotMatch(read(`${themeRoot}noreviq.css`), /@import '\./);
    assert.match(engine, /--gray-50:\s*var\(--press-neutral-50\)/);
    assert.match(engine, /--sidebar-width:\s*var\(--press-sidebar-width\)/);
    assert.match(engine, /--radius-xl:\s*var\(--press-radius-lg\)/);
    assert.match(preset, /--press-bg-app:/);
});

test('Dark styling tracks Filament class rather than device media preference', () => {
    const nor = read(`${themeRoot}noreviq.css`);
    const abe = read(`${themeRoot}aberdeen/resources/css/aberdeen.css`);
    assert.doesNotMatch(nor.split('@media print')[0], /color-scheme:\s*(?:light|dark)/);
    assert.doesNotMatch(abe, /prefers-color-scheme/);
    assert.match(abe, /\.dark \.fi-page-sub-navigation-tabs/);
    assert.match(read('Modules/CMS/resources/assets/css/vue.css'), /@custom-variant dark/);
});

test('Color Palette inheritance and hex picker use the same central selection', () => {
    const person = read('Modules/Filament/app/Pages/Theme.php');
    const provider = read('Modules/Tenant/app/Providers/Internal/FilamentSettingsServiceProvider.php');
    const palette = read('Modules/Filament/resources/views/filament/theme-palette.blade.php');
    assert.match(person, /ColorPicker::make\('primary'\)/);
    assert.match(provider, /ThemeService::class\)->resolve/);
    assert.match(provider, /->colors\(\[\.\.\.app\(PanelDefaults::class\)->colors\(\), 'primary' => Color::hex/);
    assert.doesNotMatch(palette, /!important/);
    assert.match(
        read('Modules/Filament/resources/views/forms/components/theme-picker.blade.php'),
        /Use Platform Default/,
    );
    assert.match(
        read('Modules/Filament/resources/views/forms/components/appearance-picker.blade.php'),
        /Use Platform Default/,
    );
});

test('Dynamic Vue/Blade classes remain covered; compact remains independent', () => {
    assert.match(read('Modules/CMS/resources/assets/css/vue.css'), /@source '\.\.\/js'/);
    assert.match(read('Modules/Filament/resources/css/theme.css'), /@source '\.\.\/\.\.\/\.\.\/\.\.\/Modules'/);
    assert.match(read('Modules/Filament/resources/css/compact.css'), /@reference 'tailwindcss'/);
    assert.doesNotMatch(read('Modules/Filament/resources/css/compact.css'), /@import 'tailwindcss'/);
});
