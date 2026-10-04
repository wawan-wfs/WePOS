import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageHeader, cn } from '@/Components/ui';
import { Bell, Database, History, Palette, Percent, Receipt, Settings, Shield, Store, Users } from 'lucide-react';
import { can } from '@/lib/navigation';
import type { PageProps } from '@/types';

interface NavEntry {
    name: string;
    description: string;
    href: string;
    icon: React.ReactNode;
    permission?: string;
}

const groups: Array<{ title: string; items: NavEntry[] }> = [
    {
        title: 'Toko',
        items: [
            { name: 'Informasi toko', description: 'Profil, operasional, loyalitas', href: '/storesetting', icon: <Store size={18} />, permission: 'manage_settings' },
            { name: 'Pajak & biaya', description: 'PPN dan service charge', href: '/settings/tax', icon: <Percent size={18} />, permission: 'manage_settings' },
            { name: 'Struk & cetak', description: 'Logo, header, footer', href: '/settings/receipt', icon: <Receipt size={18} />, permission: 'manage_settings' },
        ],
    },
    {
        title: 'Preferensi',
        items: [
            { name: 'Notifikasi', description: 'Peringatan dan laporan', href: '/settings/notifications', icon: <Bell size={18} />, permission: 'manage_settings' },
            { name: 'Tampilan', description: 'Tema dan warna aksen', href: '/settings/appearance', icon: <Palette size={18} />, permission: 'manage_settings' },
        ],
    },
    {
        title: 'Akses & data',
        items: [
            { name: 'Karyawan', description: 'Akun pengguna', href: '/employees', icon: <Users size={18} />, permission: 'manage_users' },
            { name: 'Peran & izin', description: 'Hak akses per peran', href: '/roles', icon: <Shield size={18} />, permission: 'manage_roles' },
            { name: 'Backup', description: 'Cadangan database', href: '/backup', icon: <Database size={18} />, permission: 'manage_settings' },
            { name: 'Log aktivitas', description: 'Jejak audit', href: '/activity-log', icon: <History size={18} />, permission: 'manage_settings' },
        ],
    },
];

interface SettingsLayoutProps {
    title: string;
    subtitle?: string;
    icon?: React.ReactNode;
    actions?: React.ReactNode;
    children: React.ReactNode;
}

/** Shared frame for every settings-like page: a section nav on the left, the page on the right. */
export default function SettingsLayout({ title, subtitle, icon, actions, children }: SettingsLayoutProps) {
    const { url, props } = usePage<PageProps>();
    const permissions = props.auth?.user?.permissions ?? [];
    const path = url.split('?')[0];

    return (
        <AuthenticatedLayout title={title} header={<PageHeader icon={icon ?? <Settings size={24} />} title={title} subtitle={subtitle} actions={actions} />}>
            <div className="settings-shell">
                <nav className="settings-nav" aria-label="Pengaturan">
                    {groups.map((g) => {
                        const items = g.items.filter((i) => can(permissions, i.permission));
                        if (items.length === 0) return null;
                        return (
                            <div key={g.title} className="settings-nav-group">
                                <p>{g.title}</p>
                                <div>
                                    {items.map((i) => {
                                        const active = path === i.href || path.startsWith(`${i.href}/`);
                                        return (
                                            <Link key={i.href} href={i.href} className={cn('settings-nav-item', active && 'is-active')} aria-current={active ? 'page' : undefined}>
                                                {i.icon}
                                                <span>
                                                    <strong>{i.name}</strong>
                                                    <small>{i.description}</small>
                                                </span>
                                            </Link>
                                        );
                                    })}
                                </div>
                            </div>
                        );
                    })}
                </nav>
                <div className="settings-content">{children}</div>
            </div>
        </AuthenticatedLayout>
    );
}
