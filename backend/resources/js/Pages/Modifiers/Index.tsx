import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, CardBody, Dropdown, EmptyState, Input, Modal, PageHeader, Stagger, Switch, cn, useConfirm } from '@/Components/ui';
import { Edit, MoreVertical, Plus, SlidersHorizontal, Trash2, X } from 'lucide-react';
import { formatCurrency } from '@/lib/format';

interface ModifierOption {
    id?: number;
    name: string;
    price: number | string;
    is_default: boolean;
}

interface Modifier {
    id: number;
    name: string;
    is_required: boolean;
    min_selections: number;
    max_selections: number;
    options: ModifierOption[];
    products_count: number;
}

interface ModifiersIndexProps {
    modifiers: Modifier[];
}

const blank = () => ({ name: '', is_required: false, min_selections: 0, max_selections: 1, options: [{ name: '', price: 0, is_default: false }] as ModifierOption[] });

const ruleText = (m: Pick<Modifier, 'is_required' | 'min_selections' | 'max_selections'>) => {
    const min = m.is_required ? Math.max(1, m.min_selections) : m.min_selections;
    if (m.max_selections === 1) return m.is_required ? 'Pilih 1 (wajib)' : 'Pilih maks. 1';
    return min > 0 ? `Pilih ${min}–${m.max_selections}` : `Pilih hingga ${m.max_selections}`;
};

export default function ModifiersIndex({ modifiers }: ModifiersIndexProps) {
    const confirm = useConfirm();
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Modifier | null>(null);
    const form = useForm(blank());
    const { data, setData, errors } = form;

    const openCreate = () => {
        setEditing(null);
        form.setData(blank());
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (m: Modifier) => {
        setEditing(m);
        form.clearErrors();
        form.setData({
            name: m.name,
            is_required: !!m.is_required,
            min_selections: m.min_selections,
            max_selections: m.max_selections,
            options: m.options.map((o) => ({ id: o.id, name: o.name, price: Math.round(Number(o.price)), is_default: !!o.is_default })),
        });
        setModalOpen(true);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                setEditing(null);
            },
        };
        if (editing) form.put(`/modifiers/${editing.id}`, options);
        else form.post('/modifiers', options);
    };

    const remove = async (m: Modifier) => {
        const ok = await confirm({
            title: `Hapus modifier ${m.name}?`,
            message: m.products_count > 0 ? `Dipakai oleh ${m.products_count} produk. Semua opsi akan ikut terhapus.` : 'Semua opsi akan ikut terhapus.',
            confirmText: 'Ya, hapus',
        });
        if (ok) router.delete(`/modifiers/${m.id}`, { preserveScroll: true });
    };

    const setOption = (index: number, patch: Partial<ModifierOption>) =>
        setData(
            'options',
            data.options.map((o, i) => (i === index ? { ...o, ...patch } : patch.is_default && data.max_selections === 1 ? { ...o, is_default: false } : o))
        );

    const addOption = () => setData('options', [...data.options, { name: '', price: 0, is_default: false }]);
    const removeOption = (index: number) => data.options.length > 1 && setData('options', data.options.filter((_, i) => i !== index));

    const optionError = (index: number, field: string) => (errors as Record<string, string>)[`options.${index}.${field}`];

    return (
        <AuthenticatedLayout
            title="Modifier"
            header={
                <PageHeader
                    icon={<SlidersHorizontal size={24} />}
                    title="Modifier"
                    subtitle="Opsi tambahan produk: level pedas, topping, ukuran, dll."
                    actions={
                        <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                            Tambah modifier
                        </Button>
                    }
                />
            }
        >
            <Head title="Modifier" />

            {modifiers.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={<SlidersHorizontal size={30} />}
                        title="Belum ada modifier"
                        description="Buat grup opsi (mis. Level Pedas) lalu hubungkan ke produk di halaman ubah produk."
                        action={
                            <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                                Buat modifier pertama
                            </Button>
                        }
                    />
                </Card>
            ) : (
                <Stagger className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5" variant="scale" step={50}>
                    {modifiers.map((m) => (
                        <Card key={m.id} hover className="mod-card">
                            <CardBody>
                                <div className="mod-head">
                                    <div className="icon-tile icon-tile-primary" style={{ width: 42, height: 42 }}>
                                        <SlidersHorizontal size={19} />
                                    </div>
                                    <div style={{ flex: 1, minWidth: 0 }}>
                                        <h3>{m.name}</h3>
                                        <small>
                                            {ruleText(m)} • {m.products_count} produk
                                        </small>
                                    </div>
                                    {m.is_required && <Badge variant="warning">Wajib</Badge>}
                                    <Dropdown
                                        trigger={
                                            <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label={`Menu ${m.name}`}>
                                                <MoreVertical size={16} />
                                            </span>
                                        }
                                        items={[
                                            { label: 'Ubah', icon: <Edit size={16} />, onClick: () => openEdit(m) },
                                            { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(m), variant: 'danger' as const, divider: true },
                                        ]}
                                    />
                                </div>
                                <ul className="mod-options">
                                    {m.options.map((o) => (
                                        <li key={o.id ?? o.name}>
                                            <span>
                                                {o.is_default && <i title="Pilihan default" />}
                                                {o.name}
                                            </span>
                                            <strong>{Number(o.price) > 0 ? `+${formatCurrency(Number(o.price))}` : 'Gratis'}</strong>
                                        </li>
                                    ))}
                                </ul>
                            </CardBody>
                        </Card>
                    ))}
                </Stagger>
            )}

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah modifier' : 'Tambah modifier'}
                size="lg"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing}>
                            {editing ? 'Simpan perubahan' : 'Tambah'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit}>
                    <Input label="Nama grup" value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} placeholder="mis. Level Pedas, Topping, Ukuran" autoFocus />

                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4" style={{ alignItems: 'end' }}>
                        <Input label="Minimal pilih" type="number" min={0} value={data.min_selections} onChange={(e) => setData('min_selections', Math.max(0, parseInt(e.target.value) || 0))} error={errors.min_selections} />
                        <Input label="Maksimal pilih" type="number" min={1} value={data.max_selections} onChange={(e) => setData('max_selections', Math.max(1, parseInt(e.target.value) || 1))} error={errors.max_selections} />
                        <Switch checked={data.is_required} onChange={(v) => setData('is_required', v)} label="Wajib dipilih" />
                    </div>

                    <div className="mod-editor">
                        <div className="mod-editor-head">
                            <strong>Opsi</strong>
                            <small>{data.max_selections === 1 ? 'Hanya satu opsi boleh jadi default' : 'Beberapa opsi boleh jadi default'}</small>
                        </div>
                        {data.options.map((o, i) => (
                            <div key={i} className={cn('mod-editor-row', o.is_default && 'is-default')}>
                                <Input aria-label="Nama opsi" placeholder="Nama opsi" value={o.name} onChange={(e) => setOption(i, { name: e.target.value })} error={optionError(i, 'name')} />
                                <Input aria-label="Harga tambahan" type="number" min={0} placeholder="0" value={o.price} onChange={(e) => setOption(i, { price: e.target.value === '' ? '' : Number(e.target.value) })} error={optionError(i, 'price')} leftAddon={<span className="text-xs">+Rp</span>} />
                                <button type="button" className={cn('mod-default', o.is_default && 'is-on')} onClick={() => setOption(i, { is_default: !o.is_default })} aria-pressed={o.is_default}>
                                    Default
                                </button>
                                <button type="button" className="icon-btn" aria-label="Hapus opsi" disabled={data.options.length <= 1} onClick={() => removeOption(i)} style={{ width: 36, height: 36 }}>
                                    <X size={16} />
                                </button>
                            </div>
                        ))}
                        {errors.options && <p className="form-error">{errors.options}</p>}
                        <Button type="button" variant="ghost" size="sm" leftIcon={<Plus size={16} />} onClick={addOption}>
                            Tambah opsi
                        </Button>
                    </div>
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
