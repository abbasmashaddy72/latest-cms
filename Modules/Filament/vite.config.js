import { readFileSync } from 'node:fs';

const appearances = JSON.parse(readFileSync(new URL('./resources/css/themes/catalogue.json', import.meta.url), 'utf8'));

export const paths = [
    ...new Set([
        'Modules/Filament/resources/css/theme.css',
        ...Object.values(appearances).map((appearance) => appearance.asset),
        'Modules/Filament/resources/css/compact.css',
        'Modules/Filament/resources/js/scroll-fix.js',
        'Modules/Filament/resources/js/custom.js',
        'Modules/Filament/resources/js/rich-editor/index.js',
    ]),
];
