import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const root = fileURLToPath(new URL('../../../../', import.meta.url));
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');

test('shared compact stylesheet uses Tailwind 4 references without a second reset or forced dark mode', () => {
    const compact = read('Modules/Filament/resources/css/compact.css');
    const theme = read('Modules/Filament/resources/css/theme.css');
    assert.match(compact, /@reference\s+['"]tailwindcss['"]\s*;/);
    assert.doesNotMatch(compact, /@import\s+['"]tailwindcss['"]/);
    assert.doesNotMatch(compact, /@media\s*\(prefers-color-scheme\s*:\s*dark\)/);
    assert.match(theme, /vendor\/filament\/filament\/resources\/css\/theme\.css/);
});

test('theme and palette cards use the Filament dark variant rather than a forced dark surface', () => {
    for (const file of [
        'Modules/Filament/resources/views/forms/components/appearance-picker.blade.php',
        'Modules/Filament/resources/views/forms/components/theme-picker.blade.php',
    ]) {
        const blade = read(file);
        assert.match(blade, /bg-white[^"\n]*dark:bg-gray-900/);
        assert.match(blade, /x-bind:class="previewMode === 'dark'/);
        assert.doesNotMatch(blade, /document\.documentElement\.classList\.(?:add|remove|toggle)/);
        assert.doesNotMatch(blade, /localStorage\.setItem/);
    }
});

test('platform settings tab and existing persisted preferences remain unchanged', () => {
    const provider = read('Modules/Tenant/app/Providers/Internal/TenantSettingsServiceProvider.php');
    const service = read('Modules/Filament/app/Themes/ThemeService.php');
    assert.match(provider, /forms\.components\.appearance-picker/);
    assert.match(provider, /ThemePicker::make\(\$key\)/);
    assert.match(service, /function\s+save\(/);
});
