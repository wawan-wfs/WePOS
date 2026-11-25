import React, { useMemo, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Avatar, Badge, Button, Card, CardBody, CardHeader, CardTitle, EmptyState, FilterChips, Input, Modal, PageHeader, SearchInput, Segmented, Stagger, StatCard, Table, Textarea, cn } from '@/Components/ui';
import { AlertTriangle, ArrowDownCircle, ArrowUpCircle, Boxes, ClipboardCheck, Download, PackageX, SlidersHorizontal, Truck, Wallet } from 'lucide-react';
import { formatCurrency, formatNumber, timeAgo } from '@/lib/format';

type Status = 'ok' | 'low' | 'out';

interface InventoryProduct {
    id: number;
    name: string;
    sku: string | null;
    category: string | null;
    stock_quantity: number;
    stock_mode: 'product' | 'variant';
    low_stock_threshold: number;
    unit: string;
    cost_price: number|null;
    price: number;
    status: Status;
    sold_7d: number;
    days_left: number | null;
}

interface Movement {
    id: number;
    product_name: string | null;
    unit: string | null;
    type: string;
    quantity: number;
    notes: string | null;
    user_name: string | null;
    created_at: string;
}

interface InventoryIndexProps {
    products: InventoryProduct[];
    stats: { total_products: number; low_stock: number; out_of_stock: number; total_value: number; retail_value: number };
    week: { incoming: number; outgoing: number };
    recentMovements: Movement[];
}

const movementMeta: Record<string, { label: string; variant: 'success' | 'danger' | 'warning' | 'info' | 'neutral' }> = {
    in: { label: 'Masuk', variant: 'success' },
    out: { label: 'Keluar', variant: 'danger' },
    sale: { label: 'Penjualan', variant: 'info' },
    refund: { label: 'Refund', variant: 'success' },
    adjustment: { label: 'Koreksi', variant: 'warning' },
    opname: { label: 'Opname', variant: 'warning' },
    purchase: { label: 'Pembelian', variant: 'success' },
};

function StockBar({ p }: { p: InventoryProduct }) {
    const cap = Math.max(p.low_stock_threshold * 3, p.stock_quantity, 1);
    const pct = Math.min(100, (Math.max(p.stock_quantity, 0) / cap) * 100);
    return (
        <div className="stock-cell">
            <div className="stock-cell-head">
                <strong className={cn(p.status === 'out' && 'is-out', p.status === 'low' && 'is-low')}>{formatNumber(p.stock_quantity)}</strong>
                <span>{p.unit}</span>
            </div>
            <div className="stock-gauge sm" aria-hidden="true">
                <i className={p.status !== 'ok' ? 'is-low' : undefined} style={{ width: `${Math.max(pct, p.stock_quantity > 0 ? 4 : 0)}%` }} />
            </div>
        </div>
    );
}

export default function InventoryIndex({ products, stats, week, recentMovements }: InventoryIndexProps) {
    const [filter, setFilter] = useState<'' | Status>('');
    const [search, setSearch] = useState('');
    const [target, setTarget] = useState<InventoryProduct | null>(null);
    const form = useForm({ type: 'in', quantity: '', notes: '' });

    const visible = useMemo(() => {
        const q = search.trim().toLowerCase();
        return products.filter((p) => (!filter || p.status === filter) && (!q || p.name.toLowerCase().includes(q) || (p.sku ?? '').toLowerCase().includes(q)));
    }, [products, filter, search]);

    const openAdjust = (p: InventoryProduct, type: 'in' | 'out' | 'adjustment' = 'in') => {
        if(p.stock_mode==='variant'){window.location.assign('/inventory/variants?product_id='+p.id);return;}
        form.reset();
        form.clearErrors();
        form.setData('type', type);
        setTarget(p);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!target) return;
        form.post(`/products/${target.id}/adjust-stock`, {
            preserveScroll: true,
            onSuccess: () => setTarget(null),
        });
    };

    const columns = [
        {
            key: 'name',
            header: 'Produk',
            render: (p: InventoryProduct) => (
                <div className="flex items-center gap-3">
                    <Avatar fallback={p.name} />
                    <div className="min-w-0">
                        <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                            {p.name}
                        </p>
                        <p className="text-xs text-muted">{[p.category, p.sku].filter(Boolean).join(' • ') || '—'}</p>
                    </div>
                </div>
            ),
        },
        { key: 'stock', header: 'Stok', render: (p: InventoryProduct) => <div><StockBar p={p}/>{p.stock_mode==='variant'&&<Link className="text-xs underline" href={'/inventory/variants?product_id='+p.id}>Alokasi varian</Link>}</div> },
        {
            key: 'status',
            header: 'Status',
            render: (p: InventoryProduct) =>
                p.status === 'out' ? (
                    <Badge variant="danger" dot>
                        Habis
                    </Badge>
                ) : p.status === 'low' ? (
                    <Badge variant="warning" dot>
                        Menipis (≤ {p.low_stock_threshold})
                    </Badge>
                ) : (
                    <Badge variant="success" dot>
                        Aman
                    </Badge>
                ),
        },
        {
            key: 'cover',
            header: 'Perkiraan cukup',
            render: (p: InventoryProduct) =>
                p.days_left === null ? (
                    <span className="text-xs text-muted">Belum ada penjualan 7 hari</span>
                ) : (
                    <div>
                        <p className={cn('font-semibold tabular-nums', p.days_left <= 2 && 'text-danger-500')} style={p.days_left <= 2 ? { color: 'var(--color-danger-500)' } : undefined}>
                            {p.days_left < 1 ? '< 1 hari' : `${Math.floor(p.days_left)} hari`}
                        </p>
                        <p className="text-xs text-muted">terjual {p.sold_7d} / 7 hari</p>
                    </div>
                ),
        },
        {
            key: 'value',
            header: 'Nilai (modal)',
            className: 'text-right',
            render: (p: InventoryProduct) => <span className="tabular-nums text-sm">{p.stock_mode==='variant'?'Lihat alokasi':p.cost_price!==null&&p.cost_price>0?formatCurrency(Math.max(p.stock_quantity, 0) * p.cost_price):'—'}</span>,
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (p: InventoryProduct) => (
                <Button
                    variant="secondary"
                    size="sm"
                    leftIcon={<SlidersHorizontal size={14} />}
                    onClick={(e) => {
                        e.stopPropagation();
                        openAdjust(p, p.status === 'ok' ? 'adjustment' : 'in');
                    }}
                >
                    Atur
                </Button>
            ),
        },
    ];

    const movementColumns = [
        {
            key: 'what',
            header: 'Produk',
            render: (m: Movement) => (
                <div>
                    <p className="font-medium text-sm" style={{ color: 'var(--text-primary)' }}>
                        {m.product_name ?? '—'}
                    </p>
                    <p className="text-xs text-muted">{m.notes || m.user_name || '—'}</p>
                </div>
            ),
        },
        { key: 'type', header: 'Tipe', render: (m: Movement) => <Badge variant={(movementMeta[m.type] ?? { variant: 'neutral' }).variant}>{(movementMeta[m.type] ?? { label: m.type }).label}</Badge> },
        {
            key: 'qty',
            header: 'Jumlah',
            className: 'text-right',
            render: (m: Movement) => (
                <span className="font-bold tabular-nums" style={{ color: m.quantity >= 0 ? 'var(--color-success-500)' : 'var(--color-danger-500)' }}>
                    {m.quantity > 0 ? '+' : ''}
                    {formatNumber(m.quantity)}
                </span>
            ),
        },
        { key: 'time', header: 'Waktu', render: (m: Movement) => <span className="text-xs text-muted">{timeAgo(m.created_at)}</span> },
    ];

    return (
        <AuthenticatedLayout
            title="Stok"
            header={
                <PageHeader
                    icon={<Boxes size={24} />}
                    title="Stok"
                    subtitle="Level persediaan, perkiraan sisa hari, dan pergerakan terbaru"
                    actions={
                        <>
                            <a href="/export/inventory">
                                <Button variant="secondary" leftIcon={<Download size={18} />}>
                                    Ekspor CSV
                                </Button>
                            </a>
                            <Link href="/stock-opname">
                                <Button leftIcon={<ClipboardCheck size={18} />}>Stock opname</Button>
                            </Link>
                        </>
                    }
                />
            }
        >
            <Head title="Stok" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Produk dilacak" count={stats.total_products} icon={<Boxes size={22} />} iconColor="primary" hint={`+${formatNumber(week.incoming)} / −${formatNumber(week.outgoing)} unit minggu ini`} />
                <StatCard label="Stok menipis" count={stats.low_stock} icon={<AlertTriangle size={22} />} iconColor="warning" hint="di bawah batas minimum" />
                <StatCard label="Stok habis" count={stats.out_of_stock} icon={<PackageX size={22} />} iconColor="danger" hint="tidak bisa dijual" />
                <StatCard label="Nilai stok biasa" count={stats.total_value} format={formatCurrency} icon={<Wallet size={22} />} iconColor="success" hint={`Potensi jual stok biasa ${formatCurrency(stats.retail_value)}; varian terpisah`} />
            </Stagger>

            {(stats.low_stock > 0 || stats.out_of_stock > 0) && (
                <div className="restock-banner anim-fade-up">
                    <Truck size={20} />
                    <div>
                        <strong>
                            {stats.out_of_stock + stats.low_stock} produk perlu restock
                        </strong>
                        <span>{products.filter((p) => p.status !== 'ok').slice(0, 4).map((p) => p.name).join(', ')}{stats.out_of_stock + stats.low_stock > 4 ? ' …' : ''}</span>
                    </div>
                    <Link href="/purchase-orders">
                        <Button size="sm" variant="secondary">
                            Buat PO
                        </Button>
                    </Link>
                </div>
            )}

            <Card className="mb-6">
                <CardBody>
                    <div className="flex items-center justify-between gap-4 flex-wrap">
                        <div style={{ flex: '1 1 260px', maxWidth: 420 }}>
                            <SearchInput placeholder="Cari produk atau SKU…" value={search} onChange={(e) => setSearch(e.target.value)} onClear={() => setSearch('')} />
                        </div>
                        <FilterChips
                            value={filter}
                            onChange={(v) => setFilter(v as '' | Status)}
                            options={[
                                { value: '', label: 'Semua', count: products.length },
                                { value: 'out', label: 'Habis', count: stats.out_of_stock },
                                { value: 'low', label: 'Menipis', count: stats.low_stock },
                                { value: 'ok', label: 'Aman', count: stats.total_products - stats.low_stock - stats.out_of_stock },
                            ]}
                        />
                    </div>
                </CardBody>
            </Card>

            <Table
                columns={columns}
                data={visible}
                keyExtractor={(p) => p.id}
                emptyMessage={products.length === 0 ? 'Belum ada produk dengan pelacakan stok' : 'Tidak ada produk yang cocok'}
                emptyDescription="Aktifkan “Lacak stok” pada produk agar muncul di sini."
                emptyIcon={<Boxes size={30} />}
            />

            <Card className="mt-6">
                <CardHeader>
                    <CardTitle>Pergerakan terbaru</CardTitle>
                    <span className="text-sm text-muted">12 terakhir</span>
                </CardHeader>
                <CardBody className="p-0">
                    {recentMovements.length === 0 ? (
                        <EmptyState icon={<Boxes size={28} />} title="Belum ada pergerakan stok" description="Penjualan, pembelian, dan penyesuaian akan tercatat di sini." />
                    ) : (
                        <Table columns={movementColumns} data={recentMovements} keyExtractor={(m) => m.id} />
                    )}
                </CardBody>
            </Card>

            <Modal
                isOpen={!!target}
                onClose={() => setTarget(null)}
                title="Atur stok"
                description={target ? `${target.name} • sekarang ${formatNumber(target.stock_quantity)} ${target.unit}` : undefined}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setTarget(null)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing}>
                            Simpan
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit}>
                    <Segmented
                        value={form.data.type as 'in' | 'out' | 'adjustment'}
                        onChange={(v) => form.setData('type', v)}
                        options={[
                            { value: 'in', label: 'Masuk', icon: <ArrowUpCircle size={15} /> },
                            { value: 'out', label: 'Keluar', icon: <ArrowDownCircle size={15} /> },
                            { value: 'adjustment', label: 'Koreksi', icon: <SlidersHorizontal size={15} /> },
                        ]}
                    />
                    <div style={{ height: 16 }} />
                    <Input label={form.data.type === 'adjustment' ? 'Selisih (boleh negatif)' : 'Jumlah'} type="number" min={form.data.type === 'adjustment' ? undefined : 1} value={form.data.quantity} onChange={(e) => form.setData('quantity', e.target.value)} error={form.errors.quantity} autoFocus />
                    <Textarea label="Catatan" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={form.errors.notes} placeholder="mis. Datang dari supplier / rusak / selisih hitung" />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
