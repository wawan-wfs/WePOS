import React, { useEffect, useRef, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Menu, X, LogOut, ChevronDown, Sun, Moon, Bell, Search, Settings, ChevronsLeft, Command, Building2, Check, Plus, FileBarChart } from 'lucide-react';
import { cn, Avatar, Button, Dropdown, Input, Kbd, Modal, PageTransition, Tooltip } from '@/Components/ui';
import { CommandPalette } from '@/Components/CommandPalette';
import { applyDefaultTheme, useTheme } from '@/hooks/useTheme';
import { applyAccent } from '@/lib/appearance';
import { useNow } from '@/hooks/useMotion';
import { useHotkeys, useLocalStorage, useOnlineStatus } from '@/hooks/useUtility';
import { visibleNavigation, isActiveRoute, can, type NavSection } from '@/lib/navigation';
import type { PageProps } from '@/types';

type SharedProps = PageProps & { counts?: { kitchen?: number; notifications?: number } };

// The shell remounts with every Inertia visit (pages wrap themselves), so remember the nav scroll position.
let savedNavScroll = 0;

interface SidebarProps {
    isOpen: boolean;
    onClose: () => void;
    collapsed: boolean;
    onToggleCollapsed: () => void;
}

const Sidebar: React.FC<SidebarProps> = ({ isOpen, onClose, collapsed, onToggleCollapsed }) => {
    const { url, props } = usePage<SharedProps>();
    const rawPermissions = props.auth?.user?.permissions;
    const sections: NavSection[] = React.useMemo(() => visibleNavigation(rawPermissions ?? []), [rawPermissions]);
    const online = useOnlineStatus();
    const navRef = useRef<HTMLElement>(null);

    useEffect(() => {
        if (navRef.current) navRef.current.scrollTop = savedNavScroll;
    }, []);

    const badgeFor = (key?: 'kitchen' | 'notifications') => (key ? props.counts?.[key] ?? 0 : 0);

    return (
        <aside className={cn('sidebar', isOpen && 'open')} aria-label="Navigasi utama">
            <div className="sidebar-header">
                <Link href="/dashboard" className="flex items-center gap-3" style={{ textDecoration: 'none', minWidth: 0 }}>
                    <div className="sidebar-logo">W</div>
                    <div className="sidebar-brand-wrap">
                        <span className="sidebar-brand">WePOS</span>
                        <span className="sidebar-store">{props.store?.name ?? 'Point of Sale'}</span>
                    </div>
                </Link>
                <button className="sidebar-close-btn icon-btn" onClick={onClose} aria-label="Tutup menu">
                    <X size={22} />
                </button>
                <button
                    type="button"
                    className="sidebar-collapse-btn"
                    onClick={onToggleCollapsed}
                    aria-label={collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'}
                    title={collapsed ? 'Perluas sidebar (Ctrl+B)' : 'Ciutkan sidebar (Ctrl+B)'}
                >
                    <ChevronsLeft size={14} />
                </button>
            </div>

            <nav
                className="sidebar-nav"
                ref={navRef}
                onScroll={(e) => {
                    savedNavScroll = e.currentTarget.scrollTop;
                }}
            >
                {sections.map((section) => (
                    <div key={section.title} className="nav-section">
                        <p className="nav-section-title">{section.title}</p>
                        {section.items.map((item) => {
                            const badge = badgeFor(item.badgeKey);
                            const active = isActiveRoute(url, item.href);
                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    className={cn('nav-item', active && 'active')}
                                    aria-current={active ? 'page' : undefined}
                                    data-tip={item.name}
                                    onClick={onClose}
                                >
                                    <span className="nav-item-icon">{item.icon}</span>
                                    <span className="nav-item-label">{item.name}</span>
                                    {badge > 0 && <span className="nav-item-badge anim-pop">{badge > 99 ? '99+' : badge}</span>}
                                </Link>
                            );
                        })}
                    </div>
                ))}
            </nav>

            <div className="sidebar-footer">
                <div className={cn('sidebar-status', !online && 'is-offline')} role="status">
                    <span className={cn('status-dot', online && 'live')} />
                    <span className="sidebar-status-text">{online ? 'Terhubung' : 'Offline — periksa koneksi'}</span>
                </div>
            </div>
        </aside>
    );
};

interface HeaderProps {
    title: string;
    onMenuClick: () => void;
    onOpenPalette: () => void;
}

const Header: React.FC<HeaderProps> = ({ title, onMenuClick, onOpenPalette }) => {
    const { props } = usePage<SharedProps>();
    const user = props.auth?.user;
    const permissions = user?.permissions ?? [];
    const { toggleTheme, isDark } = useTheme();
    const now = useNow(30_000);
    const unread = props.counts?.notifications ?? props.notifications?.unreadCount ?? 0;
    const prevUnread = useRef(unread);
    const [hasNew, setHasNew] = useState(false);

    useEffect(() => {
        if (unread > prevUnread.current) {
            setHasNew(true);
            const id = window.setTimeout(() => setHasNew(false), 3500);
            prevUnread.current = unread;
            return () => window.clearTimeout(id);
        }
        prevUnread.current = unread;
    }, [unread]);

    const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);
    const stores = props.stores ?? [];
    const currentStoreId = props.store?.id;
    const isOwner = user?.roles?.some((r) => r.name === 'owner') ?? false;
    const [newStoreOpen, setNewStoreOpen] = useState(false);
    const storeForm = useForm({ name: '', address: '', phone: '' });

    const submitNewStore = (e: React.FormEvent) => {
        e.preventDefault();
        storeForm.post('/stores', {
            preserveScroll: true,
            onSuccess: () => {
                setNewStoreOpen(false);
                storeForm.reset();
            },
        });
    };

    const showStoreSwitcher = stores.length > 1 || isOwner;

    return (
        <header className="header">
            <div className="header-left">
                <button className="icon-btn header-menu-btn" onClick={onMenuClick} aria-label="Buka menu">
                    <Menu size={22} />
                </button>
                <span className="header-title">{title}</span>
            </div>

            <div className="header-actions">
                {showStoreSwitcher && (
                    <Dropdown
                        trigger={
                            <div
                                className="hidden md:flex items-center gap-2 px-3 py-1.5 rounded-lg border text-xs font-medium hover:bg-tertiary transition cursor-pointer"
                                style={{ borderColor: 'var(--border-color)', color: 'var(--text-primary)' }}
                                aria-label="Pindah outlet"
                            >
                                <Building2 size={15} className="text-muted" />
                                <span className="max-w-[140px] truncate">{props.store?.name ?? 'Pilih Outlet'}</span>
                                <ChevronDown size={14} className="text-muted" />
                            </div>
                        }
                        items={[
                            ...stores.map((s) => ({
                                label: s.name,
                                onClick: () => {
                                    if (s.id !== currentStoreId) {
                                        router.post('/stores/switch', { store_id: s.id });
                                    }
                                },
                                icon: s.id === currentStoreId ? <Check size={15} /> : <Building2 size={15} />,
                            })),
                            ...(can(permissions, 'view_reports')
                                ? [
                                      {
                                          label: 'Laporan Konsolidasi',
                                          onClick: () => router.visit('/reports/consolidated'),
                                          icon: <FileBarChart size={15} />,
                                          divider: true,
                                      },
                                  ]
                                : []),
                            ...(isOwner
                                ? [
                                      {
                                          label: 'Tambah Outlet Baru',
                                          onClick: () => setNewStoreOpen(true),
                                          icon: <Plus size={15} />,
                                          divider: !can(permissions, 'view_reports'),
                                      },
                                  ]
                                : []),
                        ]}
                    />
                )}
                <button type="button" className="header-search" onClick={onOpenPalette} aria-label="Cari halaman atau aksi">
                    <Search size={16} />
                    <span className="header-search-label">Cari…</span>
                    <Kbd>{isMac ? '⌘' : 'Ctrl'}</Kbd>
                    <Kbd>K</Kbd>
                </button>

                <div className="header-clock" aria-label="Waktu sekarang">
                    <span className="header-clock-time">{now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}</span>
                    <span className="header-clock-date">{now.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' })}</span>
                </div>

                <Tooltip content={isDark ? 'Mode terang' : 'Mode gelap'} side="bottom">
                    <button type="button" className="icon-btn theme-toggle" onClick={toggleTheme} aria-label={isDark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'}>
                        {isDark ? <Sun size={20} /> : <Moon size={20} />}
                    </button>
                </Tooltip>

                <Tooltip content="Notifikasi" side="bottom">
                    <Link href="/notifications" className="icon-btn" aria-label={`Notifikasi${unread ? `, ${unread} belum dibaca` : ''}`}>
                        <Bell size={20} className={cn(hasNew && 'anim-wiggle')} />
                        {unread > 0 && <span className={cn('notif-badge', hasNew && 'has-new')}>{unread > 9 ? '9+' : unread}</span>}
                    </Link>
                </Tooltip>

                <Dropdown
                    trigger={
                        <div className="flex items-center gap-3 cursor-pointer p-2 rounded-lg hover:bg-tertiary transition">
                            <Avatar src={user?.avatar} fallback={user?.name || 'User'} size="sm" />
                            <div className="hidden sm:block" style={{ lineHeight: 1.25 }}>
                                <p className="text-sm font-medium" style={{ color: 'var(--text-primary)' }}>{user?.name || 'User'}</p>
                                <p className="text-xs text-muted capitalize">{user?.roles?.[0]?.name || 'Staff'}</p>
                            </div>
                            <ChevronDown size={16} className="text-muted hidden sm:block" />
                        </div>
                    }
                    items={[
                        ...(can(permissions, 'manage_settings')
                            ? [{ label: 'Pengaturan', onClick: () => router.visit('/settings'), icon: <Settings size={16} /> }]
                            : []),
                        { label: 'Pintasan (Ctrl K)', onClick: onOpenPalette, icon: <Command size={16} /> },
                        { label: 'Keluar', onClick: () => router.post('/logout'), icon: <LogOut size={16} />, variant: 'danger' as const, divider: true },
                    ]}
                />
            </div>

            <Modal
                isOpen={newStoreOpen}
                onClose={() => !storeForm.processing && setNewStoreOpen(false)}
                title="Tambah Outlet Baru"
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setNewStoreOpen(false)} disabled={storeForm.processing}>
                            Batal
                        </Button>
                        <Button onClick={submitNewStore} isLoading={storeForm.processing} disabled={!storeForm.data.name.trim()}>
                            Simpan Outlet
                        </Button>
                    </>
                }
            >
                <form onSubmit={submitNewStore} className="space-y-3">
                    <Input label="Nama outlet" value={storeForm.data.name} onChange={(e) => storeForm.setData('name', e.target.value)} error={storeForm.errors.name} placeholder="Mis. Cabang Kemang" autoFocus />
                    <Input label="Telepon" value={storeForm.data.phone} onChange={(e) => storeForm.setData('phone', e.target.value)} error={storeForm.errors.phone} placeholder="08xx xxxx xxxx" />
                    <Input label="Alamat" value={storeForm.data.address} onChange={(e) => storeForm.setData('address', e.target.value)} error={storeForm.errors.address} placeholder="Alamat cabang" />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </header>
    );
};

interface AuthenticatedLayoutProps {
    title: string;
    children: React.ReactNode;
    header?: React.ReactNode;
}

export default function AuthenticatedLayout({ title, children, header }: AuthenticatedLayoutProps) {
    const { url, props } = usePage<SharedProps>();
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const appearance = (props.store?.settings as { appearance?: { theme?: string; primary_color?: string; sidebar_compact?: boolean } } | undefined)?.appearance;
    const [collapsed, setCollapsed] = useLocalStorage<boolean>('wepos-sidebar-collapsed', !!appearance?.sidebar_compact);
    const [paletteOpen, setPaletteOpen] = useState(false);
    const { toggleTheme, isDark } = useTheme();

    // Store-wide look: accent colour always, theme as a default for users who haven't chosen one
    useEffect(() => {
        applyAccent(appearance?.primary_color);
        applyDefaultTheme(appearance?.theme);
    }, [appearance?.primary_color, appearance?.theme]);

    useHotkeys(
        {
            'mod+k': (e) => {
                e.preventDefault();
                setPaletteOpen((o) => !o);
            },
            'mod+b': (e) => {
                e.preventDefault();
                setCollapsed((c) => !c);
            },
        },
        { allowInInputs: true }
    );

    // Lock body scroll behind the mobile drawer
    useEffect(() => {
        if (!sidebarOpen) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [sidebarOpen]);

    const routeKey = url.split('?')[0];

    return (
        <div className={cn('app-shell', collapsed && 'is-collapsed')}>
            <a href="#main-content" className="skip-link">
                Lewati ke konten utama
            </a>

            {sidebarOpen && <div className="sidebar-overlay" onClick={() => setSidebarOpen(false)} aria-hidden="true" />}

            <Sidebar isOpen={sidebarOpen} onClose={() => setSidebarOpen(false)} collapsed={collapsed} onToggleCollapsed={() => setCollapsed((c) => !c)} />

            <div className="main-content">
                <Header title={title} onMenuClick={() => setSidebarOpen(true)} onOpenPalette={() => setPaletteOpen(true)} />

                <main id="main-content" className="page-content">
                    {header && <div className="page-header">{header}</div>}
                    <PageTransition routeKey={routeKey}>{children}</PageTransition>
                </main>
            </div>

            <CommandPalette
                open={paletteOpen}
                onClose={() => setPaletteOpen(false)}
                permissions={props.auth?.user?.permissions ?? []}
                isDark={isDark}
                onToggleTheme={toggleTheme}
            />
        </div>
    );
}
