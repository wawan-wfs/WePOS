import { useEffect, useRef, useState } from 'react';

/** True when the user asked the OS/browser for reduced motion. */
export function usePrefersReducedMotion(): boolean {
    const [reduced, setReduced] = useState<boolean>(() => {
        if (typeof window === 'undefined' || !window.matchMedia) return false;
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    });

    useEffect(() => {
        if (typeof window === 'undefined' || !window.matchMedia) return;
        const mq = window.matchMedia('(prefers-reduced-motion: reduce)');
        const onChange = () => setReduced(mq.matches);
        mq.addEventListener?.('change', onChange);
        return () => mq.removeEventListener?.('change', onChange);
    }, []);

    return reduced;
}

const easeOutExpo = (t: number) => (t === 1 ? 1 : 1 - Math.pow(2, -10 * t));

/**
 * Animates a number from its previous value to `target`.
 * Respects prefers-reduced-motion (jumps straight to the target).
 */
export function useCountUp(target: number, duration = 900): number {
    const reduced = usePrefersReducedMotion();
    const [value, setValue] = useState<number>(reduced ? target : 0);
    const fromRef = useRef<number>(reduced ? target : 0);
    const rafRef = useRef<number | null>(null);

    useEffect(() => {
        const safeTarget = Number.isFinite(target) ? target : 0;
        if (reduced || duration <= 0) {
            fromRef.current = safeTarget;
            setValue(safeTarget);
            return;
        }

        const from = fromRef.current;
        const start = performance.now();

        const tick = (now: number) => {
            const progress = Math.min(1, (now - start) / duration);
            const next = from + (safeTarget - from) * easeOutExpo(progress);
            setValue(next);
            if (progress < 1) {
                rafRef.current = requestAnimationFrame(tick);
            } else {
                fromRef.current = safeTarget;
            }
        };

        rafRef.current = requestAnimationFrame(tick);
        return () => {
            if (rafRef.current !== null) cancelAnimationFrame(rafRef.current);
            fromRef.current = safeTarget;
        };
    }, [target, duration, reduced]);

    return value;
}

/** Fires once when the element scrolls into view. */
export function useInView<T extends Element>(options?: IntersectionObserverInit & { once?: boolean }) {
    const ref = useRef<T | null>(null);
    const [inView, setInView] = useState(false);
    const once = options?.once ?? true;

    useEffect(() => {
        const el = ref.current;
        if (!el) return;
        if (typeof IntersectionObserver === 'undefined') {
            setInView(true);
            return;
        }
        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setInView(true);
                    if (once) observer.disconnect();
                } else if (!once) {
                    setInView(false);
                }
            },
            { threshold: options?.threshold ?? 0.15, rootMargin: options?.rootMargin }
        );
        observer.observe(el);
        return () => observer.disconnect();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return { ref, inView };
}

/** Re-renders every `intervalMs` with the current Date (live clocks, elapsed timers). */
export function useNow(intervalMs = 1000): Date {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const id = setInterval(() => setNow(new Date()), intervalMs);
        return () => clearInterval(id);
    }, [intervalMs]);
    return now;
}
