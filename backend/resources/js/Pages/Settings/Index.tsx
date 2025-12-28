import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody } from '@/Components/ui';
import { Store, Users, Shield, Percent, Receipt, Bell, Database, Palette } from 'lucide-react';
import type { Store as StoreType } from '@/types';

interface SettingsIndexProps {
    store?: StoreType;
}

interface SettingCard {
    title: string;
    description: string;
    icon: React.ReactNode;
    href: string;
    color: string;
}

export default function SettingsIndex({ store }: SettingsIndexProps) {
    const settingCards: SettingCard[] = [
        {
            title: 'Informasi Toko',
            description: 'Nama, alamat, dan kontak toko',
            icon: <Store size={24} />,
            href: '/storesetting',
            color: '#6366f1'
        },
        {
            title: 'Karyawan',
            description: 'Kelola pengguna dan akses',
            icon: <Users size={24} />,
            href: '/employees',
            color: '#10b981'
        },
        {
            title: 'Peran & Izin',
            description: 'Kelola peran dan hak akses',
            icon: <Shield size={24} />,
            href: '/roles',
            color: '#f59e0b'
        },
        {
            title: 'Pajak & Biaya',
            description: 'Pengaturan pajak dan biaya layanan',
            icon: <Percent size={24} />,
            href: '/settings/tax',
            color: '#ef4444'
        },
        {
            title: 'Struk & Cetak',
            description: 'Pengaturan struk dan printer',
            icon: <Receipt size={24} />,
            href: '/settings/receipt',
            color: '#8b5cf6'
        },
        {
            title: 'Notifikasi',
            description: 'Pengaturan notifikasi dan alert',
            icon: <Bell size={24} />,
            href: '/settings/notifications',
            color: '#ec4899'
        },
        {
            title: 'Backup Data',
            description: 'Backup dan restore data',
            icon: <Database size={24} />,
            href: '/backup',
            color: '#14b8a6'
        },
        {
            title: 'Tampilan',
            description: 'Tema dan personalisasi',
            icon: <Palette size={24} />,
            href: '/settings/appearance',
            color: '#f97316'
        },
    ];

    return (
        <AuthenticatedLayout
            title="Settings"
            header={
                <div>
                    <h1 className="page-title">Pengaturan</h1>
                    <p className="page-subtitle">Kelola pengaturan toko Anda</p>
                </div>
            }
        >
            <Head title="Settings" />

            {/* Store Info Card */}
            {store && (
                <Card className="mb-6">
                    <CardBody>
                        <div className="flex items-center gap-4">
                            <div style={{
                                width: '64px',
                                height: '64px',
                                background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                                borderRadius: '16px',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'center'
                            }}>
                                <span style={{ color: 'white', fontSize: '24px', fontWeight: 'bold' }}>
                                    {store.name.charAt(0).toUpperCase()}
                                </span>
                            </div>
                            <div className="flex-1">
                                <h2 className="text-xl font-bold">{store.name}</h2>
                                {store.address && (
                                    <p className="text-muted text-sm">{store.address}</p>
                                )}
                                {store.phone && (
                                    <p className="text-muted text-sm">{store.phone}</p>
                                )}
                            </div>
                            <Link href="/storesetting">
                                <button
                                    style={{
                                        padding: '8px 16px',
                                        borderRadius: '8px',
                                        background: 'rgba(99, 102, 241, 0.15)',
                                        color: '#818cf8',
                                        border: 'none',
                                        cursor: 'pointer',
                                        fontSize: '14px'
                                    }}
                                >
                                    Edit
                                </button>
                            </Link>
                        </div>
                    </CardBody>
                </Card>
            )}

            {/* Settings Grid */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                {settingCards.map((card) => (
                    <Link key={card.title} href={card.href}>
                        <Card className="h-full hover:shadow-lg transition-shadow cursor-pointer">
                            <CardBody>
                                <div style={{
                                    width: '48px',
                                    height: '48px',
                                    borderRadius: '12px',
                                    background: `${card.color}20`,
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    color: card.color,
                                    marginBottom: '12px'
                                }}>
                                    {card.icon}
                                </div>
                                <h3 className="font-semibold mb-1">{card.title}</h3>
                                <p className="text-sm text-muted">{card.description}</p>
                            </CardBody>
                        </Card>
                    </Link>
                ))}
            </div>
        </AuthenticatedLayout>
    );
}
