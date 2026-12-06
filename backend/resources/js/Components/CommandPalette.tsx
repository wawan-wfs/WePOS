import React from 'react';
import { createPortal } from 'react-dom';
import { router } from '@inertiajs/react';
import { Search, CornerDownLeft, ArrowUp, ArrowDown, Plus, Moon, Sun, LogOut, ShoppingCart, Package, HardDrive, History } from 'lucide-react';
import { cn, Kbd } from '@/Components/ui';
import { visibleNavigation, can } from '@/lib/navigation';

interface PaletteItem {
    id: string;
    group: string;
    label: string;
    hint?: string;
    icon: React.ReactNode;
    keywords?: string;
    run: () => void;
}

interface CommandPaletteProps {
    open: boolean;
    onClose: () => void;
    permissions: string[];
    isDark: boolean;
    onToggleTheme: () => void;
}

/** Ctrl/Cmd+K — jump to any page the user may access, plus a few quick actions. */
export const CommandPalette: React.FC<CommandPaletteProps> = ({ open, onClose, permissions, isDark, onToggleTheme }) => {
    const [query, setQuery] = React.useState('');
    const [active, setActive] = React.useState(0);
    const [render, setRender] = React.useState(open);
    const [closing, setClosing] = React.useState(false);
    const inputRef = React.useRef<HTMLInputElement>(null);
    const listRef = React.useRef<HTMLDivElement>(null);
    const dialogRef = React.useRef<HTMLDivElement>(null);
    const restoreFocusRef = React.useRef<HTMLElement | null>(null);

    React.useEffect(() => {
        if (open) {
            restoreFocusRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            setRender(true);
            setClosing(false);
            setQuery('');
            setActive(0);
            requestAnimationFrame(() => inputRef.current?.focus());
            return;
        }
        if (!render) return;
        setClosing(true);
        const id = window.setTimeout(() => {
            setRender(false);
            setClosing(false);
            restoreFocusRef.current?.focus?.();
        }, 160);
        return () => window.clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const items = React.useMemo<PaletteItem[]>(() => {
        const go = (href: string) => () => {
            onClose();
            router.visit(href);
        };

        const pages: PaletteItem[] = visibleNavigation(permissions).flatMap((section) =>
            section.items.map((item) => ({
                id: `nav:${item.href}`,
                group: section.title,
                label: item.name,
                hint: item.href,
                icon: item.icon,
                keywords: item.keywords,
                run: go(item.href),
            }))
        );

        const actions: PaletteItem[] = [];
        if (can(permissions, 'access_pos')) {
            actions.push({ id: 'act:pos', group: 'Aksi Cepat', label: 'Buka POS & mulai transaksi', icon: <ShoppingCart size={18} />, keywords: 'kasir jual', run: go('/pos') });
        }
        if (can(permissions, 'create_products')) {
            actions.push({ id: 'act:product', group: 'Aksi Cepat', label: 'Tambah produk baru', icon: <Plus size={18} />, keywords: 'create produk barang', run: go('/products/create') });
        }
        if (can(permissions, 'manage_users')) {
            actions.push({ id: 'act:employee', group: 'Aksi Cepat', label: 'Tambah karyawan', icon: <Plus size={18} />, keywords: 'create staff', run: go('/employees/create') });
        }
        if (can(permissions, 'view_products')) {
            actions.push({ id: 'act:lowstock', group: 'Aksi Cepat', label: 'Lihat produk stok menipis', icon: <Package size={18} />, keywords: 'low stock habis', run: go('/products?low_stock=1') });
        }
        if (can(permissions, 'manage_settings')) {
            actions.push({ id: 'act:backup', group: 'Sistem', label: 'Backup database', hint: '/backup', icon: <HardDrive size={18} />, keywords: 'cadangan restore sql', run: go('/backup') });
            actions.push({ id: 'act:activity', group: 'Sistem', label: 'Log aktivitas', hint: '/activity-log', icon: <History size={18} />, keywords: 'audit riwayat activity', run: go('/activity-log') });
        }
        actions.push({
            id: 'act:theme',
            group: 'Aksi Cepat',
            label: isDark ? 'Ganti ke tema terang' : 'Ganti ke tema gelap',
            icon: isDark ? <Sun size={18} /> : <Moon size={18} />,
            keywords: 'theme dark light mode',
            run: () => {
                onToggleTheme();
                onClose();
            },
        });
        actions.push({
            id: 'act:logout',
            group: 'Aksi Cepat',
            label: 'Keluar',
            icon: <LogOut size={18} />,
            keywords: 'logout sign out',
            run: () => {
                onClose();
                router.post('/logout');
            },
        });

        return [...actions, ...pages];
    }, [permissions, isDark, onClose, onToggleTheme]);

    const filtered = React.useMemo(() => {
        const tokens = query.toLowerCase().split(/\s+/).filter(Boolean);
        if (tokens.length === 0) return items;
        return items.filter((item) => {
            const hay = `${item.label} ${item.group} ${item.keywords ?? ''} ${item.hint ?? ''}`.toLowerCase();
            return tokens.every((t) => hay.includes(t));
        });
    }, [items, query]);

    React.useEffect(() => setActive(0), [query]);

    React.useEffect(() => {
        listRef.current?.querySelector<HTMLElement>('[data-active="true"]')?.scrollIntoView({ block: 'nearest' });
    }, [active, filtered.length]);

    if (!render || typeof document === 'undefined') return null;

    const onKeyDown = (e: React.KeyboardEvent) => {
        if (e.key === 'Tab' && dialogRef.current) {
            const focusable = Array.from(
                dialogRef.current.querySelectorAll<HTMLElement>('input, button:not([disabled]), [tabindex]:not([tabindex="-1"])')
            );
            if (focusable.length === 0) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
            return;
        }
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive((a) => (filtered.length ? (a + 1) % filtered.length : 0));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((a) => (filtered.length ? (a - 1 + filtered.length) % filtered.length : 0));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            filtered[active]?.run();
        } else if (e.key === 'Escape') {
            e.preventDefault();
            onClose();
        }
    };

    let lastGroup = '';

    return createPortal(
        <div
            className={cn('cmdk-backdrop', closing && 'is-closing')}
            onMouseDown={(e) => {
                if (e.target === e.currentTarget) onClose();
            }}
        >
            <div ref={dialogRef} className="cmdk" role="dialog" aria-modal="true" aria-label="Palet perintah" onKeyDown={onKeyDown}>
                <div className="cmdk-input-row">
                    <Search size={20} />
                    <input
                        ref={inputRef}
                        className="cmdk-input"
                        placeholder="Cari halaman atau aksi…"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        aria-label="Cari"
                    />
                    <Kbd>Esc</Kbd>
                </div>

                <div className="cmdk-list" ref={listRef} role="listbox">
                    {filtered.length === 0 ? (
                        <div className="cmdk-empty">Tidak ada hasil untuk “{query}”</div>
                    ) : (
                        filtered.map((item, index) => {
                            const showGroup = item.group !== lastGroup;
                            lastGroup = item.group;
                            return (
                                <React.Fragment key={item.id}>
                                    {showGroup && <div className="cmdk-group">{item.group}</div>}
                                    <button
                                        type="button"
                                        role="option"
                                        aria-selected={index === active}
                                        data-active={index === active}
                                        className={cn('cmdk-item', index === active && 'is-active')}
                                        onMouseMove={() => setActive(index)}
                                        onClick={item.run}
                                    >
                                        <span className="cmdk-item-icon">{item.icon}</span>
                                        <span>{item.label}</span>
                                        {item.hint && <span className="cmdk-item-hint">{item.hint}</span>}
                                    </button>
                                </React.Fragment>
                            );
                        })
                    )}
                </div>

                <div className="cmdk-footer">
                    <span>
                        <Kbd><ArrowUp size={10} /></Kbd>
                        <Kbd><ArrowDown size={10} /></Kbd> pilih
                    </span>
                    <span>
                        <Kbd><CornerDownLeft size={10} /></Kbd> buka
                    </span>
                    <span style={{ marginLeft: 'auto' }}>
                        <Kbd>Ctrl</Kbd>
                        <Kbd>K</Kbd> kapan saja
                    </span>
                </div>
            </div>
        </div>,
        document.body
    );
};

export default CommandPalette;
