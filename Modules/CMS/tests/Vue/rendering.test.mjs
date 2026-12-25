import test, { before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
let server;
before(async () => {
    server = await createServer({
        configFile: false,
        plugins: [vue()],
        server: { middlewareMode: true },
        appType: 'custom',
    });
});
after(async () => {
    await server.close();
});
const site = {
    title: 'Insure360',
    home: '/',
    primary: '#1d4ed8',
    radius: 16,
    blur: 12,
    opacity: 0.9,
    body_font: 'Inter',
    heading_font: 'Lora',
    mode: 'light',
    surface: 'glass',
    settings: { show_header: true, show_footer: true, mobile_navigation: true },
    contact: {},
    menus: { header: [{ label: 'Home', url: '/', icon: 'ri-home-line', children: [] }], footer: [], mobile: [] },
    translations: {},
};
async function render(component, props, context = { site, preview: false }) {
    const module = await server.ssrLoadModule(`/Modules/CMS/resources/assets/js/vue/${component}.vue`);
    return renderToString(createSSRApp(module.default, props).provide('website', context));
}
test('public app renders Vue website with theme variables and CMS menus', async () => {
    const html = await render('WebsiteApp', {
        payload: { site, page: { title: 'Insurance operations', sections: [], extra: {} }, preview: false },
    });
    assert.match(html, /Insurance operations/);
    assert.match(html, /--body-font/);
    assert.match(html, /data-surface="glass"/);
    assert.match(html, /Home/);
});
const legacy = [
    'accordion',
    'card.button-text',
    'card.icon',
    'card.left',
    'card.right',
    'card.stats',
    'card.testimonial',
    'card.top',
    'custom.contact-card',
    'custom.map',
    'image-video',
    'media.gallery',
    'media.sponsor',
    'rich-text',
    'tab.horizontal',
    'tab.vertical',
];
for (const name of legacy) {
    test(`retained block ${name} renders its public data contract`, async () => {
        const html = await render('Block', {
            uid: 'test',
            block: {
                name,
                columns: 1,
                items: [
                    {
                        title: 'Cover options',
                        html: '<p>Helpful content</p>',
                        message: 'Advice',
                        number: '42',
                        rating: 4,
                        icon: 'ri-car-line',
                        images: ['/image.jpg'],
                        url: '/contact',
                    },
                ],
            },
        });
        assert.match(html, new RegExp(`data-block="${name.replace('.', '\\.')}`));
        assert.ok(!html.includes('[object Object]'));
    });
}
test('all header/footer variants render their distinct structure', async () => {
    for (const header of ['clean', 'colored'])
        assert.match(
            await render('SiteHeader', { site: { ...site, header }, dark: false }),
            new RegExp(`data-header="${header}"`),
        );
    for (const footer of ['regular', 'dual_tone'])
        assert.match(await render('SiteFooter', { site: { ...site, footer } }), new RegExp(`data-footer="${footer}"`));
});
test('preview forms disable submission using the actual FormView', async () => {
    const form = {
        name: 'Contact',
        preview: true,
        fields: [{ name: 'email', label: 'Email', type: 'email', required: true }],
    };
    const html = await render('FormView', { form, uid: 'form' }, { site, preview: true });
    assert.match(html, /disabled/);
    assert.match(html, /type="email"/);
});
test('mobile navigation derives labels and More from configuration', async () => {
    const menus = Array.from({ length: 6 }, (_, index) => ({
        label: `Destination ${index}`,
        url: `/page-${index}`,
        icon: 'ri-car-line',
    }));
    const html = await render('MobileNavigation', {
        site: { ...site, settings: { mobile_items: 4 }, menus: { mobile: menus } },
    });
    assert.match(html, /Destination 0/);
    assert.match(html, /more/);
    assert.ok(!html.includes('Destination 5'));
});
test('map SSR preserves accessible layout before Leaflet mounts', async () => {
    const html = await render('MapView', { location: { latitude: 17.385, longitude: 78.4867 }, height: 360, zoom: 14 });
    assert.match(html, /data-map-view/);
    assert.match(html, /360px/);
});

for (const name of ['hero', 'buttons', 'pricing', 'services', 'form']) {
    test(`new registry block ${name} renders production components`, async () => {
        const form = { name: 'Contact', preview: true, fields: [{ name: 'email', label: 'Email', type: 'email' }] };
        const html = await render('Block', {
            uid: 'new',
            block: {
                name,
                columns: 1,
                form,
                items: [
                    {
                        title: 'Cover',
                        description: 'Options',
                        html: '<p>Options</p>',
                        url: '/contact',
                        button: 'Contact',
                        number: '100',
                    },
                ],
            },
        });
        assert.match(html, new RegExp(`data-block="${name}"`));
        if (name === 'form') assert.match(html, /type="email"/);
    });
}

test('the shared registry resolves every exact stored block key', async () => {
    const { blockDefinitions, blockComponents } = await server.ssrLoadModule(
        '/Modules/CMS/resources/assets/js/vue/blockRegistry.js',
    );
    assert.equal(blockDefinitions.length, 21);
    assert.deepEqual(
        Object.keys(blockComponents).sort(),
        blockDefinitions.map((definition) => definition.block_name).sort(),
    );
    assert.equal(blockDefinitions.filter((definition) => definition.legacy_view).length, 16);
});

test('testimonial preserves quotation, author and bounded rating semantics', async () => {
    const html = await render('Block', {
        uid: 'quote',
        block: {
            name: 'card.testimonial',
            items: [{ title: 'A Customer', message: 'Helpful advice', rating: 4, image: '/portrait.jpg' }],
        },
    });
    assert.match(html, /<blockquote[^>]*>Helpful advice<\/blockquote>/);
    assert.match(html, /<figcaption/);
    assert.match(html, /A Customer/);
    assert.match(html, /★★★★☆/);
});

test('map block keeps its selected map instead of overriding it with the site location', async () => {
    const map = 'https://www.openstreetmap.org/export/embed.html?bbox=1,2,3,4';
    const html = await render(
        'Block',
        {
            uid: 'map',
            block: { name: 'custom.map', items: [{ title: 'Branch', map, url: map, button: 'Directions' }] },
        },
        { site: { ...site, contact: { location: { latitude: 1, longitude: 2 } } }, preview: false },
    );
    assert.match(html, /Directions/);
    assert.match(html, /load map/);
    assert.doesNotMatch(html, /aria-label="our location"/);
});

test('gallery flattens multiple records into individual image tiles', async () => {
    const html = await render('Block', {
        uid: 'gallery',
        block: { name: 'media.gallery', columns: 3, items: [{ images: ['/a.jpg', '/b.jpg'] }, { images: ['/c.jpg'] }] },
    });
    assert.equal((html.match(/<img /g) || []).length, 3);
    assert.match(html, /<dialog/);
});

test('Top Card keeps the document action and Image Video keeps external links', async () => {
    const card = await render('Block', {
        uid: 'download',
        block: { name: 'card.top', items: [{ title: 'Guide', download: '/document.pdf' }] },
    });
    assert.match(card, /href="\/document.pdf"/);
    const video = await render('Block', {
        uid: 'video',
        block: {
            name: 'image-video',
            items: [{ title: 'Advice', url: 'https://example.test/video', button: 'Open video' }],
        },
    });
    assert.match(video, /href="https:\/\/example.test\/video"/);
    assert.match(video, /Open video/);
});

test('block heroes use h2 and preserve sanitized rich content', async () => {
    const html = await render('Block', {
        uid: 'campaign',
        block: { name: 'hero', items: [{ title: 'Campaign', html: '<p>Flexible cover</p>' }] },
    });
    assert.match(html, /<h2/);
    assert.doesNotMatch(html, /<h1/);
    assert.match(html, /<p>Flexible cover<\/p>/);
});

test('unsupported types have an editor notice and no public generic-card fallback', async () => {
    assert.equal(await render('Block', { uid: 'unknown', block: { name: 'unsupported', items: [] } }), '<!---->');
    assert.match(
        await render('Block', { uid: 'unknown', block: { name: 'unsupported', items: [] } }, { site, preview: true }),
        /unsupported block/,
    );
});

test('public CAPTCHA has a visible verification state and preview never offers verification', async () => {
    const form = { name: 'Enquiry', captcha: true, fields: [{ name: 'email', label: 'Email', type: 'email' }] };
    const live = await render('FormView', { uid: 'live', form });
    assert.match(live, /data-form-verification/);
    assert.match(live, /verify form/);
    const preview = await render('FormView', { uid: 'preview', form }, { site, preview: true });
    assert.doesNotMatch(preview, /data-form-verification/);
    assert.match(preview, /disabled/);
    assert.match(await render('FormVerification', { state: 'verifying' }), /aria-busy="true"/);
    assert.match(await render('FormVerification', { state: 'verified' }), /verification complete/);
    assert.match(await render('FormVerification', { state: 'error', error: 'Expired' }), /Expired/);
});
