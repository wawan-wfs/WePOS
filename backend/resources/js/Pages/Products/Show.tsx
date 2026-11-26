import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Avatar, Badge, Button, Card, CardBody, CardHeader, CardTitle, Input, Modal, PageHeader, Segmented, Sparkline, Stagger, StatCard, Table, Textarea } from '@/Components/ui';
import { ProductImage } from '@/Components/ProductImage';
import { ArrowDownCircle, ArrowLeft, ArrowUpCircle, Boxes, CircleDollarSign, Edit, Package, Percent, Scale, ShoppingBag, SlidersHorizontal, Star } from 'lucide-react';
import { formatCurrency, formatDateTime, formatNumber, timeAgo } from '@/lib/format';
import { ActualCostPreview } from '@/Components/pos/ActualCostPreview';
import { VariantModifierEditor } from '@/Components/pos/VariantModifierEditor';
import type { Product, StockLedger } from '@/types';

interface ShowProductProps {
    product: Product & {stock_mode?: 'product'|'variant'};
    stockMovements: StockLedger[];
    variantModifierEnabled?:boolean;
    actualCostPreviewAllowed?:boolean;
    variantModifierRevisions?:Record<number,string>;
    sales: { quantity: number; revenue: number; last_14_days: number[]; last_sold_at: string | null };
}

const movementMeta: Record<string, { label: string; variant: 'success' | 'danger' | 'info' | 'warning' | 'neutral' }> = {
    in: { label: 'Masuk', variant: 'success' },
    out: { label: 'Keluar', variant: 'danger' },
    sale: { label: 'Penjualan', variant: 'danger' },
    refund: { label: 'Refund', variant: 'success' },
    adjustment: { label: 'Koreksi', variant: 'warning' },
};

export default function ShowProduct({ product, stockMovements, sales, variantModifierEnabled=false,variantModifierRevisions={},actualCostPreviewAllowed=false }: ShowProductProps) {
    const [stockOpen, setStockOpen] = useState(false);
    const form = useForm({ type: 'in', quantity: '', notes: '' });

    const stock = Number(product.stock_quantity);
    const threshold = Number(product.low_stock_threshold);
    const cost = Number(product.cost_price) || 0;
    const price = Number(product.price);
    const margin = cost > 0 && price > 0 ? ((price - cost) / price) * 100 : null;
    const isLow = product.track_stock && stock <= threshold;
    const fill = product.track_stock && threshold > 0 ? Math.min(100, (stock / (threshold * 3)) * 100) : 100;

    const submitStock = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(`/products/${product.id}/adjust-stock`, {
            preserveScroll: true,
            onSuccess: () => {
                setStockOpen(false);
                form.reset();
            },
        });
    };

    const columns = [
        {
            key: 'type',
            header: 'Tipe',
            render: (m: StockLedger) => {
                const meta = movementMeta[m.type] ?? { label: m.type, variant: 'neutral' as const };
                return <Badge variant={meta.variant}>{meta.label}</Badge>;
            },
        },
        {
            key: 'quantity',
            header: 'Jumlah',
            render: (m: StockLedger) => (
                <span className="font-bold tabular-nums" style={{ color: Number(m.quantity) >= 0 ? 'var(--color-success-500)' : 'var(--color-danger-500)' }}>
                    {Number(m.quantity) > 0 ? '+' : ''}
                    {formatNumber(m.quantity)}
                </span>
            ),
        },
        { key: 'notes', header: 'Catatan', render: (m: StockLedger) => <span className="text-sm">{m.notes || '—'}</span> },
        {
            key: 'user',
            header: 'Oleh',
            render: (m: StockLedger) => (
                <span className="inline-flex items-center gap-2 text-sm">
                    {m.user?.name ? <Avatar size="sm" fallback={m.user.name} /> : null}
                    {m.user?.name ?? 'Sistem'}
                </span>
            ),
        },
        { key: 'time', header: 'Waktu', render: (m: StockLedger) => <span className="text-sm text-muted">{formatDateTime(m.created_at)}</span> },
    ];

    return (
        <AuthenticatedLayout
            title={product.name}
            header={
                <PageHeader
                    icon={<Package size={24} />}
                    title={product.name}
                    subtitle={`${product.category?.name ?? 'Tanpa kategori'} • SKU ${product.sku || '—'}`}
                    actions={
                        <>
                            <Link href="/products">
                                <Button variant="ghost" leftIcon={<ArrowLeft size={18} />}>
                                    Kembali
                                </Button>
                            </Link>
                            {product.stock_mode==='variant'&&<Link href={'/inventory/variants?product_id='+product.id}><Button variant="secondary">Alokasi varian</Button></Link>}
                            {product.track_stock && product.stock_mode!=='variant' && (
                                <Button variant="secondary" leftIcon={<SlidersHorizontal size={18} />} onClick={() => setStockOpen(true)}>
                                    Sesuaikan stok
                                </Button>
                            )}
                            <Link href={`/products/${product.id}/edit`}>
                                <Button leftIcon={<Edit size={18} />}>Ubah</Button>
                            </Link>
                        </>
                    }
                />
            }
        >
            <Head title={product.name} />

            {actualCostPreviewAllowed&&product.track_stock&&<ActualCostPreview product={product}/>}
            {variantModifierEnabled&&<VariantModifierEditor product={product} revisions={variantModifierRevisions}/>}
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div className="lg:col-span-2 space-y-6">
                    <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                        <StatCard label="Harga jual" count={price} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="primary" />
                        <StatCard label="Margin" value={margin !== null ? `${margin.toFixed(1)}%` : '—'} icon={<Percent size={22} />} iconColor={margin === null ? 'primary' : margin < 20 ? 'danger' : margin < 40 ? 'warning' : 'success'} hint={cost > 0 ? `laba ${formatCurrency(price - cost)}` : 'isi harga modal'} />
                        <StatCard label="Terjual" count={sales.quantity} icon={<ShoppingBag size={22} />} iconColor="success" sparkline={sales.last_14_days} hint={sales.last_sold_at ? `terakhir ${timeAgo(sales.last_sold_at)}` : 'belum pernah'} />
                        <StatCard label="Pendapatan" count={sales.revenue} format={formatCurrency} icon={<Scale size={22} />} iconColor="warning" />
                    </Stagger>

                    <Card>
                        <CardHeader>
                            <CardTitle>Riwayat stok</CardTitle>
                            <span className="text-sm text-muted">15 pergerakan terakhir</span>
                        </CardHeader>
                        <CardBody className="p-0">
                            <Table columns={columns} data={stockMovements || []} keyExtractor={(m) => m.id} emptyMessage="Belum ada riwayat stok" emptyIcon={<Boxes size={28} />} />
                        </CardBody>
                    </Card>
                </div>

                <div className="space-y-6">
                    <div className="prod-hero anim-fade-up">
                        <div className="prod-hero-img">
                            <ProductImage src={product.image} name={product.name} size="lg" />
                        </div>
                        <div className="prod-hero-badges">
                            <Badge variant={product.is_active ? 'success' : 'neutral'} dot>
                                {product.is_active ? 'Aktif' : 'Nonaktif'}
                            </Badge>
                            {product.is_featured && (
                                <Badge variant="warning">
                                    <Star size={11} style={{ fill: 'currentColor' }} /> Unggulan
                                </Badge>
                            )}
                        </div>
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle>Stok</CardTitle>
                            {isLow && <Badge variant={stock <= 0 ? 'danger' : 'warning'}>{stock <= 0 ? 'Habis' : 'Menipis'}</Badge>}
                        </CardHeader>
                        <CardBody>
                            {product.track_stock ? (
                                <>
                                    <div className="stock-big">
                                        <strong>{formatNumber(stock)}</strong>
                                        <span>{product.unit}</span>
                                    </div>
                                    <div className="stock-gauge" aria-hidden="true">
                                        <i className={isLow ? 'is-low' : undefined} style={{ width: `${Math.max(fill, stock > 0 ? 4 : 0)}%` }} />
                                    </div>
                                    <p className="text-xs text-muted" style={{ marginTop: 8 }}>
                                        Batas stok rendah: {formatNumber(threshold)} {product.unit}
                                    </p>
                                </>
                            ) : (
                                <p className="text-sm text-muted">Stok tidak dilacak untuk produk ini.</p>
                            )}
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Detail</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <dl className="order-dl">
                                <div>
                                    <dt>Harga modal</dt>
                                    <dd>{cost > 0 ? formatCurrency(cost) : '—'}</dd>
                                </div>
                                <div>
                                    <dt>Satuan</dt>
                                    <dd>{product.unit}</dd>
                                </div>
                                <div>
                                    <dt>Barcode</dt>
                                    <dd>{product.barcode || '—'}</dd>
                                </div>
                                {product.modifiers && product.modifiers.length > 0 && (
                                    <div>
                                        <dt>Modifier</dt>
                                        <dd>{product.modifiers.map((m) => m.name).join(', ')}</dd>
                                    </div>
                                )}
                            </dl>
                            {product.description && (
                                <p className="text-sm" style={{ marginTop: 14, paddingTop: 14, borderTop: '1px dashed var(--border-primary)', color: 'var(--text-secondary)' }}>
                                    {product.description}
                                </p>
                            )}
                        </CardBody>
                    </Card>
                </div>
            </div>

            <Modal
                isOpen={stockOpen}
                onClose={() => setStockOpen(false)}
                title="Sesuaikan stok"
                description={`${product.name} • stok sekarang ${formatNumber(stock)} ${product.unit}`}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setStockOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submitStock} isLoading={form.processing}>
                            Simpan
                        </Button>
                    </>
                }
            >
                <form onSubmit={submitStock}>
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
                    <Input
                        label={form.data.type === 'adjustment' ? 'Selisih (boleh negatif)' : 'Jumlah'}
                        type="number"
                        value={form.data.quantity}
                        onChange={(e) => form.setData('quantity', e.target.value)}
                        error={form.errors.quantity}
                        min={form.data.type === 'adjustment' ? undefined : 1}
                        placeholder="0"
                        autoFocus
                    />
                    <Textarea label="Catatan" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={form.errors.notes} placeholder="mis. Barang datang dari supplier / rusak / selisih hitung" />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
