import { useCallback, useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

/** Debounced copy of a value. */
export function useDebouncedValue<T>(value: T, delay = 350): T {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const id = setTimeout(() => setDebounced(value), delay);
        return () => clearTimeout(id);
    }, [value, delay]);
    return debounced;
}

/** localStorage-backed state that never throws (private mode / SSR safe). */
export function useLocalStorage<T>(key: string, initial: T): [T, (value: T | ((prev: T) => T)) => void] {
    const [state, setState] = useState<T>(() => {
        if (typeof window === 'undefined') return initial;
        try {
            const raw = window.localStorage.getItem(key);
            return raw !== null ? (JSON.parse(raw) as T) : initial;
        } catch {
            return initial;
        }
    });

    const set = useCallback(
        (value: T | ((prev: T) => T)) => {
            setState((prev) => {
                const next = typeof value === 'function' ? (value as (p: T) => T)(prev) : value;
                try {
                    window.localStorage.setItem(key, JSON.stringify(next));
                } catch {
                    /* ignore quota / privacy mode */
                }
                return next;
            });
        },
        [key]
    );

    return [state, set];
}

export function useOnlineStatus(): boolean {
    const [online, setOnline] = useState<boolean>(() =>
        typeof navigator === 'undefined' ? true : navigator.onLine
    );
    useEffect(() => {
        const up = () => setOnline(true);
        const down = () => setOnline(false);
        window.addEventListener('online', up);
        window.addEventListener('offline', down);
        return () => {
            window.removeEventListener('online', up);
            window.removeEventListener('offline', down);
        };
    }, []);
    return online;
}

type HotkeyHandler = (event: KeyboardEvent) => void;

function isTypingTarget(target: EventTarget | null): boolean {
    const el = target as HTMLElement | null;
    if (!el) return false;
    const tag = el.tagName;
    return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || el.isContentEditable;
}

/**
 * Register global hotkeys. Keys use `event.key` (e.g. 'F2', 'Escape', '/', 'k').
 * Prefix with `mod+` for Ctrl/Cmd. Single-character hotkeys are ignored while typing
 * unless `allowInInputs` is set.
 */
export function useHotkeys(
    map: Record<string, HotkeyHandler>,
    options: { enabled?: boolean; allowInInputs?: boolean } = {}
) {
    const mapRef = useRef(map);
    mapRef.current = map;
    const { enabled = true, allowInInputs = false } = options;

    useEffect(() => {
        if (!enabled) return;
        const onKeyDown = (event: KeyboardEvent) => {
            const key = event.key.length === 1 ? event.key.toLowerCase() : event.key;
            const combo = event.ctrlKey || event.metaKey ? `mod+${key}` : key;
            const handler = mapRef.current[combo];
            if (!handler) return;

            const typing = isTypingTarget(event.target);
            const isFunctionOrCombo = combo.startsWith('mod+') || /^F\d+$/.test(combo) || combo === 'Escape';
            if (typing && !allowInInputs && !isFunctionOrCombo) return;

            handler(event);
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [enabled, allowInInputs]);
}

/**
 * Inertia-powered list filters: keeps a local copy for instant typing feedback,
 * debounces text input and issues `router.get` with preserveState/replace.
 */
export function useFilters<T extends Record<string, string | number | boolean | null | undefined>>(
    url: string,
    initial: T,
    options: { debounce?: number; only?: string[] } = {}
) {
    const [filters, setFilters] = useState<T>(initial);
    const first = useRef(true);
    const debounced = useDebouncedValue(filters, options.debounce ?? 350);

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const query: Record<string, string | number | boolean> = {};
        Object.entries(debounced).forEach(([k, v]) => {
            if (v !== '' && v !== null && v !== undefined && v !== false) query[k] = v as string | number | boolean;
        });
        router.get(url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: options.only,
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [debounced]);

    const setFilter = useCallback(<K extends keyof T>(key: K, value: T[K]) => {
        setFilters((prev) => ({ ...prev, [key]: value }));
    }, []);

    const reset = useCallback(() => setFilters(initial), [initial]);

    return { filters, setFilter, setFilters, reset };
}
