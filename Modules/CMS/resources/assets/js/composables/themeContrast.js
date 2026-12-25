/** Color tokens for WCAG-aware rendering. Saved CMS preset colors remain unchanged. */
const FALLBACK = '#2563eb';

export function parseHex(value) {
    if (typeof value !== 'string') return null;
    const match = /^#([\da-f]{6})$/i.exec(value.trim());
    return match ? [0, 2, 4].map((i) => parseInt(match[1].slice(i, i + 2), 16)) : null;
}

function hex(channels) {
    return `#${channels
        .map((channel) =>
            Math.max(0, Math.min(255, Math.round(channel)))
                .toString(16)
                .padStart(2, '0'),
        )
        .join('')}`;
}

export function luminance(color) {
    const rgb = parseHex(color) || parseHex(FALLBACK);
    const linear = rgb.map((n) => {
        const channel = n / 255;
        return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
    });
    return linear[0] * 0.2126 + linear[1] * 0.7152 + linear[2] * 0.0722;
}

export function contrast(a, b) {
    const light = Math.max(luminance(a), luminance(b));
    const dark = Math.min(luminance(a), luminance(b));
    return (light + 0.05) / (dark + 0.05);
}

function mix(a, b, amount) {
    const first = parseHex(a) || parseHex(FALLBACK);
    const second = parseHex(b) || parseHex(FALLBACK);
    return hex(first.map((n, i) => n * (1 - amount) + second[i] * amount));
}

function readable(base, background, minimum, darkMode) {
    const original = parseHex(base) ? base.toLowerCase() : FALLBACK;
    if (contrast(original, background) >= minimum) return original;
    const destination = darkMode ? '#ffffff' : '#000000';
    // Binary search minimizes the adjustment while meeting the requested threshold.
    let low = 0;
    let high = 1;
    for (let i = 0; i < 20; i++) {
        const middle = (low + high) / 2;
        if (contrast(mix(original, destination, middle), background) >= minimum) high = middle;
        else low = middle;
    }
    return mix(original, destination, high);
}

export function themeColorTokens(primary, darkMode = false) {
    const base = parseHex(primary) ? primary.toLowerCase() : FALLBACK;
    const surface = darkMode ? '#111b2d' : '#ffffff';
    const page = darkMode ? '#0c1424' : '#f8fafc';
    const button = readable(base, page, 3, darkMode);
    const label = contrast(button, '#ffffff') >= contrast(button, '#111827') ? '#ffffff' : '#111827';
    const chipBackground = mix(darkMode ? '#17263d' : '#eef4fa', button, darkMode ? 0.2 : 0.12);
    return {
        primary: button,
        onPrimary: label,
        ink: readable(base, surface, 4.5, darkMode),
        icon: readable(base, chipBackground, 4.5, darkMode),
        chipBackground,
        chipBorder: mix(chipBackground, darkMode ? '#96aecb' : '#9baec3', 0.22),
    };
}
