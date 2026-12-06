import React, { useMemo, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, CardBody, CardHeader, CardTitle, Input, Modal, PageHeader, SearchInput, Segmented, Stagger, StatCard, Table, Textarea, useConfirm } from '@/Components/ui';
import { AlertTriangle, Edit, FlaskConical, PackagePlus, Plus, SlidersHorizontal, Trash2, Wallet } from 'lucide-react';
import { formatCurrency, formatNumber, timeAgo } from '@/lib/format';

interface IngredientItem {
    id: number;
    name: string;
    sku: string | null;
    unit: string;
    stock_quantity: number;
    low_stock_threshold: number;
    cost_per_unit: number;
    is_active: boolean;
    is_low_stock: boolean;
    stock_value: number;
}

interface LedgerRow {
    id: number;
    ingredient_name: string;
    unit: string;
    type: string;
    quantity: number;
    quantity_before: number;
    quantity_after: number;
    unit_cost: number;
    notes: string | null;
    user_name: string;
    created_at: string;
}

interface IngredientsProps {
    ingredients: IngredientItem[];
    stats: {
        total_ingredients: number;
        low_stock: number;
        total_value: number;
        waste_30d: number;
    };
    recentLedgers: LedgerRow[];
}

const ledgerMeta: Record<string, { label: string; variant: 'success' | 'danger' | 'warning' | 'info' | 'neutral' }> = {
    in: { label: 'Masuk', variant: 'success' },
    out: { label: 'Keluar', variant: 'danger' },
    sale: { label: 'Terpakai (Order)', variant: 'info' },
    refund: { label: 'Kembali (Refund)', variant: 'success' },
    adjustment: { label: 'Penyesuaian', variant: 'warning' },
    waste: { label: 'Waste / Rusak', variant: 'danger' },
};

export default function IngredientsIndex({ ingredients = [], stats, recentLedgers = [] }: IngredientsProps) {
    const confirm = useConfirm();
    const [search, setSearch] = useState('');
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<IngredientItem | null>(null);
    const [adjustTarget, setAdjustTarget] = useState<IngredientItem | null>(null);

    const form = useForm({
        name: '',
        sku: '',
        unit: 'gr',
        stock_quantity: '0',
        low_stock_threshold: '0',
        cost_per_unit: '0',
        is_active: true,
    });

    const adjustForm = useForm({
        type: 'in' as 'in' | 'out' | 'adjustment' | 'waste',
        quantity: '',
        unit_cost: '',
        notes: '',
    });

    const visible = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return ingredients;
        return ingredients.filter((i) => i.name.toLowerCase().includes(q) || (i.sku ?? '').toLowerCase().includes(q));
    }, [ingredients, search]);

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        form.setData({ name: '', sku: '', unit: 'gr', stock_quantity: '0', low_stock_threshold: '100', cost_per_unit: '0', is_active: true });
        setFormOpen(true);
    };

    const openEdit = (item: IngredientItem) => {
        setEditing(item);
        form.clearErrors();
        form.setData({
            name: item.name,
            sku: item.sku ?? '',
            unit: item.unit,
            stock_quantity: String(item.stock_quantity),
            low_stock_threshold: String(item.low_stock_threshold),
            cost_per_unit: String(item.cost_per_unit),
            is_active: item.is_active,
        });
        setFormOpen(true);
    };

    const submitForm = (e: React.FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setFormOpen(false) };
        if (editing) form.put(`/ingredients/${editing.id}`, opts);
        else form.post('/ingredients', opts);
    };

    const openAdjust = (item: IngredientItem) => {
        adjustForm.reset();
        adjustForm.clearErrors();
        adjustForm.setData({ type: 'in', quantity: '', unit_cost: String(item.cost_per_unit || ''), notes: '' });
        setAdjustTarget(item);
    };

    const submitAdjust = (e: React.FormEvent) => {
        e.preventDefault();
        if (!adjustTarget) return;
        adjustForm.post(`/ingredients/${adjustTarget.id}/adjust`, {
            preserveScroll: true,
            onSuccess: () => setAdjustTarget(null),
        });
    };

    const remove = async (item: IngredientItem) => {
        const ok = await confirm({
            title: `Hapus ${item.name}?`,
            message: 'Bahan baku ini akan dihapus dan dilepas dari resep produk yang memakainya.',
            confirmText: 'Ya, hapus',
        });
        if (ok) router.delete(`/ingredients/${item.id}`, { preserveScroll: true });
    };

    const columns = [
        {
            key: 'name',
            header: 'Bahan baku',
            render: (i: IngredientItem) => (
                <div>
                    <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                        {i.name}
                    </p>
                    <p className="text-xs text-muted">{i.sku ? `SKU: ${i.sku}` : 'Tanpa SKU'}</p>
                </div>
            ),
        },
        {
            key: 'stock',
            header: 'Stok',
            render: (i: IngredientItem) => (
                <div className="tabular-nums">
                    <strong>{formatNumber(i.stock_quantity)}</strong> <span className="text-xs text-muted">{i.unit}</span>
                    {i.is_low_stock && (
                        <div className="mt-1">
                            <Badge variant="warning" dot>
                                Menipis (min {formatNumber(i.low_stock_threshold)})
                            </Badge>
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'cost',
            header: 'Harga / unit',
            render: (i: IngredientItem) => <span className="tabular-nums">{formatCurrency(i.cost_per_unit)} / {i.unit}</span>,
        },
        {
            key: 'value',
            header: 'Nilai stok',
            render: (i: IngredientItem) => <span className="font-semibold tabular-nums">{formatCurrency(i.stock_value)}</span>,
        },
        {
            key: 'actions',
            header: 'Aksi',
            render: (i: IngredientItem) => (
                <div className="flex items-center gap-1">
                    <Button size="sm" variant="secondary" leftIcon={<SlidersHorizontal size={14} />} onClick={() => openAdjust(i)}>
                        Mutasi
                    </Button>
                    <button type="button" className="icon-btn" aria-label={`Ubah ${i.name}`} onClick={() => openEdit(i)}>
                        <Edit size={15} />
                    </button>
                    <button type="button" className="icon-btn" aria-label={`Hapus ${i.name}`} onClick={() => remove(i)}>
                        <Trash2 size={15} />
                    </button>
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Bahan baku"
            header={
                <PageHeader
                    icon={<FlaskConical size={24} />}
                    title="Bahan baku & resep"
                    subtitle="Kelola stok bahan mentah, pemakaian resep (BOM), dan pencatatan waste"
                    actions={
                        <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                            Tambah bahan
                        </Button>
                    }
                />
            }
        >
            <Head title="Bahan baku" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Total bahan" count={stats.total_ingredients} icon={<FlaskConical size={22} />} iconColor="primary" />
                <StatCard label="Stok menipis" count={stats.low_stock} icon={<AlertTriangle size={22} />} iconColor={stats.low_stock > 0 ? 'warning' : 'success'} />
                <StatCard label="Nilai persediaan" count={stats.total_value} format={formatCurrency} icon={<Wallet size={22} />} iconColor="success" />
                <StatCard label="Waste 30 hari" count={stats.waste_30d} format={formatCurrency} icon={<PackagePlus size={22} />} iconColor="danger" />
            </Stagger>

            <Card className="mb-6">
                <CardBody>
                    <div style={{ maxWidth: 420 }}>
                        <SearchInput placeholder="Cari nama atau SKU bahan…" value={search} onChange={(e) => setSearch(e.target.value)} onClear={() => setSearch('')} />
                    </div>
                </CardBody>
            </Card>

            <Table
                columns={columns}
                data={visible}
                keyExtractor={(i) => i.id}
                emptyMessage={ingredients.length === 0 ? 'Belum ada bahan baku' : 'Tidak ada bahan yang cocok'}
                emptyDescription="Tambahkan bahan baku seperti kopi, susu, atau kemasan untuk menghitung HPP resep otomatis."
                emptyIcon={<FlaskConical size={30} />}
            />

            {recentLedgers.length > 0 && (
                <Card className="mt-6">
                    <CardHeader>
                        <CardTitle>Riwayat mutasi bahan terbaru</CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="space-y-3">
                            {recentLedgers.map((row) => {
                                const meta = ledgerMeta[row.type] ?? { label: row.type, variant: 'neutral' as const };
                                const sign = row.quantity > 0 ? '+' : '';
                                return (
                                    <div key={row.id} className="flex items-center justify-between gap-4 py-2 border-b" style={{ borderColor: 'var(--border-color)' }}>
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <strong>{row.ingredient_name}</strong>
                                                <Badge variant={meta.variant}>{meta.label}</Badge>
                                            </div>
                                            <p className="text-xs text-muted">
                                                {row.notes || '—'} • {row.user_name} • {timeAgo(row.created_at)}
                                            </p>
                                        </div>
                                        <div className="text-right tabular-nums">
                                            <strong style={{ color: row.quantity >= 0 ? 'var(--color-success-500)' : 'var(--color-danger-500)' }}>
                                                {sign}
                                                {formatNumber(row.quantity)} {row.unit}
                                            </strong>
                                            <p className="text-xs text-muted">
                                                {formatNumber(row.quantity_before)} → {formatNumber(row.quantity_after)} {row.unit}
                                            </p>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </CardBody>
                </Card>
            )}

            <Modal
                isOpen={formOpen}
                onClose={() => setFormOpen(false)}
                title={editing ? `Ubah ${editing.name}` : 'Tambah bahan baku'}
                size="md"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setFormOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submitForm} isLoading={form.processing}>
                            Simpan
                        </Button>
                    </>
                }
            >
                <form onSubmit={submitForm} className="space-y-4">
                    <Input label="Nama bahan" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} placeholder="mis. Biji Kopi Arabika" autoFocus />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="SKU (opsional)" value={form.data.sku} onChange={(e) => form.setData('sku', e.target.value)} error={form.errors.sku} />
                        <Input label="Satuan dasar" value={form.data.unit} onChange={(e) => form.setData('unit', e.target.value)} error={form.errors.unit} placeholder="gr, ml, pcs" />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        {!editing && <Input label="Stok awal" type="number" step="0.001" min={0} value={form.data.stock_quantity} onChange={(e) => form.setData('stock_quantity', e.target.value)} error={form.errors.stock_quantity} />}
                        <Input label="Batas stok menipis" type="number" step="0.001" min={0} value={form.data.low_stock_threshold} onChange={(e) => form.setData('low_stock_threshold', e.target.value)} error={form.errors.low_stock_threshold} />
                        <Input label="Harga per satuan (Rp)" type="number" step="0.01" min={0} value={form.data.cost_per_unit} onChange={(e) => form.setData('cost_per_unit', e.target.value)} error={form.errors.cost_per_unit} />
                    </div>
                    <button type="submit" hidden />
                </form>
            </Modal>

            <Modal
                isOpen={!!adjustTarget}
                onClose={() => setAdjustTarget(null)}
                title={adjustTarget ? `Mutasi stok: ${adjustTarget.name}` : 'Mutasi stok'}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setAdjustTarget(null)}>
                            Batal
                        </Button>
                        <Button onClick={submitAdjust} isLoading={adjustForm.processing}>
                            Simpan mutasi
                        </Button>
                    </>
                }
            >
                <form onSubmit={submitAdjust} className="space-y-4">
                    <Segmented
                        value={adjustForm.data.type}
                        onChange={(v) => adjustForm.setData('type', v)}
                        options={[
                            { value: 'in', label: 'Masuk' },
                            { value: 'waste', label: 'Waste' },
                            { value: 'out', label: 'Keluar' },
                            { value: 'adjustment', label: 'Koreksi +' },
                        ]}
                    />
                    <Input
                        label={`Jumlah (${adjustTarget?.unit ?? 'unit'})`}
                        type="number"
                        step="0.001"
                        min="0.001"
                        value={adjustForm.data.quantity}
                        onChange={(e) => adjustForm.setData('quantity', e.target.value)}
                        error={adjustForm.errors.quantity}
                        autoFocus
                    />
                    {adjustForm.data.type === 'in' && (
                        <Input
                            label="Harga beli per satuan (opsional)"
                            type="number"
                            step="0.01"
                            min={0}
                            value={adjustForm.data.unit_cost}
                            onChange={(e) => adjustForm.setData('unit_cost', e.target.value)}
                            error={adjustForm.errors.unit_cost}
                        />
                    )}
                    <Textarea label="Catatan" rows={2} value={adjustForm.data.notes} onChange={(e) => adjustForm.setData('notes', e.target.value)} error={adjustForm.errors.notes} placeholder="mis. Belanja supplier / tumpah / kadaluarsa" />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
