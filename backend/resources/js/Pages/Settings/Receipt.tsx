import React from 'react';
import { Head, useForm, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Input, Checkbox } from '@/Components/ui';
import { Receipt, Save, ArrowLeft } from 'lucide-react';
import type { Store } from '@/types';

interface ReceiptSettingsProps {
    store: Store;
}

export default function ReceiptSettings({ store }: ReceiptSettingsProps) {
    const { data, setData, put, processing } = useForm({
        receipt_header: store.receipt_header || '',
        receipt_footer: store.receipt_footer || '',
        logo: store.logo || '',
        show_logo: store.show_logo ?? true,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/settings/receipt');
    };

    return (
        <AuthenticatedLayout
            title="Pengaturan Struk"
            header={
                <div className="flex items-center gap-4">
                    <Button variant="ghost" size="sm" onClick={() => router.visit('/settings')}>
                        <ArrowLeft size={20} />
                    </Button>
                    <div>
                        <h1 className="page-title">Pengaturan Struk</h1>
                        <p className="page-subtitle">Kustomisasi tampilan struk pembayaran</p>
                    </div>
                </div>
            }
        >
            <Head title="Pengaturan Struk" />

            <div style={{ maxWidth: '48rem', margin: '0 auto' }}>
                <Card>
                    <CardHeader>
                        <div className="flex items-center gap-3">
                            <div
                                style={{
                                    width: '40px',
                                    height: '40px',
                                    borderRadius: '10px',
                                    background: 'rgba(99, 102, 241, 0.15)',
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                }}
                            >
                                <Receipt size={20} style={{ color: '#6366f1' }} />
                            </div>
                            <CardTitle>Kustomisasi Struk</CardTitle>
                        </div>
                    </CardHeader>
                    <CardBody>
                        <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '1.5rem' }}>
                            <div>
                                <Input
                                    label="URL Logo"
                                    value={data.logo}
                                    onChange={(e) => setData('logo', e.target.value)}
                                    placeholder="https://example.com/logo.png"
                                />
                                <p style={{ fontSize: '0.75rem', color: '#9ca3af', marginTop: '0.25rem' }}>
                                    Masukkan URL gambar logo untuk ditampilkan di struk
                                </p>
                            </div>

                            <Checkbox
                                label="Tampilkan Logo di Struk"
                                checked={data.show_logo}
                                onChange={(e) => setData('show_logo', e.target.checked)}
                            />

                            <div>
                                <label style={{ display: 'block', marginBottom: '0.5rem', fontWeight: '500' }}>
                                    Header Struk
                                </label>
                                <textarea
                                    value={data.receipt_header}
                                    onChange={(e) => setData('receipt_header', e.target.value)}
                                    placeholder="Teks yang muncul di bagian atas struk"
                                    rows={3}
                                    style={{
                                        width: '100%',
                                        padding: '0.75rem',
                                        borderRadius: '8px',
                                        background: 'var(--bg-tertiary)',
                                        border: '1px solid var(--border-primary)',
                                        color: 'inherit',
                                        resize: 'vertical',
                                    }}
                                />
                            </div>

                            <div>
                                <label style={{ display: 'block', marginBottom: '0.5rem', fontWeight: '500' }}>
                                    Footer Struk
                                </label>
                                <textarea
                                    value={data.receipt_footer}
                                    onChange={(e) => setData('receipt_footer', e.target.value)}
                                    placeholder="Teks yang muncul di bagian bawah struk (misal: Terima kasih!)"
                                    rows={3}
                                    style={{
                                        width: '100%',
                                        padding: '0.75rem',
                                        borderRadius: '8px',
                                        background: 'var(--bg-tertiary)',
                                        border: '1px solid var(--border-primary)',
                                        color: 'inherit',
                                        resize: 'vertical',
                                    }}
                                />
                            </div>

                            {/* Preview */}
                            <div>
                                <label style={{ display: 'block', marginBottom: '0.5rem', fontWeight: '500' }}>
                                    Preview Struk
                                </label>
                                <div
                                    style={{
                                        padding: '1.5rem',
                                        background: 'white',
                                        borderRadius: '8px',
                                        fontFamily: 'Courier New, monospace',
                                        fontSize: '12px',
                                        color: '#000',
                                        textAlign: 'center',
                                    }}
                                >
                                    {data.show_logo && data.logo && (
                                        <img
                                            src={data.logo}
                                            alt="Logo"
                                            style={{ width: '50px', height: '50px', margin: '0 auto 10px', objectFit: 'contain' }}
                                        />
                                    )}
                                    <h3 style={{ fontWeight: 'bold', marginBottom: '5px' }}>{store.name}</h3>
                                    {data.receipt_header && (
                                        <p style={{ fontSize: '10px', marginBottom: '10px' }}>{data.receipt_header}</p>
                                    )}
                                    <div style={{ borderTop: '1px dashed #000', margin: '10px 0' }} />
                                    <p style={{ textAlign: 'left' }}>Nasi Goreng x1 ..... Rp 25.000</p>
                                    <p style={{ textAlign: 'left' }}>Es Teh x2 ......... Rp 10.000</p>
                                    <div style={{ borderTop: '1px dashed #000', margin: '10px 0' }} />
                                    <p style={{ fontWeight: 'bold', textAlign: 'right' }}>TOTAL: Rp 35.000</p>
                                    <div style={{ borderTop: '1px dashed #000', margin: '10px 0' }} />
                                    {data.receipt_footer && (
                                        <p style={{ fontSize: '10px' }}>{data.receipt_footer}</p>
                                    )}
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
