import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import { SaveBar } from '@/Components/SaveBar';
import { Badge, Button, Card, CardBody, CardHeader, CardTitle, Dropdown, EmptyState, Input, Modal, Segmented, Switch, useConfirm } from '@/Components/ui';
import { CheckCircle2, Edit, MoreVertical, Percent, Plus, Receipt, Trash2 } from 'lucide-react';
import { formatCurrency } from '@/lib/format';
import type { Store, Tax } from '@/types';

interface TaxSettingsProps {
    store: Store;
    taxes: Tax[];
}

export default function TaxSettings({ store, taxes = [] }: TaxSettingsProps) {
    const confirm = useConfirm();
    const settings = (store.settings || {}) as unknown as Record<string, unknown>;

    const form = useForm({
        name: store.name,
        tax_enabled: !!settings.tax_enabled,
        tax_rate: String(Number(store.tax_rate ?? 0)),
        tax_inclusive: !!settings.tax_inclusive,
        tax_on_service_charge: !!settings.tax_on_service_charge,
        service_charge_enabled: !!settings.service_charge_enabled,
        service_charge: String(Number(store.service_charge ?? settings.service_charge_percentage ?? 0)),
        cash_rounding: String(Number(settings.cash_rounding ?? 0)),
    });
    const { data, setData, errors } = form;

    const save = () => {
        form.transform((d) => ({ ...d, cash_rounding: Number(d.cash_rounding) || 0 }));
        form.put('/storesetting', { preserveScroll: true });
    };

    // Live example on a 100.000 sale (service on the amount, PB1 option, and cash rounding)
    const base = 100000;
    const svcRate = data.service_charge_enabled ? Number(data.service_charge) || 0 : 0;
    const taxRate = data.tax_enabled ? Number(data.tax_rate) || 0 : 0;
    const service = Math.round(base * (svcRate / 100));
    const taxBase = data.tax_on_service_charge ? base + service : base;
    const tax = Math.round(data.tax_inclusive ? taxBase - taxBase / (1 + taxRate / 100) : taxBase * (taxRate / 100));
    const rawTotal = Math.round(base + service + (data.tax_inclusive ? 0 : tax));
    const rounding = Number(data.cash_rounding) || 0;
    const total = rounding === 100 || rounding === 500 ? Math.round(rawTotal / rounding) * rounding : rawTotal;

    // ---- presets ----
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Tax | null>(null);
    const preset = useForm({ name: '', rate: '', type: 'exclusive' as 'inclusive' | 'exclusive', is_default: false });

    const openPreset = (t?: Tax) => {
        setEditing(t ?? null);
        preset.clearErrors();
        preset.setData(t ? { name: t.name, rate: String(Number(t.rate)), type: t.type, is_default: !!t.is_default } : { name: '', rate: '', type: 'exclusive', is_default: taxes.length === 0 });
        setModalOpen(true);
    };

    const submitPreset = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setModalOpen(false) };
        if (editing) preset.put(`/settings/tax/${editing.id}`, options);
        else preset.post('/settings/tax', options);
    };

    const applyAsDefault = (t: Tax) =>
        router.put(`/settings/tax/${t.id}`, { name: t.name, rate: t.rate, type: t.type, is_default: true, is_active: true }, { preserveScroll: true });

    const removePreset = async (t: Tax) => {
        const ok = await confirm({ title: `Hapus ${t.name}?`, message: 'Preset pajak akan dihapus. Tarif aktif toko tidak berubah.', confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/settings/tax/${t.id}`, { preserveScroll: true });
    };

    return (
        <SettingsLayout title="Pajak & biaya" subtitle="PPN dan service charge yang dihitung otomatis di POS" icon={<Percent size={24} />}>
            <Head title="Pajak & biaya" />

            <Card>
                <CardHeader>
                    <CardTitle>Pajak penjualan (PPN)</CardTitle>
                    <Badge variant={data.tax_enabled ? 'success' : 'neutral'} dot>
                        {data.tax_enabled ? 'Aktif' : 'Nonaktif'}
                    </Badge>
                </CardHeader>
                <CardBody>
                    <Switch checked={data.tax_enabled} onChange={(v) => setData('tax_enabled', v)} label="Hitung pajak di setiap order" description="Dihitung dari nilai setelah diskon." />
                    {data.tax_enabled && (
                        <div className="settings-reveal">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4" style={{ alignItems: 'start' }}>
                                <Input label="Tarif (%)" type="number" min={0} max={100} step="0.01" value={data.tax_rate} onChange={(e) => setData('tax_rate', e.target.value)} error={errors.tax_rate} rightAddon={<span className="text-sm">%</span>} />
                                <div>
                                    <label className="label">Cara penghitungan</label>
                                    <Segmented
                                        value={data.tax_inclusive ? 'inclusive' : 'exclusive'}
                                        onChange={(v) => setData('tax_inclusive', v === 'inclusive')}
                                        options={[
                                            { value: 'exclusive', label: 'Ditambahkan' },
                                            { value: 'inclusive', label: 'Sudah termasuk' },
                                        ]}
                                    />
                                </div>
                            </div>
                            <p className="text-xs text-muted" style={{ marginTop: 8 }}>
                                {data.tax_inclusive ? 'Harga menu sudah mengandung pajak; struk hanya menampilkan porsi pajaknya.' : 'Pajak ditambahkan di atas harga menu pada total pembayaran.'}
                            </p>
                        </div>
                    )}
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Biaya layanan (service charge)</CardTitle>
                    <Badge variant={data.service_charge_enabled ? 'success' : 'neutral'} dot>
                        {data.service_charge_enabled ? 'Aktif' : 'Nonaktif'}
                    </Badge>
                </CardHeader>
                <CardBody>
                    <Switch checked={data.service_charge_enabled} onChange={(v) => setData('service_charge_enabled', v)} label="Tambahkan service charge" description="Dihitung dari nilai setelah diskon, sebelum pajak." />
                    {data.service_charge_enabled && (
                        <div className="settings-reveal space-y-4">
                            <Input label="Persentase (%)" type="number" min={0} max={100} step="0.01" value={data.service_charge} onChange={(e) => setData('service_charge', e.target.value)} error={errors.service_charge} rightAddon={<span className="text-sm">%</span>} />
                            {data.tax_enabled && (
                                <Switch
                                    checked={data.tax_on_service_charge}
                                    onChange={(v) => setData('tax_on_service_charge', v)}
                                    label="Pajak dihitung setelah service charge (PB1)"
                                    description="Standar restoran Indonesia: PB1 dihitung dari subtotal + service charge."
                                />
                            )}
                        </div>
                    )}
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Pembulatan total kasir</CardTitle>
                </CardHeader>
                <CardBody>
                    <Segmented
                        value={data.cash_rounding}
                        onChange={(v) => setData('cash_rounding', v)}
                        options={[
                            { value: '0', label: 'Tanpa pembulatan' },
                            { value: '100', label: 'Kelipatan Rp 100' },
                            { value: '500', label: 'Kelipatan Rp 500' },
                        ]}
                    />
                    <p className="text-xs text-muted" style={{ marginTop: 8 }}>
                        Membulatkan grand total secara otomatis agar uang kembalian lebih praktis.
                    </p>
                </CardBody>
            </Card>

            <Card className="receipt-sim">
                <CardHeader>
                    <CardTitle>
                        <Receipt size={18} className="title-icon" /> Simulasi untuk belanja {formatCurrency(base)}
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <dl className="order-dl">
                        <div>
                            <dt>Subtotal</dt>
                            <dd>{formatCurrency(base)}</dd>
                        </div>
                        {service > 0 && (
                            <div>
                                <dt>Service charge ({svcRate}%)</dt>
                                <dd>{formatCurrency(service)}</dd>
                            </div>
                        )}
                        {tax > 0 && (
                            <div>
                                <dt>{data.tax_inclusive ? `Termasuk PPN (${taxRate}%)` : `PPN (${taxRate}%)`}</dt>
                                <dd style={data.tax_inclusive ? { opacity: 0.65, fontStyle: 'italic' } : undefined}>{formatCurrency(tax)}</dd>
                            </div>
                        )}
                        <div className="is-total">
                            <dt>Total bayar</dt>
                            <dd>{formatCurrency(total)}</dd>
                        </div>
                    </dl>
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Preset tarif</CardTitle>
                    <Button size="sm" variant="secondary" leftIcon={<Plus size={15} />} onClick={() => openPreset()}>
                        Tambah preset
                    </Button>
                </CardHeader>
                <CardBody>
                    {taxes.length === 0 ? (
                        <EmptyState icon={<Percent size={26} />} title="Belum ada preset" description="Simpan tarif yang sering dipakai (mis. PPN 11%) lalu pakai dengan satu klik." />
                    ) : (
                        <ul className="tax-presets">
                            {taxes.map((t) => (
                                <li key={t.id} className={t.is_default ? 'is-default' : undefined}>
                                    <div>
                                        <strong>{t.name}</strong>
                                        <small>
                                            {Number(t.rate)}% • {t.type === 'inclusive' ? 'sudah termasuk' : 'ditambahkan'}
                                        </small>
                                    </div>
                                    {t.is_default ? (
                                        <Badge variant="success" dot>
                                            Dipakai
                                        </Badge>
                                    ) : (
                                        <Button size="sm" variant="ghost" onClick={() => applyAsDefault(t)} leftIcon={<CheckCircle2 size={14} />}>
                                            Pakai
                                        </Button>
                                    )}
                                    <Dropdown
                                        trigger={
                                            <span className="icon-btn" style={{ width: 32, height: 32 }} aria-label={`Menu ${t.name}`}>
                                                <MoreVertical size={15} />
                                            </span>
                                        }
                                        items={[
                                            { label: 'Ubah', icon: <Edit size={16} />, onClick: () => openPreset(t) },
                                            { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => removePreset(t), variant: 'danger' as const, divider: true },
                                        ]}
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="text-xs text-muted" style={{ marginTop: 12 }}>
                        Preset yang dipakai otomatis menjadi tarif PPN toko. Mengubah tarif di atas juga memperbarui preset tersebut.
                    </p>
                </CardBody>
            </Card>

            <SaveBar dirty={form.isDirty} processing={form.processing} onSave={save} onReset={() => form.reset()} />

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah preset pajak' : 'Tambah preset pajak'}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submitPreset} isLoading={preset.processing}>
                            Simpan
                        </Button>
                    </>
                }
            >
                <form onSubmit={submitPreset}>
                    <Input label="Nama" value={preset.data.name} onChange={(e) => preset.setData('name', e.target.value)} error={preset.errors.name} placeholder="mis. PPN 11%" autoFocus />
                    <Input label="Tarif (%)" type="number" min={0} max={100} step="0.01" value={preset.data.rate} onChange={(e) => preset.setData('rate', e.target.value)} error={preset.errors.rate} />
                    <Segmented
                        value={preset.data.type}
                        onChange={(v) => preset.setData('type', v)}
                        options={[
                            { value: 'exclusive', label: 'Ditambahkan' },
                            { value: 'inclusive', label: 'Sudah termasuk' },
                        ]}
                    />
                    <div style={{ height: 14 }} />
                    <Switch checked={preset.data.is_default} onChange={(v) => preset.setData('is_default', v)} label="Pakai sebagai tarif toko" />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </SettingsLayout>
    );
}
