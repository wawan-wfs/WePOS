import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, CardBody, CardHeader, CardTitle, EmptyState, FilterChips, PageHeader, Progress, SearchInput, Stagger, StatCard, Table, cn, useConfirm } from '@/Components/ui';
import { ArrowLeft, CheckCheck, ClipboardCheck, History, Minus, Plus, RotateCcw, Save, Scale } from 'lucide-react';
import { formatCurrency, formatNumber, timeAgo } from '@/lib/format';

interface OpnameProduct {
    id: number;
    name: string;
    sku: string | null;
    stock_quantity: number;
    unit: string;
    cost_price: number | string | null;
}

interface HistoryItem {
    id: number;
    product_name: string | null;
    unit: string | null;
    type: string;
    quantity: number;
    notes: string | null;
    user_name: string | null;
    created_at: string;
}

interface StockOpnameIndexProps {
    products: OpnameProduct[];
    history: HistoryItem[];
}

export default function StockOpnameIndex({ products, history }: StockOpnameIndexProps) {
    const confirm = useConfirm();
    const [search, setSearch] = useState('');
    const [view, setView] = useState<'all' | 'counted' | 'diff'>('all');
    const [counts, setCounts] = useState<Record<number, number>>({});
    const [saving, setSaving] = useState(false);

    const diffOf = (p: OpnameProduct) => (counts[p.id] === undefined ? 0 : counts[p.id] - p.stock_quantity);
    const countedIds = Object.keys(counts).map(Number);
    const counted = products.filter((p) => counts[p.id] !== undefined);
    const withDiff = counted.filter((p) => diffOf(p) !== 0);
    const shortage = withDiff.filter((p) => diffOf(p) < 0).reduce((s, p) => s + Math.abs(diffOf(p)) * Number(p.cost_price ?? 0), 0);
    const surplus = withDiff.filter((p) => diffOf(p) > 0).reduce((s, p) => s + diffOf(p) * Number(p.cost_price ?? 0), 0);

    const visible = useMemo(() => {
        const q = search.trim().toLowerCase();
        return products.filter((p) => {
            if (q && !p.name.toLowerCase().includes(q) && !(p.sku ?? '').toLowerCase().includes(q)) return false;
            if (view === 'counted') return counts[p.id] !== undefined;
            if (view === 'diff') return counts[p.id] !== undefined && counts[p.id] !== p.stock_quantity;
            return true;
        });
    }, [products, search, view, counts]);

    const setCount = (p: OpnameProduct, value: number | null) =>
        setCounts((prev) => {
            const next = { ...prev };
            if (value === null || Number.isNaN(value)) delete next[p.id];
            else next[p.id] = Math.max(0, Math.floor(value));
            return next;
        });

    const step = (p: OpnameProduct, delta: number) => setCount(p, (counts[p.id] ?? p.stock_quantity) + delta);

    const matchAllVisible = () =>
        setCounts((prev) => {
            const next = { ...prev };
            visible.forEach((p) => {
                if (next[p.id] === undefined) next[p.id] = p.stock_quantity;
            });
            return next;
        });

    const save = async () => {
        if (countedIds.length === 0) return;
        const ok = await confirm({
            title: 'Simpan stock opname?',
            message: withDiff.length
                ? `${counted.length} produk dihitung, ${withDiff.length} punya selisih. Stok sistem akan disesuaikan dengan hasil hitung.`
                : `${counted.length} produk dihitung dan semuanya sesuai dengan stok sistem.`,
            confirmText: 'Ya, simpan',
            variant: 'primary',
        });
        if (!ok) return;

        setSaving(true);
        router.post(
            '/stock-opname',
            {
                items: counted.map((p) => ({ product_id: p.id, actual_quantity: counts[p.id], expected_stock: p.stock_quantity })),
                notes: `Stock Opname ${new Date().toLocaleDateString('id-ID')}`,
            },
            {
                preserveScroll: true,
                onSuccess: () => setCounts({}),
                onFinish: () => setSaving(false),
            }
        );
    };

    const columns = [
        {
            key: 'product',
            header: 'Produk',
            render: (p: OpnameProduct) => (
                <div className="min-w-0">
                    <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                        {p.name}
                    </p>
                    {p.sku && <p className="text-xs text-muted">{p.sku}</p>}
                </div>
            ),
        },
        {
            key: 'system',
            header: 'Stok sistem',
            render: (p: OpnameProduct) => (
                <span className="tabular-nums">
                    {formatNumber(p.stock_quantity)} <span className="text-muted text-xs">{p.unit}</span>
                </span>
            ),
        },
        {
            key: 'actual',
            header: 'Hasil hitung',
            render: (p: OpnameProduct) => (
                <div className="stepper" onClick={(e) => e.stopPropagation()}>
                    <button type="button" aria-label="Kurangi" onClick={() => step(p, -1)} disabled={(counts[p.id] ?? p.stock_quantity) <= 0}>
                        <Minus size={14} />
                    </button>
                    <input
                        type="number"
                        inputMode="numeric"
                        min={0}
                        aria-label={`Hasil hitung ${p.name}`}
                        placeholder={String(p.stock_quantity)}
                        value={counts[p.id] ?? ''}
                        onChange={(e) => setCount(p, e.target.value === '' ? null : parseInt(e.target.value))}
                        className={cn(counts[p.id] !== undefined && 'is-set')}
                    />
                    <button type="button" aria-label="Tambah" onClick={() => step(p, 1)}>
                        <Plus size={14} />
                    </button>
                </div>
            ),
        },
        {
            key: 'diff',
            header: 'Selisih',
            render: (p: OpnameProduct) => {
                if (counts[p.id] === undefined) return <span className="text-muted">—</span>;
                const d = diffOf(p);
                return d === 0 ? (
                    <Badge variant="success">Sesuai</Badge>
                ) : (
                    <Badge variant={d < 0 ? 'danger' : 'warning'}>
                        {d > 0 ? '+' : '−'}
                        {Math.abs(d)} {p.unit}
                    </Badge>
                );
            },
        },
    ];

    const historyColumns = [
        {
            key: 'product',
            header: 'Produk',
            render: (h: HistoryItem) => (
                <div>
                    <p className="font-medium text-sm" style={{ color: 'var(--text-primary)' }}>
                        {h.product_name ?? '—'}
                    </p>
                    <p className="text-xs text-muted">{h.notes || '—'}</p>
                </div>
            ),
        },
        { key: 'type', header: 'Jenis', render: (h: HistoryItem) => <Badge variant={h.type === 'opname' ? 'info' : 'warning'}>{h.type === 'opname' ? 'Opname' : 'Koreksi'}</Badge> },
        {
            key: 'qty',
            header: 'Selisih',
            className: 'text-right',
            render: (h: HistoryItem) => (
                <span className="font-bold tabular-nums" style={{ color: h.quantity >= 0 ? 'var(--color-success-500)' : 'var(--color-danger-500)' }}>
                    {h.quantity > 0 ? '+' : ''}
                    {formatNumber(h.quantity)}
                </span>
            ),
        },
        { key: 'by', header: 'Oleh', render: (h: HistoryItem) => <span className="text-sm">{h.user_name ?? '—'}</span> },
        { key: 'time', header: 'Waktu', render: (h: HistoryItem) => <span className="text-xs text-muted">{timeAgo(h.created_at)}</span> },
    ];

    return (
        <AuthenticatedLayout
            title="Stock opname"
            header={
                <PageHeader
                    icon={<ClipboardCheck size={24} />}
                    title="Stock opname"
                    subtitle="Hitung fisik barang, lalu sesuaikan stok sistem"
                    actions={
                        <Link href="/inventory">
                            <Button variant="secondary" leftIcon={<ArrowLeft size={18} />}>
                                Kembali
                            </Button>
                        </Link>
                    }
                />
            }
        >
            <Head title="Stock opname" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Sudah dihitung" value={`${counted.length} / ${products.length}`} icon={<ClipboardCheck size={22} />} iconColor="primary" />
                <StatCard label="Ada selisih" count={withDiff.length} icon={<Scale size={22} />} iconColor={withDiff.length ? 'warning' : 'success'} />
                <StatCard label="Barang kurang" count={shortage} format={formatCurrency} icon={<Minus size={22} />} iconColor="danger" hint="nilai modal" />
                <StatCard label="Barang lebih" count={surplus} format={formatCurrency} icon={<Plus size={22} />} iconColor="success" hint="nilai modal" />
            </Stagger>

            <Card className="mb-6">
                <CardBody>
                    <div className="flex items-center justify-between gap-4 flex-wrap">
                        <div style={{ flex: '1 1 260px', maxWidth: 420 }}>
                            <SearchInput placeholder="Cari produk atau SKU…" value={search} onChange={(e) => setSearch(e.target.value)} onClear={() => setSearch('')} />
                        </div>
                        <FilterChips
                            value={view}
                            onChange={(v) => setView(v as typeof view)}
                            options={[
                                { value: 'all', label: 'Semua', count: products.length },
                                { value: 'counted', label: 'Sudah dihitung', count: counted.length },
                                { value: 'diff', label: 'Ada selisih', count: withDiff.length },
                            ]}
                        />
                    </div>
                    <div style={{ marginTop: 14 }}>
                        <Progress value={products.length ? (counted.length / products.length) * 100 : 0} variant={counted.length === products.length && products.length > 0 ? 'success' : 'primary'} />
                    </div>
                </CardBody>
            </Card>

            <Table
                columns={columns}
                data={visible}
                keyExtractor={(p) => p.id}
                emptyMessage={products.length === 0 ? 'Belum ada produk dengan pelacakan stok' : 'Tidak ada produk pada tampilan ini'}
                emptyIcon={<ClipboardCheck size={30} />}
            />

            <div className="opname-bar">
                <div>
                    <strong>{counted.length}</strong> produk dihitung
                    {withDiff.length > 0 && (
                        <>
                            {' '}
                            • <strong style={{ color: 'var(--color-warning-500)' }}>{withDiff.length}</strong> selisih
                        </>
                    )}
                </div>
                <div className="flex gap-2 flex-wrap">
                    <Button variant="ghost" size="sm" leftIcon={<CheckCheck size={16} />} onClick={matchAllVisible}>
                        Anggap sesuai (yang tampil)
                    </Button>
                    <Button variant="secondary" size="sm" leftIcon={<RotateCcw size={16} />} onClick={() => setCounts({})} disabled={countedIds.length === 0}>
                        Reset
                    </Button>
                    <Button size="sm" leftIcon={<Save size={16} />} onClick={save} isLoading={saving} disabled={countedIds.length === 0}>
                        Simpan opname
                    </Button>
                </div>
            </div>

            <Card className="mt-8">
                <CardHeader>
                    <CardTitle>
                        <History size={18} className="title-icon" /> Riwayat penyesuaian
                    </CardTitle>
                    <span className="text-sm text-muted">30 terakhir</span>
                </CardHeader>
                <CardBody className="p-0">
                    {history.length === 0 ? (
                        <EmptyState icon={<History size={28} />} title="Belum ada riwayat" description="Hasil opname dan koreksi stok akan tercatat di sini." />
                    ) : (
                        <Table columns={historyColumns} data={history} keyExtractor={(h) => h.id} />
                    )}
                </CardBody>
            </Card>
        </AuthenticatedLayout>
    );
}
