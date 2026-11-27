const parseColor = (value) => {
    if (!value) return null;

    const normalized = value.trim();
    const hex = normalized.match(/^#([\da-f]{3}|[\da-f]{6})$/i);
    if (hex) {
        const digits = hex[1].length === 3
            ? [...hex[1]].map((digit) => digit + digit).join('')
            : hex[1];
        return [0, 2, 4].map((index) => parseInt(digits.slice(index, index + 2), 16));
    }

    const rgb = normalized.match(/^rgba?\(([^)]+)\)$/i);
    if (!rgb) return null;

    const channels = rgb[1].split(/[\s,/]+/).filter(Boolean).slice(0, 3);
    if (channels.length !== 3) return null;
    return channels.map((channel) => Math.max(0, Math.min(255, Number.parseFloat(channel))));
};

const luminance = ([red, green, blue]) => {
    const linear = [red, green, blue].map((channel) => {
        const value = channel / 255;
        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    });
    return linear[0] * 0.2126 + linear[1] * 0.7152 + linear[2] * 0.0722;
};

const contrast = (foreground, background) => {
    const values = [luminance(foreground), luminance(background)].sort((a, b) => b - a);
    return (values[0] + 0.05) / (values[1] + 0.05);
};

const toHex = (color) => `#${color.map((channel) => Math.round(channel).toString(16).padStart(2, '0')).join('')}`;

const mix = (from, to, amount) => from.map((channel, index) => channel + (to[index] - channel) * amount);

const readableText = (seed, surfaces, preferredText) => {
    if (!seed || !surfaces.length) return seed ? toHex(seed) : '';
    if (surfaces.every((surface) => contrast(seed, surface) >= 4.6)) return toHex(seed);

    if (preferredText && surfaces.every((surface) => contrast(preferredText, surface) >= 4.6)) {
        let low = 0;
        let high = 1;
        for (let step = 0; step < 16; step += 1) {
            const amount = (low + high) / 2;
            const candidate = mix(seed, preferredText, amount);
            if (surfaces.every((surface) => contrast(candidate, surface) >= 4.6)) high = amount;
            else low = amount;
        }
        return toHex(mix(seed, preferredText, high));
    }

    const black = [0, 0, 0];
    const white = [255, 255, 255];
    const minimumContrast = (candidate) => Math.min(...surfaces.map((surface) => contrast(candidate, surface)));
    return toHex(minimumContrast(black) >= minimumContrast(white) ? black : white);
};

export const applyThemeColors = (brandValue) => {
    const root = document.documentElement;
    root.style.setProperty('--brand', brandValue);

    const styles = getComputedStyle(root);
    const surfaces = ['--surface-card', '--surface-hover', '--bg-oled']
        .map((token) => parseColor(styles.getPropertyValue(token)))
        .filter(Boolean);
    const preferredText = parseColor(styles.getPropertyValue('--text-main'));
    const brand = parseColor(brandValue);

    root.style.setProperty('--brand-text', readableText(brand, surfaces, preferredText));

    [
        ['--status-active', '--status-active-text'],
        ['--status-pending', '--status-pending-text'],
        ['--status-suspended', '--status-suspended-text'],
        ['--status-info', '--status-info-text'],
        ['--status-reactivated', '--status-reactivated-text'],
    ].forEach(([colorToken, textToken]) => {
        const color = parseColor(styles.getPropertyValue(colorToken));
        if (color) root.style.setProperty(textToken, readableText(color, surfaces, preferredText));
    });

    if (brand) {
        const black = [0, 0, 0];
        const white = [255, 255, 255];
        root.style.setProperty('--action-primary-bg', brandValue);
        root.style.setProperty('--action-primary-fg', contrast(black, brand) >= contrast(white, brand) ? '#000000' : '#ffffff');
    }
};