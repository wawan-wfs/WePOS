import React from 'react';
import { Head, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import { SaveBar } from '@/Components/SaveBar';
import { Card, CardBody, CardHeader, CardTitle, Switch } from '@/Components/ui';
import { AlertTriangle, Bell, CalendarClock, Mail, Newspaper } from 'lucide-react';
import type { Store } from '@/types';

interface NotificationSettingsProps {
    store: Store;
    settings: { notifications?: { email_notifications?: boolean; low_stock_alert?: boolean; daily_report?: boolean; shift_report?: boolean } };
}

const rows = [
    {
        key: 'low_stock_alert' as const,
        icon: <AlertTriangle size={20} />,
        tone: 'warning',
        title: 'Peringatan stok menipis',
        description: 'Notifikasi muncul saat sebuah produk turun melewati batas stok rendah setelah terjual.',
    },
    {
        key: 'shift_report' as const,
        icon: <CalendarClock size={20} />,
        tone: 'primary',
        title: 'Ringkasan setiap shift',
        description: 'Kirim notifikasi saat kasir menutup shift: penjualan dan selisih kas. Selisih kas selalu diberi tahu, terlepas dari pengaturan ini.',
    },
    {
        key: 'daily_report' as const,
        icon: <Newspaper size={20} />,
        tone: 'success',
        title: 'Laporan harian',
        description: 'Setiap pukul 06.00 dikirim ringkasan penjualan kemarin: jumlah transaksi, omzet, rata-rata, dan menu terlaris.',
    },
    {
        key: 'email_notifications' as const,
        icon: <Mail size={20} />,
        tone: 'primary',
        title: 'Kirim juga lewat email',
        description: 'Laporan harian dikirim ke email pemilik. Memerlukan konfigurasi MAIL_* di server (bawaan hanya menulis ke log).',
    },
];

export default function NotificationSettings({ settings }: NotificationSettingsProps) {
    const n = settings.notifications ?? {};
    const form = useForm({
        low_stock_alert: n.low_stock_alert ?? true,
        shift_report: n.shift_report ?? false,
        daily_report: n.daily_report ?? false,
        email_notifications: n.email_notifications ?? false,
    });

    return (
        <SettingsLayout title="Notifikasi" subtitle="Atur peringatan dan laporan otomatis" icon={<Bell size={24} />}>
            <Head title="Notifikasi" />

            <Card>
                <CardHeader>
                    <CardTitle>Peringatan & laporan</CardTitle>
                </CardHeader>
                <CardBody>
                    <ul className="notif-settings">
                        {rows.map((r) => (
                            <li key={r.key}>
                                <span className={`icon-tile icon-tile-${r.tone}`}>{r.icon}</span>
                                <Switch className="notif-switch" checked={form.data[r.key]} onChange={(v) => form.setData(r.key, v)} label={r.title} description={r.description} disabled={r.key === 'email_notifications' && !form.data.daily_report} />
                            </li>
                        ))}
                    </ul>
                    {form.errors && Object.values(form.errors).length > 0 && <p className="form-error">{Object.values(form.errors)[0]}</p>}
                </CardBody>
            </Card>

            <SaveBar dirty={form.isDirty} processing={form.processing} onSave={() => form.put('/settings/notifications', { preserveScroll: true })} onReset={() => form.reset()} />
        </SettingsLayout>
    );
}
