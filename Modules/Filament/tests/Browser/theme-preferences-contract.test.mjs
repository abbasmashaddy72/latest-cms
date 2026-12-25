import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../../../', import.meta.url));
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');

test('Filament alone manages the light/dark document class', () => {
    const hook = read('Modules/Filament/resources/views/filament/theme-palette.blade.php');
    const provider = read('Modules/Tenant/app/Providers/Internal/FilamentSettingsServiceProvider.php');

    assert.doesNotMatch(hook, /classList|localStorage|matchMedia|<script>/);
    assert.match(provider, /defaultThemeMode\(ThemeMode::from\(\$theme\['mode'\]\)\)/);
    assert.match(provider, /->darkMode\(true\)/);
    assert.doesNotMatch(provider, /isForced:\s*true/);
});

test('both settings pages expose distinct palette and theme sections', () => {
    const page = read('Modules/Filament/app/Pages/Theme.php');
    const settings = read('Modules/Tenant/app/Providers/Internal/TenantSettingsServiceProvider.php');
    const basePage = read('Modules/Filament/app/Pages/SettingsPage.php');

    assert.match(page, /Section::make\(__\('Color Palette'\)\)/);
    assert.match(page, /Section::make\(__\('filament-infrastructure::labels.look_appearance_label'\)\)/);
    assert.match(settings, /Section::make\(__\('tenant::labels.color_palette_label'\)\)/);
    assert.match(settings, /Section::make\(__\('filament-infrastructure::labels.look_appearance_label'\)\)/);
    assert.match(basePage, /\$members = \$combined \? \[\$section, \$sections\['look_and_feel'\]\]/);
});

test('personal theme preferences preserve an explicit browser override', () => {
    const page = read('Modules/Filament/app/Pages/Theme.php');
    const blade = read('Modules/Filament/resources/views/pages/theme.blade.php');
    const service = read('Modules/Filament/app/Themes/ThemeService.php');

    assert.match(page, /\$modeChanged = \(\$selection\['mode'\] \?\? null\) !== \$previousMode/);
    assert.match(blade, /\$event\.detail\.modeChanged/);
    assert.match(blade, /localStorage\.setItem\('filament:theme:mode', \$event\.detail\.mode\)/);
    assert.match(blade, /localStorage\.setItem\('theme', \$event\.detail\.mode\)/);
    assert.match(blade, /localStorage\.removeItem\('filament:theme:mode'\)/);
    assert.match(blade, /localStorage\.removeItem\('theme'\)/);
    assert.match(service, /\! in_array\(\$selection\['mode'\] \?\? null/);
});

test('appearance styles are included from the registry allowlist', () => {
    const registry = read('Modules/Filament/app/Themes/ThemeRegistry.php');
    assert.match(registry, /\$this->appearances\(\)\[\$this->resolveAppearance\(\$appearance\)\]\['asset'\]/);
    assert.doesNotMatch(registry, /\/\/ \$this->appearances\(\)/);
});

test('help typography is scoped to the rendered section headings and tables', () => {
    const help = read('Modules/Filament/resources/views/help/page-help.blade.php');
    const provider = read('Modules/Filament/app/Providers/FilamentServiceProvider.php');
    const renderer = read('Modules/Filament/app/Help/PageHelpRegistry.php');
    assert.match(renderer, /<h2>/);
    assert.match(help, /\[&_h2\]/);
    assert.match(help, /\[&_table\]/);
    assert.doesNotMatch(provider, /Css::make\('infrastructure'/);
    assert.ok(!fs.existsSync(path.join(root, 'Modules/Filament/resources/assets/infrastructure.css')));
});
