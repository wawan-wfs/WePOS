import React from 'react';
import { Head, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import { SaveBar } from '@/Components/SaveBar';
import { Card, CardBody, CardHeader, CardTitle, Input, Switch, Textarea } from '@/Components/ui';
import { Receipt as ReceiptIcon } from 'lucide-react';
import { formatCurrency } from '@/lib/format';
import type { Store } from '@/types';

interface ReceiptSettingsProps {
    store: Store & { show_logo?: boolean; logo?: string | null };
}

export default function ReceiptSettings({ store }: ReceiptSettingsProps) {
    const form = useForm({
        logo: store.logo ?? '',
        show_logo: store.show_logo ?? true,
        receipt_header: store.receipt_header ?? '',
        receipt_footer: store.receipt_footer ?? '',
    });
    const { data, setData, errors } = form;
    const save = () => form.put('/settings/receipt', { preserveScroll: true });

    const lines = [
        { name: 'Nasi Goreng Spesial', qty: 1, price: 25000 },
        { name: 'Es Teh Manis', qty: 2, price: 8000 },
    ];
    const total = lines.reduce((s, l) => s + l.qty * l.price, 0);

    return (
        <SettingsLayout title="Struk & cetak" subtitle="Tampilan struk yang dicetak atau dikirim ke pelanggan" icon={<ReceiptIcon size={24} />}>
            <Head title="Struk & cetak" />

            <div className="receipt-settings">
                <div style={{ display: 'grid', gap: 20, minWidth: 0 }}>
                    <Card>
                        <CardHeader>
                            <CardTitle>Logo</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <Input label="URL logo" value={data.logo} onChange={(e) => setData('logo', e.target.value)} error={errors.logo} placeholder="https://contoh.com/logo.png" />
                            <Switch checked={data.show_logo} onChange={(v) => setData('show_logo', v)} label="Tampilkan logo di struk" description="Gunakan gambar persegi berlatar putih agar tercetak jelas di printer thermal." />
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Teks struk</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <Textarea label="Header" rows={3} maxLength={500} value={data.receipt_header} onChange={(e) => setData('receipt_header', e.target.value)} error={errors.receipt_header} placeholder="Alamat, jam buka, nomor WhatsApp…" />
                            <Textarea label="Footer" rows={3} maxLength={500} value={data.receipt_footer} onChange={(e) => setData('receipt_footer', e.target.value)} error={errors.receipt_footer} placeholder="Terima kasih sudah berkunjung! Follow IG @tokoanda" />
                        </CardBody>
                    </Card>
                </div>

                <div className="receipt-paper-wrap">
                    <p className="receipt-paper-label">Pratinjau contoh — bukan transaksi aktual</p>
                    <div className="receipt-paper">
                        {data.show_logo && data.logo && <img src={data.logo} alt="Logo" onError={(e) => ((e.currentTarget as HTMLImageElement).style.display = 'none')} />}
                        <h3>{store.name}</h3>
                        {store.address && <p className="muted">{store.address}</p>}
                        {data.receipt_header && <p className="muted">{data.receipt_header}</p>}
                        <hr />
                        <div className="row muted">
                            <span>ORD-261004-0012</span>
                            <span>18.45</span>
                        </div>
                        <hr />
                        {lines.map((l) => (
                            <div key={l.name} className="row">
                                <span>
                                    {l.qty}× {l.name}
                                </span>
                                <span>{formatCurrency(l.qty * l.price)}</span>
                            </div>
                        ))}
                        <hr />
                        <div className="row total">
                            <span>TOTAL</span>
                            <span>{formatCurrency(total)}</span>
                        </div>
                        <div className="row muted">
                            <span>Tunai</span>
                            <span>{formatCurrency(50000)}</span>
                        </div>
                        <div className="row muted">
                            <span>Kembali</span>
                            <span>{formatCurrency(50000 - total)}</span>
                        </div>
                        <hr />
                        {data.receipt_footer ? <p className="muted center">{data.receipt_footer}</p> : <p className="muted center">Terima kasih!</p>}
                    </div>
                </div>
            </div>

            <SaveBar dirty={form.isDirty} processing={form.processing} onSave={save} onReset={() => form.reset()} />
        </SettingsLayout>
    );
}
