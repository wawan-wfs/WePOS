/**
 * Store-wide appearance defaults (Pengaturan → Tampilan).
 * - accent colour: regenerates the whole `--color-primary-*` scale from one hex value
 * - theme / compact sidebar: only *defaults* — a user's own choice (localStorage) always wins
 */

export const ACCENT_PRESETS = [
    { value: '#0d9488', label: 'Emerald' },
    { value: '#10b981', label: 'Zamrud' },
    { value: '#06b6d4', label: 'Cyan' },
    { value: '#3b82f6', label: 'Biru' },
    { value: '#6366f1', label: 'Indigo' },
    { value: '#8b5cf6', label: 'Ungu' },
    { value: '#ec4899', label: 'Pink' },
    { value: '#ef4444', label: 'Merah' },
    { value: '#f97316', label: 'Oranye' },
    { value: '#f59e0b', label: 'Amber' },
];

export const DEFAULT_ACCENT = '#0d9488';

export const isHex = (v: unknown): v is string => typeof v === 'string' && /^#[0-9a-f]{6}$/i.test(v);

/** WCAG 2.1 relative luminance for a 6-digit hex color, to pick readable text on primary fills. */
export function onPrimaryFor(hex: string): '#111315' | '#ffffff' {
    if (!isHex(hex)) return '#ffffff';
    const raw = hex.slice(1);
    const channels = [0, 2, 4].map((offset) => {
        const srgb = parseInt(raw.slice(offset, offset + 2), 16) / 255;
        return srgb <= 0.03928 ? srgb / 12.92 : Math.pow((srgb + 0.055) / 1.055, 2.4);
    });
    const luminance = 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
    return luminance > 0.36 ? '#111315' : '#ffffff';
}

const SHADES: Record<string, string> = {
    '50': 'color-mix(in srgb, {c} 10%, white)',
    '100': 'color-mix(in srgb, {c} 20%, white)',
    '200': 'color-mix(in srgb, {c} 38%, white)',
    '300': 'color-mix(in srgb, {c} 60%, white)',
    '400': 'color-mix(in srgb, {c} 80%, white)',
    '500': '{c}',
    '600': 'color-mix(in srgb, {c} 86%, black)',
    '700': 'color-mix(in srgb, {c} 70%, black)',
    '800': 'color-mix(in srgb, {c} 54%, black)',
    '900': 'color-mix(in srgb, {c} 40%, black)',
};

/** Apply (or clear, when null / default) the accent colour on <html>. */
export function applyAccent(hex?: string | null) {
    if (typeof document === 'undefined') return;
    const root = document.documentElement;
    if (!isHex(hex) || hex.toLowerCase() === DEFAULT_ACCENT) {
        Object.keys(SHADES).forEach((k) => root.style.removeProperty(`--color-primary-${k}`));
        root.style.setProperty('--color-on-primary', '#ffffff');
        return;
    }
    Object.entries(SHADES).forEach(([k, tpl]) => root.style.setProperty(`--color-primary-${k}`, tpl.replace('{c}', hex)));
    root.style.setProperty('--color-on-primary', onPrimaryFor(hex));
}
