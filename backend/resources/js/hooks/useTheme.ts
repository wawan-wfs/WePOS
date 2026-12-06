import { useCallback, useSyncExternalStore } from 'react';

export type Theme = 'dark' | 'light';

const STORAGE_KEY = 'wepos-theme';
const listeners = new Set<() => void>();

function readInitial(): Theme {
    if (typeof window === 'undefined') return 'dark';
    try {
        const saved = window.localStorage.getItem(STORAGE_KEY) as Theme | null;
        if (saved === 'dark' || saved === 'light') return saved;
        if (window.matchMedia?.('(prefers-color-scheme: light)').matches) return 'light';
    } catch {
        /* storage blocked */
    }
    return 'dark';
}

let current: Theme = readInitial();

function apply(theme: Theme) {
    if (typeof document !== 'undefined') {
        document.documentElement.setAttribute('data-theme', theme);
        document.documentElement.style.colorScheme = theme;
    }
}

apply(current);

function setTheme(next: Theme) {
    if (next === current) return;
    current = next;
    try {
        window.localStorage.setItem(STORAGE_KEY, next);
    } catch {
        /* ignore */
    }
    apply(next);
    listeners.forEach((l) => l());
}

function subscribe(listener: () => void) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

// Keep tabs in sync
if (typeof window !== 'undefined') {
    window.addEventListener('storage', (e) => {
        if (e.key === STORAGE_KEY && (e.newValue === 'dark' || e.newValue === 'light')) setTheme(e.newValue);
    });
}

/** Store-wide default (Pengaturan → Tampilan). Ignored once the user has picked a theme themselves. */
export function applyDefaultTheme(pref?: string | null) {
    try {
        if (window.localStorage.getItem(STORAGE_KEY)) return;
    } catch {
        /* storage blocked: fall through and apply */
    }
    const next: Theme | null = pref === 'light' || pref === 'dark' ? pref : pref === 'auto' ? (window.matchMedia?.('(prefers-color-scheme: light)').matches ? 'light' : 'dark') : null;
    if (!next || next === current) return;
    current = next; // not persisted: it is a default, not a choice
    apply(next);
    listeners.forEach((l) => l());
}

/** Clear explicit user override so store default / OS preference applies cleanly. */
export function clearUserThemeOverride() {
    try {
        window.localStorage.removeItem(STORAGE_KEY);
    } catch {
        /* ignore */
    }
}

/**
 * Shared theme state (one source of truth for every component) persisted in localStorage.
 * The initial value is also applied by the inline script in app.blade.php to avoid a flash.
 */
export function useTheme() {
    const theme = useSyncExternalStore(subscribe, () => current, () => 'dark' as Theme);

    const toggleTheme = useCallback(() => setTheme(current === 'dark' ? 'light' : 'dark'), []);
    const setThemeValue = useCallback((t: Theme) => setTheme(t), []);

    return { theme, toggleTheme, setTheme: setThemeValue, isDark: theme === 'dark' };
}
