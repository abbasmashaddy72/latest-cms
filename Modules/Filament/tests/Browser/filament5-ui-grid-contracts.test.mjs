import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { join, dirname, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..', '..');
const source = (path) => readFileSync(join(root, path), 'utf8');

function walk(dir, extension) {
    return readdirSync(join(root, dir), { withFileTypes: true }).flatMap((entry) => {
        const next = join(dir, entry.name);
        return entry.isDirectory()
            ? walk(next, extension)
            : entry.isFile() && entry.name.endsWith(extension)
              ? [next]
              : [];
    });
}
const php = walk('Modules', '.php').concat(walk('app', '.php'));
const blades = walk('Modules', '.blade.php').concat(walk('resources', '.blade.php'));
const phpSource = () => php.map((file) => source(file)).join('\n');

test('all module PHP sources avoid lg-default three-plus column layouts', () => {
    assert.equal(readdirSync(join(root, 'Modules'), { withFileTypes: true }).filter((f) => f.isDirectory()).length, 21);
    const legacy = php.filter((file) => /->columns\(\s*[3-9]\s*\)/.test(source(file)));
    assert.deepEqual(legacy, [], `Unconverted scalar grids: ${legacy.join(', ')}`);
    assert.equal(/->columns\(\[\s*'lg'\s*=>\s*[3-9]/.test(phpSource()), false);
});

test('no schema creates extra implicit mobile tracks from default columnSpan arrays', () => {
    const candidates = php.filter((file) =>
        /->columnSpan\(\[\s*'default'\s*=>\s*(?:[2-9]|\d{2,})\s*,/.test(source(file)),
    );
    assert.deepEqual(candidates, []);
    for (const path of [
        'Modules/CRM/app/Filament/Resources/LeadResource.php',
        'Modules/InCore/app/Filament/Concerns/BuildsInsuranceForms.php',
    ]) {
        assert.match(source(path), /'default' => 1,\s*'2xl' =>/);
    }
});

test('six-track notification template spans activate only with its parent', () => {
    const template = source('Modules/Comms/app/Filament/Resources/TemplateResource.php');
    assert.match(template, /'md' => 2,\s*'2xl' => 6/);
    assert.equal((template.match(/'2xl' => 3,/g) ?? []).length >= 2, true);
    assert.equal((template.match(/'2xl' => 2,/g) ?? []).length >= 3, true);
});

test('insurance company twelve-track column spans activate with twelve-column root', () => {
    const resource = source('Modules/InCore/app/Filament/Resources/InsuranceCompanyResource.php');
    assert.match(resource, /BuildsInsuranceForms::insuranceCompany\(columnSpan:\s*\[\s*5,\s*7/);
    assert.match(resource, /'2xl' => 12,\s*\]\);/);
});

test('Portal contact infolist nests within available parent columns at mobile and lg', () => {
    const portal = source('Modules/Portal/app/Filament/Concerns/BuildsPortalInfolists.php');
    assert.match(portal, /->columnSpan\(\[\s*'default' => 1,\s*'lg' => 2,\s*'2xl' => 5/);
});

test('policy form source and interactivity hooks stay present after layout migration', () => {
    const insurance = source('Modules/InCore/app/Filament/Concerns/BuildsInsuranceForms.php');
    assert.match(insurance, /calculateFormValues\(\)/);
    assert.match(insurance, /PremiumSplit::first\(/);
    assert.match(insurance, /->afterStateUpdated\(/);
    assert.match(insurance, /->dehydrated\(/);
    assert.match(insurance, /->visible\(/);
});

test('all five panel providers and native Filament 5 stack are retained', () => {
    const composer = source('composer.json');
    const packageInfo = JSON.parse(source('package.json'));
    assert.match(composer, /"filament\/filament"\s*:\s*"\^5\.0"/);
    assert.match(packageInfo.devDependencies.tailwindcss, /^\^4/);
    for (const name of ['Central', 'Insure360', 'CMS', 'Customer', 'SubAgent']) {
        assert.match(source(`app/Providers/Filament/${name}PanelProvider.php`), /class\s+\w+PanelProvider/);
    }
});

test('legacy Filament Placeholder and ContentEditor constructors are absent', () => {
    assert.doesNotMatch(phpSource(), /\b(?:Placeholder|ContentEditor)::make\(/);
});

test('shared CSS does not force native Filament action/input geometry', () => {
    const css = source('Modules/Filament/resources/css/compact.css');
    assert.doesNotMatch(css, /\.fi-btn\s*\{\s*@apply[^}]*\bpx-3\.5!/);
    assert.doesNotMatch(css, /\.fi-input,\s*\.fi-select-input-btn\s*\{/);
    assert.doesNotMatch(css, /\.fi-main\s*\{\s*@apply\s+px-12!/);
    assert.doesNotMatch(css, /\.fi-header\s*\{\s*@apply[^}]*-mx-12!/);
    assert.doesNotMatch(css, /\.fi-ta-cell:first-of-type:not\(:has\(/);
    const sleek = source('Modules/Filament/resources/css/themes/sleek.css');
    assert.doesNotMatch(sleek, /div:has\(> \* > \.fi-section\.fi-aside\)/);
});

test('theme palette is still dynamically injected without forced fixed primary', () => {
    const palette = source('Modules/Filament/resources/views/filament/theme-palette.blade.php');
    assert.match(palette, /@foreach\s*\(\$palette as \$shade => \$channels\)/);
    assert.match(palette, /--primary-\{\{ \$shade \}\}: \{\{ \$channels \}\};/);
    assert.doesNotMatch(source('Modules/Filament/resources/css/compact.css'), /--(?:color-)?primary-[\w-]+\s*:/);
});

test('responsive Filament dashboard, page and modal Blade views are present and stacked on mobile', () => {
    assert.ok(blades.length > 150, `Expected to audit complete Blade collection, found ${blades.length}`);
    assert.match(
        source('Modules/HRM/resources/views/filament/pages/organization-hierarchy.blade.php'),
        /grid grid-cols-1 gap-2 sm:grid-cols-3/,
    );
    assert.match(
        source('Modules/InCore/resources/views/filament/pages/company-report.blade.php'),
        /sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5/,
    );
    assert.match(
        source('Modules/InCore/resources/views/filament/resources/policies/review.blade.php'),
        /sm:grid-cols-2 2xl:grid-cols-5/,
    );
});
