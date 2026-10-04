import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, CardBody, Dropdown, EmptyState, FilterChips, PageHeader, Pagination, SearchInput, Segmented, Select, Stagger, StatCard, Switch, Table, cn, useConfirm } from '@/Components/ui';
import { ProductImage } from '@/Components/ProductImage';
import { AlertTriangle, Boxes, Edit, Eye, FilterX, LayoutGrid, List, MoreVertical, Package, PackageX, Plus, Star, Trash2, Wallet } from 'lucide-react';
import { useFilters, useLocalStorage } from '@/hooks/useUtility';
import { formatCurrency, formatCurrencyCompact } from '@/lib/format';
import type { Product, Category, PaginatedData } from '@/types';

interface ProductsIndexProps {
    products: PaginatedData<Product>;
    categories: Category[];
    stats: { total: number; active: number; low_stock: number; out_of_stock: number; inventory_value: number };
    filters: { search: string; category: string; active: string; low_stock: string; sort: string; dir: string };
}

const sortOptions = [
    { value: 'name:asc', label: 'Nama A–Z' },
    { value: 'price:desc', label: 'Harga tertinggi' },
    { value: 'price:asc', label: 'Harga terendah' },
    { value: 'stock_quantity:asc', label: 'Stok tersedikit' },
    { value: 'created_at:desc', label: 'Terbaru' },
];

function StockPill({ product }: { product: Product }) {
    if (!product.track_stock) return <span className="text-muted text-sm">Tanpa stok</span>;
    const qty = Number(product.stock_quantity);
    if (qty <= 0) return <Badge variant="danger" dot>Habis</Badge>;
    if (qty <= Number(product.low_stock_threshold)) return <Badge variant="warning" dot>{qty} {product.unit} • menipis</Badge>;
    return <span className="text-sm tabular-nums">{qty} {product.unit}</span>;
}

export default function ProductsIndex({ products, categories, stats, filters: initial }: ProductsIndexProps) {
    const confirm = useConfirm();
    const [view, setView] = useLocalStorage<'list' | 'grid'>('wepos-products-view', 'list');
    const { filters, setFilter, setFilters } = useFilters('/products', initial, { only: ['products', 'filters', 'stats'] });
    const hasFilters = !!(filters.search || filters.category || filters.active || filters.low_stock);

    const toggle = (p: Product) => router.post(`/products/${p.id}/toggle`, {}, { preserveScroll: true, preserveState: true });

    const remove = async (p: Product) => {
        const ok = await confirm({ title: `Hapus ${p.name}?`, message: 'Produk akan disembunyikan dari POS. Riwayat penjualan tetap tersimpan.', confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/products/${p.id}`, { preserveScroll: true });
    };

    const menu = (p: Product) => [
        { label: 'Lihat detail', icon: <Eye size={16} />, onClick: () => router.visit(`/products/${p.id}`) },
        { label: 'Ubah', icon: <Edit size={16} />, onClick: () => router.visit(`/products/${p.id}/edit`) },
        { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(p), variant: 'danger' as const, divider: true },
    ];

    const columns = [
        {
            key: 'name',
            header: 'Produk',
            render: (p: Product) => (
                <div className="flex items-center gap-3">
                    <div className="prod-thumb">
                        <ProductImage src={p.image} name={p.name} size="sm" />
                    </div>
                    <div className="min-w-0">
                        <p className="font-semibold flex items-center gap-2" style={{ color: 'var(--text-primary)' }}>
                            {p.name}
                            {p.is_featured && <Star size={13} style={{ color: 'var(--color-warning-500)', fill: 'currentColor' }} />}
                        </p>
                        <p className="text-xs text-muted">{p.sku || '—'}</p>
                    </div>
                </div>
            ),
        },
        { key: 'category', header: 'Kategori', render: (p: Product) => <span className="text-sm">{p.category?.name || '—'}</span> },
        {
            key: 'price',
            header: 'Harga',
            render: (p: Product) => (
                <div>
                    <p className="font-bold tabular-nums" style={{ color: 'var(--color-primary-400)' }}>
                        {formatCurrency(p.price)}
                    </p>
                    {p.cost_price ? <p className="text-xs text-muted">modal {formatCurrencyCompact(p.cost_price)}</p> : null}
                </div>
            ),
        },
        { key: 'stock', header: 'Stok', render: (p: Product) => <StockPill product={p} /> },
        {
            key: 'status',
            header: 'Aktif',
            render: (p: Product) => (
                <div onClick={(e) => e.stopPropagation()}>
                    <Switch checked={p.is_active} onChange={() => toggle(p)} />
                </div>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (p: Product) => (
                <div onClick={(e) => e.stopPropagation()}>
                    <Dropdown
                        trigger={
                            <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label={`Menu ${p.name}`}>
                                <MoreVertical size={16} />
                            </span>
                        }
                        items={menu(p)}
                    />
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Produk"
            header={
                <PageHeader
                    icon={<Package size={24} />}
                    title="Produk"
                    subtitle="Katalog menu, harga, dan stok"
                    actions={
                        <Link href="/products/create">
                            <Button leftIcon={<Plus size={18} />}>Tambah produk</Button>
                        </Link>
                    }
                />
            }
        >
            <Head title="Produk" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Total produk" count={stats.total} icon={<Boxes size={22} />} iconColor="primary" hint={`${stats.active} aktif dijual`} />
                <StatCard label="Stok menipis" count={stats.low_stock} icon={<AlertTriangle size={22} />} iconColor="warning" hint="di bawah batas minimum" />
                <StatCard label="Stok habis" count={stats.out_of_stock} icon={<PackageX size={22} />} iconColor="danger" hint="tidak bisa dijual" />
                <StatCard label="Nilai persediaan" count={stats.inventory_value} format={formatCurrency} icon={<Wallet size={22} />} iconColor="success" hint="stok × harga modal" />
            </Stagger>

            <Card className="mb-6">
                <CardBody>
                    <div className="grid grid-cols-1 md:grid-cols-4 gap-4" style={{ alignItems: 'end' }}>
                        <div className="md:col-span-2">
                            <SearchInput placeholder="Cari nama, SKU, atau barcode…" value={filters.search} onChange={(e) => setFilter('search', e.target.value)} onClear={() => setFilter('search', '')} />
                        </div>
                        <Select value={filters.category} onChange={(e) => setFilter('category', e.target.value)} options={[{ value: '', label: 'Semua kategori' }, ...categories.map((c) => ({ value: String(c.id), label: c.name }))]} />
                        <Select
                            value={`${filters.sort}:${filters.dir}`}
                            onChange={(e) => {
                                const [sort, dir] = e.target.value.split(':');
                                setFilters({ ...filters, sort, dir });
                            }}
                            options={sortOptions}
                        />
                    </div>
                    <div className="flex items-center justify-between gap-4 flex-wrap mt-4">
                        <div className="flex items-center gap-3 flex-wrap">
                            <FilterChips
                                value={filters.low_stock ? 'low' : filters.active}
                                onChange={(v) => setFilters({ ...filters, low_stock: v === 'low' ? '1' : '', active: v === 'low' ? '' : v })}
                                options={[
                                    { value: '', label: 'Semua' },
                                    { value: 'true', label: 'Aktif' },
                                    { value: 'false', label: 'Nonaktif' },
                                    { value: 'low', label: 'Stok rendah', count: stats.low_stock + stats.out_of_stock },
                                ]}
                            />
                            {hasFilters && (
                                <Button variant="ghost" size="sm" leftIcon={<FilterX size={16} />} onClick={() => setFilters({ ...filters, search: '', category: '', active: '', low_stock: '' })}>
                                    Reset
                                </Button>
                            )}
                        </div>
                        <Segmented
                            size="sm"
                            fullWidth={false}
                            value={view}
                            onChange={setView}
                            options={[
                                { value: 'list', label: 'Daftar', icon: <List size={15} /> },
                                { value: 'grid', label: 'Kartu', icon: <LayoutGrid size={15} /> },
                            ]}
                        />
                    </div>
                </CardBody>
            </Card>

            {view === 'list' ? (
                <Table
                    columns={columns}
                    data={products.data}
                    keyExtractor={(p) => p.id}
                    onRowClick={(p) => router.visit(`/products/${p.id}`)}
                    emptyMessage={hasFilters ? 'Tidak ada produk yang cocok' : 'Belum ada produk'}
                    emptyDescription={hasFilters ? 'Ubah atau reset filter.' : 'Tambahkan produk pertama agar bisa dijual di POS.'}
                    emptyIcon={<Package size={30} />}
                />
            ) : products.data.length === 0 ? (
                <Card>
                    <EmptyState icon={<Package size={30} />} title={hasFilters ? 'Tidak ada produk yang cocok' : 'Belum ada produk'} description="Ubah filter atau tambahkan produk baru." />
                </Card>
            ) : (
                <Stagger className="prod-grid" variant="scale" step={30}>
                    {products.data.map((p) => (
                        <div key={p.id} className={cn('prod-card', !p.is_active && 'is-inactive')} onClick={() => router.visit(`/products/${p.id}`)}>
                            <div className="prod-card-img">
                                <ProductImage src={p.image} name={p.name} size="lg" />
                                {p.is_featured && (
                                    <span className="prod-card-star">
                                        <Star size={13} />
                                    </span>
                                )}
                                <div className="prod-card-menu" onClick={(e) => e.stopPropagation()}>
                                    <Dropdown
                                        trigger={
                                            <span className="icon-btn" style={{ width: 32, height: 32 }} aria-label={`Menu ${p.name}`}>
                                                <MoreVertical size={15} />
                                            </span>
                                        }
                                        items={menu(p)}
                                    />
                                </div>
                            </div>
                            <div className="prod-card-body">
                                <small>{p.category?.name || 'Tanpa kategori'}</small>
                                <h3>{p.name}</h3>
                                <div className="prod-card-foot">
                                    <strong>{formatCurrency(p.price)}</strong>
                                    <StockPill product={p} />
                                </div>
                            </div>
                        </div>
                    ))}
                </Stagger>
            )}

            <Pagination links={products.links} from={products.from} to={products.to} total={products.total} noun="produk" />
        </AuthenticatedLayout>
    );
}
