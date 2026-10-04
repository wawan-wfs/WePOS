import React from 'react';
import { createPortal } from 'react-dom';
import { CheckCircle2, XCircle, AlertTriangle, Info, X } from 'lucide-react';
import { cn } from './cn';

/* ============================================
   Toast system
   - <ToastProvider> mounts the stack (portal)
   - useToast() inside React, `toast.success()` anywhere else
   - Inertia flash props are bridged in lib/inertiaFlash.ts
   ============================================ */
export type ToastType = 'success' | 'error' | 'warning' | 'info';

interface ToastOptions {
    title?: string;
    duration?: number;
}

interface ToastMessage extends ToastOptions {
    id: string;
    type: ToastType;
    message: string;
    leaving?: boolean;
}

type BusListener = (type: ToastType, message: string, options?: ToastOptions) => void;

const listeners = new Set<BusListener>();

function emit(type: ToastType, message: string, options?: ToastOptions) {
    if (!message) return;
    if (listeners.size === 0) {
        // Provider not mounted yet (very early call) — fall back to console
        // eslint-disable-next-line no-console
        console.log(`[${type}] ${message}`);
        return;
    }
    listeners.forEach((l) => l(type, message, options));
}

/** Imperative API — usable outside React (event handlers, Inertia callbacks, …). */
export const toast = {
    success: (message: string, options?: ToastOptions) => emit('success', message, options),
    error: (message: string, options?: ToastOptions) => emit('error', message, options),
    warning: (message: string, options?: ToastOptions) => emit('warning', message, options),
    info: (message: string, options?: ToastOptions) => emit('info', message, options),
};

interface ToastContextType {
    toasts: ToastMessage[];
    addToast: (type: ToastType, message: string, options?: ToastOptions) => void;
    removeToast: (id: string) => void;
}

interface UseToastReturn extends ToastContextType {
    success: (message: string, options?: ToastOptions) => void;
    error: (message: string, options?: ToastOptions) => void;
    warning: (message: string, options?: ToastOptions) => void;
    info: (message: string, options?: ToastOptions) => void;
}

const ToastContext = React.createContext<ToastContextType | undefined>(undefined);

export const useToast = (): UseToastReturn => {
    const context = React.useContext(ToastContext);
    return React.useMemo<UseToastReturn>(
        () => ({
            toasts: context?.toasts ?? [],
            addToast: context?.addToast ?? ((type, message, options) => emit(type, message, options)),
            removeToast: context?.removeToast ?? (() => undefined),
            success: (message, options) => toast.success(message, options),
            error: (message, options) => toast.error(message, options),
            warning: (message, options) => toast.warning(message, options),
            info: (message, options) => toast.info(message, options),
        }),
        [context]
    );
};

const toastMeta: Record<ToastType, { icon: React.ReactNode; title: string }> = {
    success: { icon: <CheckCircle2 size={20} />, title: 'Berhasil' },
    error: { icon: <XCircle size={20} />, title: 'Gagal' },
    warning: { icon: <AlertTriangle size={20} />, title: 'Perhatian' },
    info: { icon: <Info size={20} />, title: 'Info' },
};

const MAX_TOASTS = 5;

export const ToastProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
    const [toasts, setToasts] = React.useState<ToastMessage[]>([]);
    const recent = React.useRef<Map<string, number>>(new Map());

    const removeToast = React.useCallback((id: string) => {
        setToasts((prev) => prev.map((t) => (t.id === id ? { ...t, leaving: true } : t)));
        window.setTimeout(() => setToasts((prev) => prev.filter((t) => t.id !== id)), 260);
    }, []);

    const addToast = React.useCallback((type: ToastType, message: string, options?: ToastOptions) => {
        // De-duplicate identical toasts fired within a short window (double flash, double submit)
        const key = `${type}:${message}`;
        const now = Date.now();
        const last = recent.current.get(key) ?? 0;
        if (now - last < 1200) return;
        recent.current.set(key, now);

        const id = `${now}-${Math.random().toString(36).slice(2, 9)}`;
        setToasts((prev) => [...prev, { id, type, message, ...options }].slice(-MAX_TOASTS));
    }, []);

    React.useEffect(() => {
        const listener: BusListener = (type, message, options) => addToast(type, message, options);
        listeners.add(listener);
        return () => {
            listeners.delete(listener);
        };
    }, [addToast]);

    const value = React.useMemo(() => ({ toasts, addToast, removeToast }), [toasts, addToast, removeToast]);

    return (
        <ToastContext.Provider value={value}>
            {children}
            <ToastViewport toasts={toasts} removeToast={removeToast} />
        </ToastContext.Provider>
    );
};

const ToastItem: React.FC<{ toast: ToastMessage; onClose: (id: string) => void }> = ({ toast: t, onClose }) => {
    const duration = t.duration ?? (t.type === 'error' ? 6500 : 4200);
    const [paused, setPaused] = React.useState(false);
    const remaining = React.useRef(duration);
    const startedAt = React.useRef<number>(Date.now());

    React.useEffect(() => {
        if (paused || t.leaving) return;
        startedAt.current = Date.now();
        const id = window.setTimeout(() => onClose(t.id), remaining.current);
        return () => {
            window.clearTimeout(id);
            remaining.current -= Date.now() - startedAt.current;
        };
    }, [paused, t.leaving, t.id, onClose]);

    const meta = toastMeta[t.type];

    return (
        <div
            role={t.type === 'error' ? 'alert' : 'status'}
            className={cn('toast-item', `toast-${t.type}`, t.leaving && 'is-leaving')}
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
        >
            <span className="toast-icon">{meta.icon}</span>
            <div className="toast-body">
                <p className="toast-title">{t.title ?? meta.title}</p>
                <p className="toast-message">{t.message}</p>
            </div>
            <button type="button" className="toast-close" onClick={() => onClose(t.id)} aria-label="Tutup notifikasi">
                <X size={16} />
            </button>
            <span
                className="toast-progress"
                style={{ animationDuration: `${duration}ms`, animationPlayState: paused ? 'paused' : 'running' }}
            />
        </div>
    );
};

const ToastViewport: React.FC<{ toasts: ToastMessage[]; removeToast: (id: string) => void }> = ({ toasts, removeToast }) => {
    if (typeof document === 'undefined') return null;
    return createPortal(
        <div className="toast-viewport" aria-live="polite" aria-atomic="false">
            {toasts.map((t) => (
                <ToastItem key={t.id} toast={t} onClose={removeToast} />
            ))}
        </div>,
        document.body
    );
};

/* ============================================
   Success check + confetti
   ============================================ */
export const SuccessCheck: React.FC<{ size?: number; color?: string; className?: string }> = ({ size = 88, color = '#10b981', className }) => (
    <svg className={cn('success-check', className)} width={size} height={size} viewBox="0 0 52 52" aria-hidden="true">
        <circle className="success-check-circle draw" style={{ ['--len' as string]: 157 }} cx="26" cy="26" r="25" fill="none" stroke={color} strokeWidth="2.5" />
        <path
            className="success-check-mark draw"
            style={{ ['--len' as string]: 40, animationDelay: '420ms' }}
            fill="none"
            stroke={color}
            strokeWidth="3.5"
            strokeLinecap="round"
            strokeLinejoin="round"
            d="M14 27l8 8 16-17"
        />
    </svg>
);

const confettiColors = ['#6366f1', '#8b5cf6', '#ec4899', '#f59e0b', '#10b981', '#3b82f6'];

/** Fire-and-forget confetti burst. Mount it with `active` to trigger. */
export const Confetti: React.FC<{ active: boolean; pieces?: number }> = ({ active, pieces = 70 }) => {
    const [items, setItems] = React.useState<Array<{ id: number; left: number; color: string; dx: number; rot: number; fall: number; delay: number }>>([]);

    React.useEffect(() => {
        if (!active) {
            setItems([]);
            return;
        }
        setItems(
            Array.from({ length: pieces }).map((_, i) => ({
                id: i,
                left: Math.random() * 100,
                color: confettiColors[i % confettiColors.length],
                dx: (Math.random() - 0.5) * 240,
                rot: 360 + Math.random() * 720,
                fall: 1800 + Math.random() * 1600,
                delay: Math.random() * 350,
            }))
        );
        const id = window.setTimeout(() => setItems([]), 4200);
        return () => window.clearTimeout(id);
    }, [active, pieces]);

    if (typeof document === 'undefined' || items.length === 0) return null;

    return createPortal(
        <>
            {items.map((p) => (
                <span
                    key={p.id}
                    className="confetti-piece"
                    style={{
                        left: `${p.left}vw`,
                        background: p.color,
                        animationDelay: `${p.delay}ms`,
                        ['--dx' as string]: `${p.dx}px`,
                        ['--rot' as string]: `${p.rot}deg`,
                        ['--fall' as string]: `${p.fall}ms`,
                    }}
                />
            ))}
        </>,
        document.body
    );
};
