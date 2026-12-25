import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const settings = readFileSync('Modules/Filament/app/Pages/SettingsPage.php', 'utf8');
const config = readFileSync('config/custom.php', 'utf8');
const plans = readFileSync('Modules/Tenant/app/Filament/Central/Resources/PlanResource.php', 'utf8');
const panelDefaults = readFileSync('Modules/Filament/app/Panel/PanelDefaults.php', 'utf8');

test('tab identifier is stable and non-inheritable', () => {
    assert.ok(
        settings.includes(
            "->key($combined ? 'theme-appearance' : str_replace('_', '-', $section->key), isInheritable: false)",
        ),
    );
    assert.ok(settings.includes("->persistTabInQueryString('tab')"));
    assert.ok(!settings.includes('?tab=-theme-appearance-tab'));
});

test('post-save theme redirect stays on theme tab', () => {
    assert.ok(settings.includes("$this->themeReloadUrl() . '?tab=theme-appearance'"));
});

test('semantic panel colors resolve from the configurable Filament 5 color palette', () => {
    assert.match(config, /'color'\s*=>\s*\[/);
    for (const semantic of ['primary', 'gray', 'success', 'danger', 'info', 'warning']) {
        assert.match(config, new RegExp(`'${semantic}'\\s*=>\\s*'[A-Za-z]+'`), `Missing semantic color ${semantic}`);
    }
    assert.ok(panelDefaults.includes('->colors($this->colors())'));
    assert.ok(panelDefaults.includes("config('custom.color', [])"));
    assert.ok(panelDefaults.includes('Color::{$color}'));
    assert.doesNotMatch(panelDefaults, /'success'\s*=>\s*'#[0-9a-f]{6}'/i);
});

test('plan boolean controls retain accessible Filament 5 boolean and grouped semantics', () => {
    for (const key of ['is_active', 'has_trial', 'allow_module_overrides', 'is_recommended']) {
        const start = plans.indexOf(`ToggleButtons::make('${key}')`);
        assert.ok(start >= 0, key);
        const next = plans.slice(start, start + 230);
        assert.ok(next.includes('->boolean()'), `${key}: boolean choices`);
        assert.ok(next.includes('->grouped()'), `${key}: grouped choices`);
        assert.ok(next.includes('->label('), `${key}: accessible label`);
        assert.ok(!next.includes('->colors(['), `${key}: no inline hard-coded colors`);
    }
});
