import React from 'react';
import { Head, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import { SaveBar } from '@/Components/SaveBar';
import { Card, CardBody, CardHeader, CardTitle, Input, Select, Switch, Textarea } from '@/Components/ui';
import { Bike, ChefHat, Gift, Mail, MapPin, Phone, QrCode, Store as StoreIcon } from 'lucide-react';
import { formatCurrency } from '@/lib/format';
import type { Store } from '@/types';

interface StoreSettingsProps {
    store: Store;
}

export default function StoreSettings({ store }: StoreSettingsProps) {
    const settings = (store.settings || {}) as unknown as Record<string, unknown>;

    const rawChannels = (settings.delivery_channels || {}) as Record<string, { enabled?: boolean; markup_pct?: number; commission_pct?: number }>;
    const channelConfig = (key: 'gofood' | 'grabfood' | 'shopeefood') => ({
        enabled: rawChannels[key]?.enabled ?? true,
        markup_pct: String(rawChannels[key]?.markup_pct ?? 20),
        commission_pct: String(rawChannels[key]?.commission_pct ?? 20),
    });

    const initial = {
        name: store.name || '',
        phone: store.phone || '',
        email: store.email || '',
        address: store.address || '',
        kitchen_display_enabled: (settings.kitchen_display_enabled as boolean | undefined) ?? true,
        blind_shift_close: (settings.blind_shift_close as boolean | undefined) ?? false,
        kds_sla_minutes: String(settings.kds_sla_minutes ?? 15),
        qris_provider: String(settings.qris_provider ?? 'manual'),
        qris_webhook_secret: String(settings.qris_webhook_secret ?? ''),
        order_prefix: String(settings.order_prefix ?? 'ORD'),
        loyalty_idr_per_point: String(settings.loyalty_idr_per_point ?? 1000),
        loyalty_point_value: String(settings.loyalty_point_value ?? 1),
        delivery_channels: {
            gofood: channelConfig('gofood'),
            grabfood: channelConfig('grabfood'),
            shopeefood: channelConfig('shopeefood'),
        },
    };
    const form = useForm(initial);
    const { data, setData, errors } = form;

    const save = () => form.put('/storesetting', { preserveScroll: true });
    const perPoint = Number(data.loyalty_idr_per_point) || 0;
    const pointValue = Number(data.loyalty_point_value) || 0;
    const exampleSpend = 100000;

    return (
        <SettingsLayout title="Informasi toko" subtitle="Profil, alur operasional, dan program loyalitas" icon={<StoreIcon size={24} />}>
            <Head title="Informasi toko" />

            <Card>
                <CardHeader>
                    <CardTitle>Profil toko</CardTitle>
                </CardHeader>
                <CardBody>
                    <Input label="Nama toko" value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="Telepon" type="tel" inputMode="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} error={errors.phone} leftAddon={<Phone size={16} />} placeholder="08xx xxxx xxxx" />
                        <Input label="Email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} error={errors.email} leftAddon={<Mail size={16} />} placeholder="halo@toko.id" />
                    </div>
                    <Textarea label="Alamat" rows={2} value={data.address} onChange={(e) => setData('address', e.target.value)} error={errors.address} placeholder="Tampil di struk dan laporan" />
                    <p className="text-xs text-muted" style={{ marginTop: -4 }}>
                        <MapPin size={12} style={{ display: 'inline', verticalAlign: '-2px' }} /> Nama, alamat, dan telepon dipakai pada header struk.
                    </p>
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>
                        <ChefHat size={18} className="title-icon" /> Operasional
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <Switch
                        checked={data.kitchen_display_enabled}
                        onChange={(v) => setData('kitchen_display_enabled', v)}
                        label="Layar dapur (KDS)"
                        description="Aktif: pesanan dibayar lalu masuk antrean dapur sebelum selesai. Nonaktif: pesanan langsung selesai begitu dibayar."
                    />
                    <div style={{ height: 14 }} />
                    <Switch
                        checked={data.blind_shift_close}
                        onChange={(v) => setData('blind_shift_close', v)}
                        label="Blind Shift Close"
                        description="Aktif: sembunyikan target kas dan penjualan tunai saat kasir menghitung uang tutup shift."
                    />
                    <div style={{ height: 16 }} />
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4" style={{ alignItems: 'start' }}>
                        <Input label="Awalan nomor order" value={data.order_prefix} maxLength={6} onChange={(e) => setData('order_prefix', e.target.value.replace(/[^a-z0-9]/gi, '').toUpperCase())} error={errors.order_prefix} />
                        <Input label="Target SLA dapur (menit)" type="number" min={1} max={180} value={data.kds_sla_minutes} onChange={(e) => setData('kds_sla_minutes', e.target.value)} error={errors.kds_sla_minutes} />
                        <div className="settings-example">
                            <small>Contoh nomor order</small>
                            <strong>{(data.order_prefix || 'ORD')}-{new Date().toISOString().slice(2, 10).replace(/-/g, '')}-0001</strong>
                        </div>
                    </div>
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>
                        <QrCode size={18} className="title-icon" /> Dynamic QRIS Gateway
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            save();
                        }}
                    >
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <Select
                                label="Provider QRIS"
                                value={data.qris_provider}
                                onChange={(e) => setData('qris_provider', e.target.value)}
                                options={[
                                    { value: 'manual', label: 'Manual / Sandbox Internal' },
                                    { value: 'midtrans', label: 'Midtrans QRIS' },
                                    { value: 'xendit', label: 'Xendit QRIS' },
                                    { value: 'duitku', label: 'Duitku QRIS' },
                                ]}
                            />
                            <Input
                                label="Webhook Secret Key"
                                type="password"
                                autoComplete="new-password"
                                value={data.qris_webhook_secret}
                                onChange={(e) => setData('qris_webhook_secret', e.target.value)}
                                placeholder="Kosongkan untuk pakai env QRIS_WEBHOOK_SECRET"
                            />
                        </div>
                    </form>
                    <p className="text-xs text-muted mt-2">
                        Webhook callback endpoint: <code>/api/webhooks/qris/{data.qris_provider || 'manual'}</code>
                    </p>
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>
                        <Gift size={18} className="title-icon" /> Program loyalitas
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4" style={{ alignItems: 'start' }}>
                        <Input label="Belanja per 1 poin (Rp)" type="number" min={0} value={data.loyalty_idr_per_point} onChange={(e) => setData('loyalty_idr_per_point', e.target.value)} error={errors.loyalty_idr_per_point} leftAddon={<span className="text-sm">Rp</span>} />
                        <div className="settings-example">
                            <small>Simulasi</small>
                            <strong>{perPoint > 0 ? `Belanja ${formatCurrency(exampleSpend)} → ${Math.floor(exampleSpend / perPoint)} poin` : 'Poin dinonaktifkan'}</strong>
                        </div>
                    </div>
                    <p className="text-xs text-muted" style={{ marginTop: 8 }}>
                        Isi 0 untuk menonaktifkan perolehan poin. Tier: Silver ≥ 1.000 poin, Gold ≥ 5.000, Platinum ≥ 10.000.
                    </p>

                    <div style={{ height: 16 }} />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4" style={{ alignItems: 'start' }}>
                        <Input label="Nilai tukar 1 poin (Rp)" type="number" min={0} value={data.loyalty_point_value} onChange={(e) => setData('loyalty_point_value', e.target.value)} error={errors.loyalty_point_value} leftAddon={<span className="text-sm">Rp</span>} />
                        <div className="settings-example">
                            <small>Potongan saat pelanggan menukar poin</small>
                            <strong>{pointValue > 0 ? `1.000 poin → potongan ${formatCurrency(1000 * pointValue)}` : 'Penukaran poin dinonaktifkan'}</strong>
                        </div>
                    </div>
                    <p className="text-xs text-muted" style={{ marginTop: 8 }}>
                        Poin ditukar saat checkout di kasir: hanya poin yang benar-benar menutup tagihan yang diambil, dan poin kembali utuh bila order dibatalkan atau direfund.
                    </p>
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>
                        <Bike size={18} className="title-icon" /> Channel Delivery (GoFood / GrabFood / ShopeeFood)
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <p className="text-xs text-muted mb-4">
                        Atur markup harga otomatis dan potongan komisi platform untuk pesanan delivery. Komisi akan otomatis dikurangkan di Laporan Laba Rugi (P&amp;L).
                    </p>
                    <div className="space-y-4">
                        {(
                            [
                                { key: 'gofood', label: 'GoFood' },
                                { key: 'grabfood', label: 'GrabFood' },
                                { key: 'shopeefood', label: 'ShopeeFood' },
                            ] as const
                        ).map(({ key, label }) => {
                            const row = data.delivery_channels[key];
                            const updateRow = (patch: Partial<typeof row>) =>
                                setData('delivery_channels', {
                                    ...data.delivery_channels,
                                    [key]: { ...row, ...patch },
                                });
                            return (
                                <div key={key} className="p-3 rounded-lg border" style={{ borderColor: 'var(--border-color)' }}>
                                    <div className="flex items-center justify-between gap-4 mb-3">
                                        <strong className="text-sm">{label}</strong>
                                        <Switch checked={row.enabled} onChange={(v) => updateRow({ enabled: v })} label={row.enabled ? 'Aktif' : 'Nonaktif'} />
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <Input
                                            label="Markup harga (%)"
                                            type="number"
                                            min={0}
                                            max={100}
                                            step="0.5"
                                            value={row.markup_pct}
                                            onChange={(e) => updateRow({ markup_pct: e.target.value })}
                                            rightAddon={<span className="text-xs text-muted">%</span>}
                                        />
                                        <Input
                                            label="Komisi platform (%)"
                                            type="number"
                                            min={0}
                                            max={100}
                                            step="0.5"
                                            value={row.commission_pct}
                                            onChange={(e) => updateRow({ commission_pct: e.target.value })}
                                            rightAddon={<span className="text-xs text-muted">%</span>}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </CardBody>
            </Card>

            <SaveBar dirty={form.isDirty} processing={form.processing} onSave={save} onReset={() => form.reset()} />
        </SettingsLayout>
    );
}
