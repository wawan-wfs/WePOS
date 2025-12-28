import React from 'react';
import { Head, useForm, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Checkbox, useToast } from '@/Components/ui';
import { Bell, Save, ArrowLeft } from 'lucide-react';
import type { Store } from '@/types';

interface NotificationSettingsProps {
    store: Store;
    settings: {
        notifications?: {
            email_notifications?: boolean;
            low_stock_alert?: boolean;
            daily_report?: boolean;
            shift_report?: boolean;
        };
    };
}

export default function NotificationSettings({ store, settings }: NotificationSettingsProps) {
    const notificationSettings = settings?.notifications || {};

    const { data, setData, put, processing } = useForm({
        email_notifications: notificationSettings.email_notifications ?? true,
        low_stock_alert: notificationSettings.low_stock_alert ?? true,
        daily_report: notificationSettings.daily_report ?? false,
        shift_report: notificationSettings.shift_report ?? true,
    });

    const toast = useToast();

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/settings/notifications', {
            onSuccess: () => toast.success('Pengaturan notifikasi berhasil disimpan'),
            onError: () => toast.error('Gagal menyimpan pengaturan'),
        });
    };

    return (
        <AuthenticatedLayout
            title="Pengaturan Notifikasi"
            header={
                <div className="flex items-center gap-4">
                    <Button variant="ghost" size="sm" onClick={() => router.visit('/settings')}>
                        <ArrowLeft size={20} />
                    </Button>
                    <div>
                        <h1 className="page-title">Pengaturan Notifikasi</h1>
                        <p className="page-subtitle">Kelola preferensi notifikasi sistem</p>
                    </div>
                </div>
            }
        >
            <Head title="Pengaturan Notifikasi" />

            <div style={{ maxWidth: '48rem', margin: '0 auto' }}>
                <Card>
                    <CardHeader>
                        <div className="flex items-center gap-3">
                            <div
                                style={{
                                    width: '40px',
                                    height: '40px',
                                    borderRadius: '10px',
                                    background: 'rgba(16, 185, 129, 0.15)',
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                }}
                            >
                                <Bell size={20} style={{ color: '#10b981' }} />
                            </div>
                            <CardTitle>Preferensi Notifikasi</CardTitle>
                        </div>
                    </CardHeader>
                    <CardBody>
                        <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '1.5rem' }}>
                            <div
                                style={{
                                    display: 'flex',
                                    flexDirection: 'column',
                                    gap: '1rem',
                                }}
                            >
                                <div
                                    style={{
                                        padding: '1rem',
                                        background: 'var(--bg-tertiary)',
                                        borderRadius: '10px',
                                        display: 'flex',
                                        justifyContent: 'space-between',
                                        alignItems: 'center',
                                    }}
                                >
                                    <div>
                                        <p style={{ fontWeight: '600' }}>Notifikasi Email</p>
                                        <p style={{ fontSize: '0.875rem', color: '#9ca3af' }}>
                                            Terima notifikasi penting via email
                                        </p>
                                    </div>
                                    <Checkbox
                                        checked={data.email_notifications}
                                        onChange={(e) => setData('email_notifications', e.target.checked)}
                                    />
                                </div>

                                <div
                                    style={{
                                        padding: '1rem',
                                        background: 'var(--bg-tertiary)',
                                        borderRadius: '10px',
                                        display: 'flex',
                                        justifyContent: 'space-between',
                                        alignItems: 'center',
                                    }}
                                >
                                    <div>
                                        <p style={{ fontWeight: '600' }}>Peringatan Stok Menipis</p>
                                        <p style={{ fontSize: '0.875rem', color: '#9ca3af' }}>
                                            Notifikasi saat stok produk mencapai batas minimum
                                        </p>
                                    </div>
                                    <Checkbox
                                        checked={data.low_stock_alert}
                                        onChange={(e) => setData('low_stock_alert', e.target.checked)}
                                    />
                                </div>

                                <div
                                    style={{
                                        padding: '1rem',
                                        background: 'var(--bg-tertiary)',
                                        borderRadius: '10px',
                                        display: 'flex',
                                        justifyContent: 'space-between',
                                        alignItems: 'center',
                                    }}
                                >
                                    <div>
                                        <p style={{ fontWeight: '600' }}>Laporan Harian</p>
                                        <p style={{ fontSize: '0.875rem', color: '#9ca3af' }}>
                                            Ringkasan penjualan harian via email
                                        </p>
                                    </div>
                                    <Checkbox
                                        checked={data.daily_report}
                                        onChange={(e) => setData('daily_report', e.target.checked)}
                                    />
                                </div>

                                <div
                                    style={{
                                        padding: '1rem',
                                        background: 'var(--bg-tertiary)',
                                        borderRadius: '10px',
                                        display: 'flex',
                                        justifyContent: 'space-between',
                                        alignItems: 'center',
                                    }}
                                >
                                    <div>
                                        <p style={{ fontWeight: '600' }}>Laporan Shift</p>
                                        <p style={{ fontSize: '0.875rem', color: '#9ca3af' }}>
                                            Ringkasan saat shift ditutup
                                        </p>
                                    </div>
                                    <Checkbox
                                        checked={data.shift_report}
                                        onChange={(e) => setData('shift_report', e.target.checked)}
                                    />
                                </div>
                            </div>

                            <div className="flex justify-end gap-3 pt-4">
                                <Button variant="secondary" onClick={() => router.visit('/settings')}>
                                    Batal
                                </Button>
                                <Button type="submit" isLoading={processing} leftIcon={<Save size={18} />}>
                                    Simpan Perubahan
                                </Button>
                            </div>
                        </form>
                    </CardBody>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
