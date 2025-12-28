import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Input, Select, Checkbox, useToast } from '@/Components/ui';
import { ArrowLeft, Save, Store as StoreIcon, Phone, Mail, MapPin, Clock, Receipt, ChefHat, Settings } from 'lucide-react';
import type { Store } from '@/types';

interface StoreSettingsProps {
    store: Store;
}

export default function StoreSettings({ store }: StoreSettingsProps) {
    const toast = useToast();
    const storeSettings = store.settings || {};

    const { data, setData, put, processing, errors } = useForm({
        name: store.name || '',
        phone: store.phone || '',
        email: store.email || '',
        address: store.address || '',
        tax_rate: store.tax_rate?.toString() || '0',
        service_charge: store.service_charge?.toString() || '0',
        currency: store.currency || 'IDR',
        timezone: store.timezone || 'Asia/Jakarta',
        receipt_header: store.receipt_header || '',
        receipt_footer: store.receipt_footer || '',
        kitchen_display_enabled: storeSettings.kitchen_display_enabled ?? true,
        service_charge_enabled: storeSettings.service_charge_enabled ?? false,
        tax_enabled: storeSettings.tax_enabled ?? false,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/storesetting', {
            onSuccess: () => toast.success('Pengaturan toko berhasil disimpan'),
            onError: () => toast.error('Gagal menyimpan pengaturan'),
        });
    };

    return (
        <AuthenticatedLayout
            title="Pengaturan Toko"
            header={
                <div className="flex items-center gap-4">
                    <Link href="/settings">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={20} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Pengaturan Toko</h1>
                        <p className="page-subtitle">Kelola informasi dan konfigurasi toko</p>
                    </div>
                </div>
            }
        >
            <Head title="Pengaturan Toko" />

            <form onSubmit={handleSubmit}>
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div className="lg:col-span-2 space-y-6">
                        {/* Basic Info */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <StoreIcon size={20} />
                                    Informasi Dasar
                                </CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Input
                                    label="Nama Toko"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    error={errors.name}
                                    placeholder="Nama toko Anda"
                                    required
                                />
                                <div className="grid grid-cols-2 gap-4">
                                    <Input
                                        label="No. Telepon"
                                        value={data.phone}
                                        onChange={(e) => setData('phone', e.target.value)}
                                        error={errors.phone}
                                        placeholder="08xx xxxx xxxx"
                                        leftAddon={<Phone size={16} />}
                                    />
                                    <Input
                                        label="Email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        error={errors.email}
                                        placeholder="email@example.com"
                                        leftAddon={<Mail size={16} />}
                                    />
                                </div>
                                <Input
                                    label="Alamat"
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                    error={errors.address}
                                    placeholder="Alamat lengkap toko"
                                    leftAddon={<MapPin size={16} />}
                                />
                            </CardBody>
                        </Card>

                        {/* Tax & Fees */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Receipt size={20} />
                                    Pajak & Biaya
                                </CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                {/* Tax Toggle */}
                                <div
                                    style={{
                                        display: 'flex',
                                        justifyContent: 'space-between',
                                        alignItems: 'center',
                                        padding: '1rem',
                                        background: 'var(--bg-tertiary)',
                                        borderRadius: '10px',
                                    }}
                                >
                                    <div>
                                        <span style={{ fontWeight: '600' }}>Aktifkan Pajak</span>
                                        <p style={{ fontSize: '0.875rem', color: '#9ca3af', marginTop: '0.25rem' }}>
                                            Pajak akan diterapkan pada setiap transaksi
                                        </p>
                                    </div>
                                    <Checkbox
                                        checked={data.tax_enabled}
                                        onChange={(e) => setData('tax_enabled', e.target.checked)}
                                    />
                                </div>

                                {data.tax_enabled && (
                                    <Input
                                        label="Persentase Pajak (%)"
                                        type="number"
                                        value={data.tax_rate}
                                        onChange={(e) => setData('tax_rate', e.target.value)}
                                        error={errors.tax_rate}
                                        placeholder="11"
                                        min="0"
                                        max="100"
                                        step="0.1"

                                    />
                                )}

                                <Input
                                    label="Service Charge (%)"
                                    type="number"
                                    value={data.service_charge}
                                    onChange={(e) => setData('service_charge', e.target.value)}
                                    error={errors.service_charge}
                                    placeholder="0"
                                    min="0"
                                    max="100"
                                    step="0.1"

                                />
                            </CardBody>
                        </Card>

                        {/* Receipt */}
                        <Card>
                            <CardHeader>
                                <CardTitle>Struk Pembayaran</CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Input
                                    label="Header Struk"
                                    value={data.receipt_header}
                                    onChange={(e) => setData('receipt_header', e.target.value)}
                                    placeholder="Teks di bagian atas struk"
                                />
                                <Input
                                    label="Footer Struk"
                                    value={data.receipt_footer}
                                    onChange={(e) => setData('receipt_footer', e.target.value)}
                                    placeholder="Contoh: Terima kasih telah berbelanja!"
                                />
                            </CardBody>
                        </Card>

                        {/* Operations */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Settings size={20} />
                                    Operasional
                                </CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <div
                                    style={{
                                        display: 'flex',
                                        justifyContent: 'space-between',
                                        alignItems: 'center',
                                        padding: '1rem',
                                        background: 'var(--bg-tertiary)',
                                        borderRadius: '10px',
                                    }}
                                >
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <ChefHat size={18} style={{ color: '#f59e0b' }} />
                                            <span style={{ fontWeight: '600' }}>Kitchen Display</span>
                                        </div>
                                        <p style={{ fontSize: '0.875rem', color: '#9ca3af', marginTop: '0.25rem' }}>
                                            Aktifkan untuk menampilkan pesanan di Kitchen Display System.
                                            Pesanan akan masuk ke dapur sebelum marked completed.
                                        </p>
                                    </div>
                                    <Checkbox
                                        checked={data.kitchen_display_enabled}
                                        onChange={(e) => setData('kitchen_display_enabled', e.target.checked)}
                                    />
                                </div>

                                <div
                                    style={{
                                        display: 'flex',
                                        justifyContent: 'space-between',
                                        alignItems: 'center',
                                        padding: '1rem',
                                        background: 'var(--bg-tertiary)',
                                        borderRadius: '10px',
                                    }}
                                >
                                    <div>
                                        <span style={{ fontWeight: '600' }}>Service Charge</span>
                                        <p style={{ fontSize: '0.875rem', color: '#9ca3af', marginTop: '0.25rem' }}>
                                            Aktifkan biaya layanan pada setiap transaksi
                                        </p>
                                    </div>
                                    <Checkbox
                                        checked={data.service_charge_enabled}
                                        onChange={(e) => setData('service_charge_enabled', e.target.checked)}
                                    />
                                </div>
                            </CardBody>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        {/* Regional */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Clock size={20} />
                                    Regional
                                </CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Select
                                    label="Mata Uang"
                                    options={[
                                        { value: 'IDR', label: 'IDR - Rupiah' },
                                        { value: 'USD', label: 'USD - Dollar' },
                                        { value: 'SGD', label: 'SGD - Singapore Dollar' },
                                    ]}
                                    value={data.currency}
                                    onChange={(e) => setData('currency', e.target.value)}
                                />
                                <Select
                                    label="Zona Waktu"
                                    options={[
                                        { value: 'Asia/Jakarta', label: 'WIB (Jakarta)' },
                                        { value: 'Asia/Makassar', label: 'WITA (Makassar)' },
                                        { value: 'Asia/Jayapura', label: 'WIT (Jayapura)' },
                                    ]}
                                    value={data.timezone}
                                    onChange={(e) => setData('timezone', e.target.value)}
                                />
                            </CardBody>
                        </Card>

                        {/* Save Button */}
                        <Card>
                            <CardBody>
                                <Button
                                    type="submit"
                                    className="w-full"
                                    size="lg"
                                    isLoading={processing}
                                    leftIcon={<Save size={18} />}
                                >
                                    Simpan Pengaturan
                                </Button>
                            </CardBody>
                        </Card>

                        {/* Preview */}
                        <Card>
                            <CardHeader>
                                <CardTitle>Preview Struk</CardTitle>
                            </CardHeader>
                            <CardBody>
                                <div
                                    className="p-4 rounded-lg text-center text-sm"
                                    style={{ background: 'var(--bg-tertiary)', fontFamily: 'monospace' }}
                                >
                                    <p className="font-bold">{data.name || 'Nama Toko'}</p>
                                    <p className="text-muted text-xs">{data.receipt_header || '---'}</p>
                                    <div className="border-t border-dashed my-2" style={{ borderColor: 'var(--border-primary)' }} />
                                    <p className="text-xs text-muted">... item transaksi ...</p>
                                    <div className="border-t border-dashed my-2" style={{ borderColor: 'var(--border-primary)' }} />
                                    <p className="text-xs">Pajak: {data.tax_rate}%</p>
                                    <p className="text-xs">Service: {data.service_charge}%</p>
                                    <div className="border-t border-dashed my-2" style={{ borderColor: 'var(--border-primary)' }} />
                                    <p className="text-xs text-muted">{data.receipt_footer || 'Terima kasih!'}</p>
                                </div>
                            </CardBody>
                        </Card>
                    </div>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
