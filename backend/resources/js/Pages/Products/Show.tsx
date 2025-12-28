import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Badge, Card, CardHeader, CardTitle, CardBody, Table, Modal, Input, Select } from '@/Components/ui';
import { ArrowLeft, Edit, Package, TrendingUp, TrendingDown, Plus, Minus } from 'lucide-react';
import type { Product, StockLedger } from '@/types';

interface ShowProductProps {
    product: Product;
    stockMovements: StockLedger[];
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

export default function ShowProduct({ product, stockMovements }: ShowProductProps) {
    const [isStockModalOpen, setIsStockModalOpen] = React.useState(false);
    const [stockForm, setStockForm] = React.useState({
        quantity: '',
        type: 'in',
        notes: '',
    });

    const handleStockAdjust = () => {
        router.post(`/products/${product.id}/adjust-stock`, stockForm, {
            onSuccess: () => {
                setIsStockModalOpen(false);
                setStockForm({ quantity: '', type: 'in', notes: '' });
            },
        });
    };

    const stockColumns = [
        {
            key: 'type',
            header: 'Tipe',
            render: (item: StockLedger) => (
                <Badge variant={item.type === 'in' || item.type === 'refund' ? 'success' : 'danger'}>
                    {item.type === 'in' ? 'Masuk' : item.type === 'out' ? 'Keluar' : item.type === 'sale' ? 'Penjualan' : item.type}
                </Badge>
            ),
        },
        {
            key: 'quantity',
            header: 'Jumlah',
            render: (item: StockLedger) => (
                <span className={item.quantity > 0 ? 'text-success-500' : 'text-danger-500'}>
                    {item.quantity > 0 ? '+' : ''}{item.quantity}
                </span>
            ),
        },
        {
            key: 'notes',
            header: 'Catatan',
            render: (item: StockLedger) => item.notes || '-',
        },
        {
            key: 'created_at',
            header: 'Waktu',
            render: (item: StockLedger) => new Date(item.created_at).toLocaleDateString('id-ID'),
        },
    ];

    return (
        <AuthenticatedLayout
            title={product.name}
            header={
                <div className="flex justify-between items-center">
                    <div className="flex items-center gap-4">
                        <Link href="/products">
                            <Button variant="ghost" size="sm">
                                <ArrowLeft size={18} />
                            </Button>
                        </Link>
                        <div>
                            <h1 className="page-title">{product.name}</h1>
                            <p className="page-subtitle">SKU: {product.sku}</p>
                        </div>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="secondary" onClick={() => setIsStockModalOpen(true)}>
                            Adjust Stok
                        </Button>
                        <Link href={`/products/${product.id}/edit`}>
                            <Button leftIcon={<Edit size={16} />}>
                                Edit
                            </Button>
                        </Link>
                    </div>
                </div>
            }
        >
            <Head title={product.name} />

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Main Info */}
                <div className="lg:col-span-2 space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Informasi Produk</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <div className="grid grid-cols-2 gap-4">
                                <div>
                                    <p className="text-sm text-muted">Nama</p>
                                    <p className="font-medium">{product.name}</p>
                                </div>
                                <div>
                                    <p className="text-sm text-muted">Kategori</p>
                                    <p className="font-medium">{product.category?.name || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-sm text-muted">Harga Jual</p>
                                    <p className="font-medium text-primary-400">{formatCurrency(product.price)}</p>
                                </div>
                                <div>
                                    <p className="text-sm text-muted">Harga Modal</p>
                                    <p className="font-medium">{product.cost_price ? formatCurrency(product.cost_price) : '-'}</p>
                                </div>
                                <div>
                                    <p className="text-sm text-muted">Satuan</p>
                                    <p className="font-medium">{product.unit}</p>
                                </div>
                                <div>
                                    <p className="text-sm text-muted">Status</p>
                                    <Badge variant={product.is_active ? 'success' : 'neutral'}>
                                        {product.is_active ? 'Aktif' : 'Nonaktif'}
                                    </Badge>
                                </div>
                            </div>
                            {product.description && (
                                <div className="mt-4 pt-4 border-t border-primary">
                                    <p className="text-sm text-muted">Deskripsi</p>
                                    <p>{product.description}</p>
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* Stock Movements */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Riwayat Stok</CardTitle>
                        </CardHeader>
                        <CardBody className="p-0">
                            <Table
                                columns={stockColumns}
                                data={stockMovements || []}
                                keyExtractor={(item) => item.id}
                                emptyMessage="Belum ada riwayat stok"
                            />
                        </CardBody>
                    </Card>
                </div>

                {/* Sidebar */}
                <div className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Stok</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <div className="text-center">
                                <div className="w-16 h-16 mx-auto bg-tertiary rounded-xl flex items-center justify-center mb-4">
                                    <Package size={32} className="text-muted" />
                                </div>
                                <p className="text-3xl font-bold">{product.stock_quantity}</p>
                                <p className="text-sm text-muted">{product.unit}</p>

                                {product.track_stock && product.stock_quantity <= product.low_stock_threshold && (
                                    <Badge variant="danger" className="mt-2">Stok Rendah</Badge>
                                )}
                            </div>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Statistik</CardTitle>
                        </CardHeader>
                        <CardBody className="space-y-4">
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted">Total Terjual</span>
                                <span className="font-medium">-</span>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted">Pendapatan</span>
                                <span className="font-medium">-</span>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted">Margin</span>
                                <span className="font-medium">
                                    {product.cost_price
                                        ? `${Math.round((product.price - product.cost_price) / product.price * 100)}%`
                                        : '-'
                                    }
                                </span>
                            </div>
                        </CardBody>
                    </Card>
                </div>
            </div>

            {/* Stock Adjustment Modal */}
            <Modal
                isOpen={isStockModalOpen}
                onClose={() => setIsStockModalOpen(false)}
                title="Adjust Stok"
            >
                <div className="space-y-4">
                    <Select
                        label="Tipe Adjustment"
                        options={[
                            { value: 'in', label: 'Stok Masuk' },
                            { value: 'out', label: 'Stok Keluar' },
                            { value: 'adjustment', label: 'Koreksi Stok' },
                        ]}
                        value={stockForm.type}
                        onChange={(e) => setStockForm({ ...stockForm, type: e.target.value })}
                    />
                    <Input
                        label="Jumlah"
                        type="number"
                        value={stockForm.quantity}
                        onChange={(e) => setStockForm({ ...stockForm, quantity: e.target.value })}
                        placeholder="0"
                    />
                    <Input
                        label="Catatan"
                        value={stockForm.notes}
                        onChange={(e) => setStockForm({ ...stockForm, notes: e.target.value })}
                        placeholder="Alasan adjustment..."
                    />
                    <div className="flex gap-3 justify-end pt-4">
                        <Button variant="secondary" onClick={() => setIsStockModalOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={handleStockAdjust}>
                            Simpan
                        </Button>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
