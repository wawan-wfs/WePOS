import React from 'react';
import { createPortal } from 'react-dom';
import { X, AlertTriangle, HelpCircle, Trash2 } from 'lucide-react';
import { cn } from './cn';
import { Button } from './core';

/* ============================================
   Shared helpers: scroll lock + focus trap
   ============================================ */
let scrollLocks = 0;

function lockScroll() {
    if (typeof document === 'undefined') return;
    scrollLocks += 1;
    if (scrollLocks === 1) {
        const scrollbar = window.innerWidth - document.documentElement.clientWidth;
        document.body.style.overflow = 'hidden';
        if (scrollbar > 0) document.body.style.paddingRight = `${scrollbar}px`;
    }
}

function unlockScroll() {
    if (typeof document === 'undefined') return;
    scrollLocks = Math.max(0, scrollLocks - 1);
    if (scrollLocks === 0) {
        document.body.style.overflow = '';
        document.body.style.paddingRight = '';
    }
}

const FOCUSABLE =
    'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';

function useOverlayBehavior(isOpen: boolean, onClose: () => void, panelRef: React.RefObject<HTMLElement | null>) {
    const previouslyFocused = React.useRef<HTMLElement | null>(null);

    React.useEffect(() => {
        if (!isOpen) return;
        previouslyFocused.current = document.activeElement as HTMLElement | null;
        lockScroll();

        const raf = requestAnimationFrame(() => {
            const panel = panelRef.current;
            if (!panel) return;
            const first = panel.querySelector<HTMLElement>('[autofocus], input, textarea, select');
            (first ?? panel).focus({ preventScroll: true });
        });

        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                e.stopPropagation();
                onClose();
                return;
            }
            if (e.key !== 'Tab') return;
            const panel = panelRef.current;
            if (!panel) return;
            const nodes = Array.from(panel.querySelectorAll<HTMLElement>(FOCUSABLE)).filter((n) => n.offsetParent !== null);
            if (nodes.length === 0) {
                e.preventDefault();
                panel.focus();
                return;
            }
            const first = nodes[0];
            const last = nodes[nodes.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        };

        document.addEventListener('keydown', onKeyDown);
        return () => {
            cancelAnimationFrame(raf);
            document.removeEventListener('keydown', onKeyDown);
            unlockScroll();
            previouslyFocused.current?.focus?.({ preventScroll: true });
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isOpen]);
}

/** Keeps content mounted during the exit animation. */
function useExitTransition(isOpen: boolean, duration = 200) {
    const [render, setRender] = React.useState(isOpen);
    const [closing, setClosing] = React.useState(false);

    React.useEffect(() => {
        if (isOpen) {
            setRender(true);
            setClosing(false);
            return;
        }
        if (!render) return;
        setClosing(true);
        const id = window.setTimeout(() => {
            setRender(false);
            setClosing(false);
        }, duration);
        return () => window.clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isOpen]);

    return { render, closing };
}

/* ============================================
   Modal
   ============================================ */
interface ModalProps {
    isOpen: boolean;
    onClose: () => void;
    title?: React.ReactNode;
    description?: React.ReactNode;
    size?: 'sm' | 'md' | 'lg' | 'xl' | '2xl';
    children: React.ReactNode;
    footer?: React.ReactNode;
    hideClose?: boolean;
    closeOnBackdrop?: boolean;
    className?: string;
}

const modalWidths: Record<string, string> = {
    sm: '400px',
    md: '500px',
    lg: '640px',
    xl: '820px',
    '2xl': '1020px',
};

export const Modal: React.FC<ModalProps> = ({
    isOpen,
    onClose,
    title,
    description,
    size = 'md',
    children,
    footer,
    hideClose,
    closeOnBackdrop = true,
    className,
}) => {
    const { render, closing } = useExitTransition(isOpen);
    const panelRef = React.useRef<HTMLDivElement>(null);
    useOverlayBehavior(isOpen, onClose, panelRef);
    const titleId = React.useId();

    if (!render || typeof document === 'undefined') return null;

    return createPortal(
        <div
            className={cn('modal-backdrop', closing && 'is-closing')}
            onMouseDown={(e) => {
                if (closeOnBackdrop && e.target === e.currentTarget) onClose();
            }}
        >
            <div
                ref={panelRef}
                role="dialog"
                aria-modal="true"
                aria-labelledby={title ? titleId : undefined}
                tabIndex={-1}
                className={cn('modal', className)}
                style={{ maxWidth: modalWidths[size] }}
            >
                {(title || !hideClose) && (
                    <div className="modal-header">
                        <div style={{ minWidth: 0 }}>
                            {title && (
                                <h3 id={titleId} className="modal-title">
                                    {title}
                                </h3>
                            )}
                            {description && <p className="modal-description">{description}</p>}
                        </div>
                        {!hideClose && (
                            <button type="button" className="modal-close" onClick={onClose} aria-label="Tutup">
                                <X size={18} />
                            </button>
                        )}
                    </div>
                )}
                <div className="modal-body">{children}</div>
                {footer && <div className="modal-footer">{footer}</div>}
            </div>
        </div>,
        document.body
    );
};

/* ============================================
   Drawer (right side sheet / bottom sheet)
   ============================================ */
interface DrawerProps {
    isOpen: boolean;
    onClose: () => void;
    title?: React.ReactNode;
    side?: 'right' | 'bottom';
    width?: number | string;
    children: React.ReactNode;
    footer?: React.ReactNode;
}

export const Drawer: React.FC<DrawerProps> = ({ isOpen, onClose, title, side = 'right', width = 440, children, footer }) => {
    const { render, closing } = useExitTransition(isOpen, 260);
    const panelRef = React.useRef<HTMLDivElement>(null);
    useOverlayBehavior(isOpen, onClose, panelRef);

    if (!render || typeof document === 'undefined') return null;

    return createPortal(
        <div
            className={cn('drawer-backdrop', closing && 'is-closing')}
            onMouseDown={(e) => {
                if (e.target === e.currentTarget) onClose();
            }}
        >
            <div
                ref={panelRef}
                role="dialog"
                aria-modal="true"
                tabIndex={-1}
                className={cn('drawer', `drawer-${side}`, closing && 'is-closing')}
                style={side === 'right' ? { width: typeof width === 'number' ? `${width}px` : width } : undefined}
            >
                {side === 'bottom' && <div className="drawer-handle" />}
                {title && (
                    <div className="modal-header">
                        <h3 className="modal-title">{title}</h3>
                        <button type="button" className="modal-close" onClick={onClose} aria-label="Tutup">
                            <X size={18} />
                        </button>
                    </div>
                )}
                <div className="drawer-body">{children}</div>
                {footer && <div className="modal-footer">{footer}</div>}
            </div>
        </div>,
        document.body
    );
};

/* ============================================
   Dropdown (click menu, keyboard accessible)
   ============================================ */
interface DropdownItem {
    label: string;
    onClick: () => void;
    icon?: React.ReactNode;
    variant?: 'default' | 'danger';
    divider?: boolean;
    disabled?: boolean;
}

interface DropdownProps {
    trigger: React.ReactNode;
    items: DropdownItem[];
    align?: 'left' | 'right';
    direction?: 'down' | 'up';
}

export const Dropdown: React.FC<DropdownProps> = ({ trigger, items, align = 'right', direction = 'down' }) => {
    const [isOpen, setIsOpen] = React.useState(false);
    const rootRef = React.useRef<HTMLDivElement>(null);
    const menuRef = React.useRef<HTMLDivElement>(null);

    React.useEffect(() => {
        if (!isOpen) return;
        const onDown = (event: MouseEvent) => {
            if (rootRef.current && !rootRef.current.contains(event.target as Node)) setIsOpen(false);
        };
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setIsOpen(false);
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            const nodes = Array.from(menuRef.current?.querySelectorAll<HTMLElement>('[role="menuitem"]:not([disabled])') ?? []);
            if (nodes.length === 0) return;
            const index = nodes.indexOf(document.activeElement as HTMLElement);
            const next = event.key === 'ArrowDown' ? (index + 1) % nodes.length : (index - 1 + nodes.length) % nodes.length;
            nodes[next].focus();
        };
        document.addEventListener('mousedown', onDown);
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('mousedown', onDown);
            document.removeEventListener('keydown', onKey);
        };
    }, [isOpen]);

    return (
        <div className="dropdown" ref={rootRef}>
            <div
                role="button"
                tabIndex={0}
                aria-haspopup="menu"
                aria-expanded={isOpen}
                onClick={() => setIsOpen((v) => !v)}
                onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        setIsOpen((v) => !v);
                    }
                }}
            >
                {trigger}
            </div>
            {isOpen && (
                <div
                    ref={menuRef}
                    role="menu"
                    className={cn('dropdown-menu', direction === 'up' && 'dropdown-menu-up')}
                    style={{ [align === 'left' ? 'left' : 'right']: 0 }}
                >
                    {items.map((item, index) => (
                        <React.Fragment key={index}>
                            {item.divider && <div className="dropdown-divider" />}
                            <button
                                type="button"
                                role="menuitem"
                                disabled={item.disabled}
                                className={cn('dropdown-item', item.variant === 'danger' && 'dropdown-item-danger')}
                                onClick={() => {
                                    item.onClick();
                                    setIsOpen(false);
                                }}
                            >
                                {item.icon}
                                {item.label}
                            </button>
                        </React.Fragment>
                    ))}
                </div>
            )}
        </div>
    );
};

/* ============================================
   Tooltip (CSS only)
   ============================================ */
export const Tooltip: React.FC<{
    content: string;
    side?: 'top' | 'bottom' | 'right' | 'left';
    children: React.ReactNode;
    className?: string;
}> = ({ content, side = 'top', children, className }) => (
    <span className={cn('tooltip-wrap', className)} data-tip={content} data-side={side}>
        {children}
    </span>
);

/* ============================================
   Confirm dialog (replaces window.confirm)
   ============================================ */
export interface ConfirmOptions {
    title?: string;
    message?: React.ReactNode;
    confirmText?: string;
    cancelText?: string;
    variant?: 'danger' | 'primary' | 'success' | 'warning';
    icon?: React.ReactNode;
}

type ConfirmFn = (options?: ConfirmOptions) => Promise<boolean>;

const ConfirmContext = React.createContext<ConfirmFn | null>(null);

export const useConfirm = (): ConfirmFn => {
    const ctx = React.useContext(ConfirmContext);
    return React.useCallback<ConfirmFn>(
        (options) => {
            if (ctx) return ctx(options);
            // Fallback when provider isn't mounted
            return Promise.resolve(window.confirm(typeof options?.message === 'string' ? options.message : options?.title ?? 'Lanjutkan?'));
        },
        [ctx]
    );
};

export const ConfirmProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
    const [state, setState] = React.useState<{ options: ConfirmOptions; resolve: (v: boolean) => void } | null>(null);
    const [open, setOpen] = React.useState(false);

    const confirm = React.useCallback<ConfirmFn>((options = {}) => {
        return new Promise<boolean>((resolve) => {
            setState({ options, resolve });
            setOpen(true);
        });
    }, []);

    const settle = (value: boolean) => {
        setOpen(false);
        state?.resolve(value);
        // keep `state` until the exit animation completes so content doesn't flicker
        window.setTimeout(() => setState(null), 260);
    };

    const o = state?.options ?? {};
    const variant = o.variant ?? 'danger';
    const icon =
        o.icon ?? (variant === 'danger' ? <Trash2 size={26} /> : variant === 'warning' ? <AlertTriangle size={26} /> : <HelpCircle size={26} />);

    return (
        <ConfirmContext.Provider value={confirm}>
            {children}
            <Modal isOpen={open} onClose={() => settle(false)} size="sm" hideClose>
                <div className="confirm-dialog">
                    <div className={cn('confirm-icon', `confirm-${variant}`)}>{icon}</div>
                    <h3 className="confirm-title">{o.title ?? 'Apakah Anda yakin?'}</h3>
                    {o.message && <div className="confirm-message">{o.message}</div>}
                    <div className="confirm-actions">
                        <Button variant="secondary" className="flex-1" onClick={() => settle(false)}>
                            {o.cancelText ?? 'Batal'}
                        </Button>
                        <Button
                            variant={variant === 'danger' ? 'danger' : variant === 'success' ? 'success' : 'primary'}
                            className="flex-1"
                            onClick={() => settle(true)}
                        >
                            {o.confirmText ?? (variant === 'danger' ? 'Ya, Hapus' : 'Ya, Lanjutkan')}
                        </Button>
                    </div>
                </div>
            </Modal>
        </ConfirmContext.Provider>
    );
};
