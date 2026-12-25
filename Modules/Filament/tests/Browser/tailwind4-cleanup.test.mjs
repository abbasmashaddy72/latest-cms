import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const root = fileURLToPath(new URL('../../../../', import.meta.url));
const read = (path) => readFileSync(join(root, path), 'utf8');
const configs = [
    'tailwind.config.js',
    'resources/css/tailwind.config.js',
    'Modules/Filament/resources/css/tailwind.config.js',
    'Modules/CMS/resources/assets/tailwind.config.js',
    'tailwind-pdf.config.js',
];

test('Tailwind 4 entrypoints own their configuration without legacy JS configs', () => {
    for (const path of configs) assert.equal(existsSync(join(root, path)), false, `Legacy config remains: ${path}`);

    const app = read('resources/css/app.css');
    assert.match(app, /@import 'tailwindcss' source\(none\) important;/);
    assert.match(app, /@theme\s*\{/);
    assert.match(app, /--animate-path: movePath/);
    assert.match(app, /@plugin '@tailwindcss\/typography';/);
    assert.match(app, /@source inline\('/);

    const cms = read('Modules/CMS/resources/assets/css/vue.css');
    assert.match(cms, /@plugin '@tailwindcss\/forms';/);
    assert.match(cms, /@plugin '@tailwindcss\/typography';/);
    assert.match(cms, /@custom-variant dark \(&:where\(\.dark, \.dark \*\)\);/);

    const filament = read('Modules/Filament/resources/css/theme.css');
    assert.match(filament, /vendor\/filament\/filament\/resources\/css\/theme\.css/);
    assert.match(filament, /@source inline\('/);
    const compact = read('Modules/Filament/resources/css/compact.css');
    assert.match(compact, /@reference 'tailwindcss';/);
    assert.doesNotMatch(compact, /@import\s+['"]tailwindcss['"]/);
    for (const contents of [app, cms, filament, compact]) assert.doesNotMatch(contents, /@config\s/);
});

test('all explicit source paths and theme assets exist', () => {
    for (const stylesheet of [
        'resources/css/app.css',
        'Modules/CMS/resources/assets/css/vue.css',
        'Modules/Filament/resources/css/theme.css',
        'resources/css/pdf.css',
    ]) {
        const contents = read(stylesheet);
        const directory = dirname(join(root, stylesheet));
        for (const [, relative] of contents.matchAll(/@source\s+['"]([^'"{}]+)['"];?/g)) {
            if (relative.includes('/vendor/') && !existsSync(resolve(directory, relative))) {
                continue; // Composer dependencies are not part of the source-only archive.
            }
            assert.ok(existsSync(resolve(directory, relative)), `${stylesheet}: missing @source ${relative}`);
        }
    }
    const catalogue = JSON.parse(read('Modules/Filament/resources/css/themes/catalogue.json'));
    const vite = read('Modules/Filament/vite.config.js');
    assert.match(vite, /appearance\.asset/);
    for (const appearance of Object.values(catalogue)) {
        assert.ok(existsSync(join(root, appearance.asset)), `Missing theme asset: ${appearance.asset}`);
    }
});

test('PDF input sources are retained and the v4 CLI is used', () => {
    const pdf = read('resources/css/pdf.css');
    const pkg = JSON.parse(read('package.json'));
    assert.match(pdf, /Modules\/Base\/resources\/views\/components\/pdf/);
    for (const moduleName of ['InCore', 'CRM', 'HRM']) {
        assert.match(pdf, new RegExp(`Modules/${moduleName}/resources/views/pdf`));
    }
    assert.equal(pkg.scripts['build:pdf'], 'tailwindcss -i resources/css/pdf.css -o public/css/pdf.css');
    assert.ok(pkg.devDependencies['@tailwindcss/cli']);
    assert.ok(pkg.devDependencies['@tailwindcss/postcss']);
});

test('unused npm integrations and lockfile orphans are removed, required packages remain', () => {
    const pkg = JSON.parse(read('package.json'));
    const lock = JSON.parse(read('package-lock.json'));
    const deps = { ...pkg.dependencies, ...pkg.devDependencies };
    for (const obsolete of ['flowbite', 'fslightbox', 'sass', 'sortablejs']) {
        assert.equal(deps[obsolete], undefined, `Unused dependency ${obsolete} still installed`);
        assert.equal(lock.packages[`node_modules/${obsolete}`], undefined, `Orphan ${obsolete} in lockfile`);
    }
    for (const required of [
        '@tailwindcss/forms',
        '@tailwindcss/typography',
        '@tailwindcss/cli',
        'postcss',
        'alpinejs',
        'axios',
        'vue',
        'vite',
        'playwright',
        'remixicon',
    ]) {
        assert.ok(deps[required], `Required dependency ${required} missing`);
    }
    assert.deepEqual(lock.packages[''].devDependencies, pkg.devDependencies);
    assert.deepEqual(lock.packages[''].dependencies ?? {}, pkg.dependencies ?? {});
    assert.doesNotMatch(read('resources/js/app.js'), /flowbite|fslightbox/);
    assert.doesNotMatch(read('resources/css/app.css'), /flowbite/);
    const postcss = read('postcss.config.js');
    assert.match(postcss, /'@tailwindcss\/postcss'/);
    assert.doesNotMatch(postcss, /autoprefixer|postcss-import/);
});
