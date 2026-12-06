import React, { useMemo, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, CardBody, Drawer, FilterChips, Input, Modal, PageHeader, SearchInput, Select, Stagger, StatCard, Table, Textarea, cn, useConfirm } from '@/Components/ui';
import { AlertTriangle, CheckCircle2, CircleDollarSign, ClipboardList, Clock, FileText, PackageCheck, Phone, Plus, Send, Trash2, Truck, XCircle, Zap } from 'lucide-react';
import { formatCurrency, formatDate, formatNumber } from '@/lib/format';

interface POLine {
    id: number;
    product_name: string;
    unit: string | null;
    quantity: number;
    received_quantity: number;
    unit_price: number;
    subtotal: number;
}

interface PurchaseOrder {
    id: number;
    po_number: string;
    supplier_id: number;
    supplier_name: string;
    supplier_phone?: string | null;
    created_by?: string | null;
    status: string;
    total: number;
    items_count: number;
    order_date: string;
    expected_date: string;
    received_date?: string | null;
    is_overdue: boolean;
    notes?: string | null;
    items: POLine[];
}

interface ProductOption {
    id: number;
    name: string;
    sku: string | null;
    unit: string;
    cost_price: number | string | null;
}

interface LowStock {
    id: number;
    name: string;
    unit: string;
    stock_quantity: number;
    suggested_quantity: number;
    cost_price: number;
}

interface PurchaseOrdersIndexProps {
    purchaseOrders: PurchaseOrder[];
    suppliers: Array<{ id: number; name: string }>;
    products: ProductOption[];
    lowStock: LowStock[];
    stats: { pending: number; ordered: number; received: number; overdue: number; total_value: number; open_value: number };
}

interface DraftLine {
    product_id: number | '';
    quantity: number;
    unit_price: number;
}

const statusMeta: Record<string, { label: string; variant: 'warning' | 'info' | 'success' | 'danger' | 'neutral' }> = {
    pending: { label: 'Draft', variant: 'warning' },
    ordered: { label: 'Dipesan', variant: 'info' },
    partial: { label: 'Sebagian', variant: 'info' },
    received: { label: 'Diterima', variant: 'success' },
    cancelled: { label: 'Dibatalkan', variant: 'danger' },
};

const tomorrow = () => new Date(Date.now() + 86_400_000).toISOString().slice(0, 10);
const blankLine = (): DraftLine => ({ product_id: '', quantity: 1, unit_price: 0 });

export default function PurchaseOrdersIndex({ purchaseOrders, suppliers, products, lowStock, stats }: PurchaseOrdersIndexProps) {
    const confirm = useConfirm();
    const [filter, setFilter] = useState('');
    const [search, setSearch] = useState('');
    const [createOpen, setCreateOpen] = useState(false);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [partialQtys, setPartialQtys] = useState<Record<number, number>>({});
    const selected = purchaseOrders.find((p) => p.id === selectedId) ?? null;

    const form = useForm({ supplier_id: '', expected_date: tomorrow(), notes: '', items: [blankLine()] as DraftLine[] });
    const total = form.data.items.reduce((s, l) => s + (Number(l.quantity) || 0) * (Number(l.unit_price) || 0), 0);

    const visible = useMemo(() => {
        const q = search.trim().toLowerCase();
        return purchaseOrders.filter((po) => {
            if (filter === 'open' && !['pending', 'ordered', 'partial'].includes(po.status)) return false;
            if (filter === 'overdue' && !po.is_overdue) return false;
            if (filter && !['open', 'overdue'].includes(filter) && po.status !== filter) return false;
            return !q || po.po_number.toLowerCase().includes(q) || po.supplier_name.toLowerCase().includes(q);
        });
    }, [purchaseOrders, filter, search]);

    const openCreate = (preset?: DraftLine[]) => {
        form.reset();
        form.clearErrors();
        form.setData({ supplier_id: '', expected_date: tomorrow(), notes: '', items: preset && preset.length ? preset : [blankLine()] });
        setCreateOpen(true);
    };

    const fillFromLowStock = () =>
        form.setData(
            'items',
            lowStock.map((p) => ({ product_id: p.id, quantity: p.suggested_quantity, unit_price: Math.round(p.cost_price) }))
        );

    const setLine = (index: number, patch: Partial<DraftLine>) =>
        form.setData(
            'items',
            form.data.items.map((l, i) => (i === index ? { ...l, ...patch } : l))
        );

    const pickProduct = (index: number, id: string) => {
        const product = products.find((p) => p.id === Number(id));
        setLine(index, { product_id: id === '' ? '' : Number(id), unit_price: product ? Math.round(Number(product.cost_price ?? 0)) : 0 });
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, items: d.items.filter((l) => l.product_id !== '') }));
        form.post('/purchase-orders', {
            preserveScroll: true,
            onSuccess: () => setCreateOpen(false),
        });
    };

    const setStatus = (po: PurchaseOrder, status: string) => router.post(`/purchase-orders/${po.id}/status`, { status }, { preserveScroll: true });

    const receive = async (po: PurchaseOrder) => {
        const hasPartial = po.items.some((item) => partialQtys[item.id] !== undefined);
        if (hasPartial) {
            const payload = po.items.map((item) => ({
                id: item.id,
                quantity: Math.max(0, partialQtys[item.id] ?? 0),
            }));
            const totalNow = payload.reduce((s, x) => s + x.quantity, 0);
            if (totalNow <= 0) return;
            const ok = await confirm({
                title: `Terima ${totalNow} unit pada ${po.po_number}?`,
                message: 'Stok produk dan harga modal rata-rata akan diperbarui sesuai jumlah diterima sekarang.',
                confirmText: 'Ya, terima sekarang',
                variant: 'primary',
            });
            if (ok) {
                router.post(`/purchase-orders/${po.id}/receive`, { items: payload }, { preserveScroll: true, onSuccess: () => setPartialQtys({}) });
            }
            return;
        }
        const ok = await confirm({
            title: `Terima penuh ${po.po_number}?`,
            message: `Seluruh sisa item akan masuk ke stok dan harga modal rata-rata produk diperbarui. Tindakan ini tidak bisa dibatalkan.`,
            confirmText: 'Ya, terima penuh',
            variant: 'primary',
        });
        if (ok) router.post(`/purchase-orders/${po.id}/receive`, {}, { preserveScroll: true });
    };

    const cancel = async (po: PurchaseOrder) => {
        const ok = await confirm({ title: `Batalkan ${po.po_number}?`, message: 'PO yang dibatalkan tidak bisa diterima lagi.', confirmText: 'Ya, batalkan' });
        if (ok) setStatus(po, 'cancelled');
    };

    const columns = [
        {
            key: 'po',
            header: 'No. PO',
            render: (po: PurchaseOrder) => (
                <div className="flex items-center gap-3">
                    <div className="icon-tile icon-tile-primary" style={{ width: 40, height: 40 }}>
                        <FileText size={18} />
                    </div>
                    <div>
                        <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                            {po.po_number}
                        </p>
                        <p className="text-xs text-muted">{po.supplier_name}</p>
                    </div>
                </div>
            ),
        },
        { key: 'items', header: 'Item', render: (po: PurchaseOrder) => <span className="tabular-nums">{po.items_count}</span> },
        { key: 'total', header: 'Total', render: (po: PurchaseOrder) => <span className="font-bold tabular-nums">{formatCurrency(po.total)}</span> },
        {
            key: 'status',
            header: 'Status',
            render: (po: PurchaseOrder) => {
                const meta = statusMeta[po.status] ?? { label: po.status, variant: 'neutral' as const };
                return (
                    <div className="flex flex-wrap gap-1">
                        <Badge variant={meta.variant} dot>
                            {meta.label}
                        </Badge>
                        {po.is_overdue && <Badge variant="danger">Terlambat</Badge>}
                    </div>
                );
            },
        },
        {
            key: 'dates',
            header: 'Tanggal',
            render: (po: PurchaseOrder) => (
                <div className="text-sm">
                    <p>{formatDate(po.order_date, { day: 'numeric', month: 'short' })}</p>
                    <p className="text-xs text-muted">{po.received_date ? `diterima ${formatDate(po.received_date, { day: 'numeric', month: 'short' })}` : `target ${formatDate(po.expected_date, { day: 'numeric', month: 'short' })}`}</p>
                </div>
            ),
        },
    ];

    const timeline = (po: PurchaseOrder) => {
        const cancelled = po.status === 'cancelled';
        const orderedDone = ['ordered', 'partial', 'received'].includes(po.status);
        return [
            { label: 'Dibuat', time: po.order_date, state: 'done' },
            { label: cancelled ? 'Dibatalkan' : 'Dipesan ke supplier', time: null, state: cancelled ? 'failed' : orderedDone ? 'done' : po.status === 'pending' ? 'current' : 'todo' },
            ...(cancelled ? [] : [{ label: 'Barang diterima', time: po.received_date ?? null, state: po.status === 'received' ? 'done' : orderedDone ? 'current' : 'todo' }]),
        ];
    };

    return (
        <AuthenticatedLayout
            title="Purchase order"
            header={
                <PageHeader
                    icon={<ClipboardList size={24} />}
                    title="Purchase order"
                    subtitle="Pesan barang ke supplier dan terima ke stok"
                    actions={
                        <Button leftIcon={<Plus size={18} />} onClick={() => openCreate()}>
                            Buat PO
                        </Button>
                    }
                />
            }
        >
            <Head title="Purchase order" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Draft" count={stats.pending} icon={<Clock size={22} />} iconColor="warning" />
                <StatCard label="Dipesan" count={stats.ordered} icon={<Truck size={22} />} iconColor="primary" hint={stats.overdue > 0 ? `${stats.overdue} terlambat` : 'menunggu barang'} />
                <StatCard label="Diterima" count={stats.received} icon={<PackageCheck size={22} />} iconColor="success" />
                <StatCard label="Nilai berjalan" count={stats.open_value} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="primary" hint={`total semua ${formatCurrency(stats.total_value)}`} />
            </Stagger>

            {lowStock.length > 0 && (
                <div className="restock-banner anim-fade-up">
                    <AlertTriangle size={20} />
                    <div>
                        <strong>{lowStock.length} produk perlu restock</strong>
                        <span>{lowStock.slice(0, 4).map((p) => p.name).join(', ')}{lowStock.length > 4 ? ' …' : ''}</span>
                    </div>
                    <Button size="sm" variant="secondary" leftIcon={<Zap size={15} />} onClick={() => openCreate(lowStock.map((p) => ({ product_id: p.id, quantity: p.suggested_quantity, unit_price: Math.round(p.cost_price) })))}>
                        Buat PO otomatis
                    </Button>
                </div>
            )}

            <Card className="mb-6">
                <CardBody>
                    <div className="flex items-center justify-between gap-4 flex-wrap">
                        <div style={{ flex: '1 1 260px', maxWidth: 420 }}>
                            <SearchInput placeholder="Cari no. PO atau supplier…" value={search} onChange={(e) => setSearch(e.target.value)} onClear={() => setSearch('')} />
                        </div>
                        <FilterChips
                            value={filter}
                            onChange={setFilter}
                            options={[
                                { value: '', label: 'Semua', count: purchaseOrders.length },
                                { value: 'open', label: 'Berjalan', count: stats.pending + stats.ordered },
                                { value: 'overdue', label: 'Terlambat', count: stats.overdue },
                                { value: 'received', label: 'Diterima', count: stats.received },
                                { value: 'cancelled', label: 'Batal' },
                            ]}
                        />
                    </div>
                </CardBody>
            </Card>

            <Table
                columns={columns}
                data={visible}
                keyExtractor={(po) => po.id}
                onRowClick={(po) => {
                    const init: Record<number, number> = {};
                    po.items.forEach((i) => {
                        init[i.id] = Math.max(0, i.quantity - (i.received_quantity ?? 0));
                    });
                    setPartialQtys(init);
                    setSelectedId(po.id);
                }}
                emptyMessage={purchaseOrders.length === 0 ? 'Belum ada purchase order' : 'Tidak ada PO yang cocok'}
                emptyDescription="Buat PO untuk memesan stok ke supplier."
                emptyIcon={<ClipboardList size={30} />}
            />

            {/* ---------- Detail drawer ---------- */}
            <Drawer
                isOpen={!!selected}
                onClose={() => setSelectedId(null)}
                title={selected?.po_number}
                width={520}
                footer={
                    selected && ['pending', 'ordered', 'partial'].includes(selected.status) ? (
                        <>
                            <Button variant="ghost" leftIcon={<XCircle size={16} />} onClick={() => cancel(selected)}>
                                Batalkan
                            </Button>
                            {selected.status === 'pending' && (
                                <Button variant="secondary" leftIcon={<Send size={16} />} onClick={() => setStatus(selected, 'ordered')}>
                                    Tandai dipesan
                                </Button>
                            )}
                            <Button leftIcon={<PackageCheck size={16} />} onClick={() => receive(selected)}>
                                Terima barang
                            </Button>
                        </>
                    ) : undefined
                }
            >
                {selected && (
                    <div className="po-detail">
                        <div className="po-head">
                            <div>
                                <small>Supplier</small>
                                <strong>{selected.supplier_name}</strong>
                                {selected.supplier_phone && (
                                    <a href={`tel:${selected.supplier_phone}`}>
                                        <Phone size={12} /> {selected.supplier_phone}
                                    </a>
                                )}
                            </div>
                            <div style={{ textAlign: 'right' }}>
                                <Badge variant={(statusMeta[selected.status] ?? { variant: 'neutral' }).variant} dot>
                                    {(statusMeta[selected.status] ?? { label: selected.status }).label}
                                </Badge>
                                {selected.is_overdue && (
                                    <div style={{ marginTop: 6 }}>
                                        <Badge variant="danger">Terlambat</Badge>
                                    </div>
                                )}
                            </div>
                        </div>

                        <ol className="po-steps">
                            {timeline(selected).map((s) => (
                                <li key={s.label} className={cn('po-step', `is-${s.state}`)}>
                                    <span className="po-dot">{s.state === 'done' ? <CheckCircle2 size={14} /> : s.state === 'failed' ? <XCircle size={14} /> : <i />}</span>
                                    <div>
                                        <strong>{s.label}</strong>
                                        {s.time && <small>{formatDate(s.time, { day: 'numeric', month: 'short', year: 'numeric' })}</small>}
                                    </div>
                                </li>
                            ))}
                        </ol>

                        <dl className="order-dl" style={{ marginTop: 18 }}>
                            <div>
                                <dt>Tanggal order</dt>
                                <dd>{formatDate(selected.order_date, { day: 'numeric', month: 'long', year: 'numeric' })}</dd>
                            </div>
                            <div>
                                <dt>Target tiba</dt>
                                <dd style={selected.is_overdue ? { color: 'var(--color-danger-500)' } : undefined}>{formatDate(selected.expected_date, { day: 'numeric', month: 'long', year: 'numeric' })}</dd>
                            </div>
                            {selected.created_by && (
                                <div>
                                    <dt>Dibuat oleh</dt>
                                    <dd>{selected.created_by}</dd>
                                </div>
                            )}
                        </dl>

                        <h4 className="po-section">Item ({selected.items.length})</h4>
                        <ul className="po-lines">
                            {selected.items.map((l) => {
                                const remaining = Math.max(0, l.quantity - (l.received_quantity ?? 0));
                                const canPartial = ['pending', 'ordered', 'partial'].includes(selected.status) && remaining > 0;
                                return (
                                    <li key={l.id}>
                                        <div className="flex-1 min-w-0">
                                            <strong>{l.product_name}</strong>
                                            <small>
                                                {formatNumber(l.quantity)} {l.unit ?? ''} × {formatCurrency(l.unit_price)}
                                                {l.received_quantity > 0 ? ` • diterima ${formatNumber(l.received_quantity)}/${formatNumber(l.quantity)}` : ''}
                                            </small>
                                        </div>
                                        {canPartial && (
                                            <div style={{ width: 92 }}>
                                                <Input
                                                    aria-label={`Terima ${l.product_name}`}
                                                    type="number"
                                                    min={0}
                                                    max={remaining}
                                                    value={partialQtys[l.id] ?? remaining}
                                                    onChange={(e) =>
                                                        setPartialQtys((prev) => ({
                                                            ...prev,
                                                            [l.id]: Math.min(remaining, Math.max(0, parseInt(e.target.value) || 0)),
                                                        }))
                                                    }
                                                />
                                            </div>
                                        )}
                                        <span>{formatCurrency(l.subtotal)}</span>
                                    </li>
                                );
                            })}
                        </ul>
                        <div className="po-total">
                            <span>Total</span>
                            <strong>{formatCurrency(selected.total)}</strong>
                        </div>

                        {selected.notes && <p className="recon-note">“{selected.notes}”</p>}
                    </div>
                )}
            </Drawer>

            {/* ---------- Create modal ---------- */}
            <Modal
                isOpen={createOpen}
                onClose={() => setCreateOpen(false)}
                title="Buat purchase order"
                size="xl"
                footer={
                    <>
                        <div className="po-footer-total">
                            Total <strong>{formatCurrency(total)}</strong>
                        </div>
                        <Button variant="secondary" onClick={() => setCreateOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing} disabled={total <= 0 || !form.data.supplier_id}>
                            Simpan PO
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit}>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Select label="Supplier" value={form.data.supplier_id} onChange={(e) => form.setData('supplier_id', e.target.value)} error={form.errors.supplier_id} placeholder="Pilih supplier" options={suppliers.map((s) => ({ value: s.id, label: s.name }))} />
                        <Input label="Target tiba" type="date" min={new Date().toISOString().slice(0, 10)} value={form.data.expected_date} onChange={(e) => form.setData('expected_date', e.target.value)} error={form.errors.expected_date} />
                    </div>

                    <div className="po-lines-editor">
                        <div className="po-lines-head">
                            <strong>Barang yang dipesan</strong>
                            {lowStock.length > 0 && (
                                <Button type="button" size="sm" variant="ghost" leftIcon={<Zap size={15} />} onClick={fillFromLowStock}>
                                    Isi dari stok menipis
                                </Button>
                            )}
                        </div>
                        {form.data.items.map((line, i) => {
                            const err = (form.errors as Record<string, string>)[`items.${i}.product_id`] || (form.errors as Record<string, string>)[`items.${i}.quantity`] || (form.errors as Record<string, string>)[`items.${i}.unit_price`];
                            return (
                                <div key={i} className="po-line">
                                    <Select
                                        aria-label="Produk"
                                        value={line.product_id === '' ? '' : String(line.product_id)}
                                        onChange={(e) => pickProduct(i, e.target.value)}
                                        placeholder="Pilih produk"
                                        options={products.map((p) => ({ value: p.id, label: `${p.name}${p.sku ? ` (${p.sku})` : ''}` }))}
                                    />
                                    <Input aria-label="Jumlah" type="number" min={1} value={line.quantity} onChange={(e) => setLine(i, { quantity: Math.max(1, parseInt(e.target.value) || 1) })} rightAddon={<span className="text-xs">{products.find((p) => p.id === line.product_id)?.unit ?? 'unit'}</span>} />
                                    <Input aria-label="Harga satuan" type="number" min={0} value={line.unit_price} onChange={(e) => setLine(i, { unit_price: Math.max(0, Number(e.target.value) || 0) })} leftAddon={<span className="text-xs">Rp</span>} />
                                    <span className="po-line-sub">{formatCurrency((Number(line.quantity) || 0) * (Number(line.unit_price) || 0))}</span>
                                    <button type="button" className="icon-btn" aria-label="Hapus baris" disabled={form.data.items.length <= 1} onClick={() => form.setData('items', form.data.items.filter((_, idx) => idx !== i))} style={{ width: 36, height: 36 }}>
                                        <Trash2 size={15} />
                                    </button>
                                    {err && <p className="form-error" style={{ gridColumn: '1 / -1' }}>{err}</p>}
                                </div>
                            );
                        })}
                        {form.errors.items && <p className="form-error">{form.errors.items}</p>}
                        <Button type="button" variant="ghost" size="sm" leftIcon={<Plus size={16} />} onClick={() => form.setData('items', [...form.data.items, blankLine()])}>
                            Tambah baris
                        </Button>
                    </div>

                    <Textarea label="Catatan" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={form.errors.notes} placeholder="Instruksi pengiriman, syarat pembayaran, dll." />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
