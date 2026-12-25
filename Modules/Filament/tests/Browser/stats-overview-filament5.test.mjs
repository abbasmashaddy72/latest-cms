import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../../../', import.meta.url));
const read = (name) => fs.readFileSync(path.join(root, name), 'utf8');
const view = read('resources/views/vendor/filament-widgets/stats-overview-widget/stat.blade.php');

test('Filament 5 stat view retains accessibility, compact card hierarchy and Tailwind 4 utilities', () => {
    for (const required of [
        'fi-wi-stats-overview-stat-content',
        'fi-wi-stats-overview-stat-label',
        'fi-wi-stats-overview-stat-value',
        'fi-wi-stats-overview-stat-placeholder',
        'fi-wi-stats-overview-stat-description',
        'min-w-0',
        'break-words',
        'size-5!',
        'leading-tight!',
        'aria-hidden="true"',
        'pointer-events-none',
    ]) {
        assert.ok(view.includes(required), `Missing accessibility or responsive UI element: ${required}`);
    }
    assert.doesNotMatch(view, /sm:pr-16|size-14|size-12/);
    assert.match(view, /\{\{ \$getLabel\(\) \}\}/);
    assert.match(view, /\{\{ \$value \}\}/);
    assert.match(view, /\{\{ \$getPlaceholder\(\) \}\}/);
});

test('Filament 5 color mapping stays dynamic for description and chart', () => {
    assert.match(view, /->color\(DescriptionComponent::class, \$descriptionColor\)/);
    assert.match(view, /->color\(StatsOverviewWidgetStatChartComponent::class, \$chartColor\)/);
    assert.match(view, /fi-wi-stats-overview-stat-chart-bg-color/);
    assert.match(view, /fi-wi-stats-overview-stat-chart-border-color/);
    assert.doesNotMatch(view, /get_color_css_variables|text-custom-|--primary-600:|!important/);
});

test('Alpine and Livewire chart integration uses Filament 5 rather than obsolete hooks', () => {
    assert.match(view, /\bx-load\b/);
    assert.match(view, /\bwire:ignore\b/);
    assert.match(view, /\$getKey\(false\)/);
    assert.match(view, /FilamentAsset::getAlpineComponentSrc/);
    assert.match(view, /x-ref="canvas"/);
    assert.doesNotMatch(view, /ax-load|dataChecksum|generateDataChecksum|FilamentView::hasSpaMode/);
});

test('Vite explicitly scans the published Blade widget override', () => {
    const css = read('Modules/Filament/resources/css/theme.css');
    assert.match(css, /@source '\.\.\/\.\.\/\.\.\/\.\.\/resources\/views'/);
    assert.match(css, /vendor\/filament\/filament\/resources\/css\/theme\.css/);
});
