import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Input, Table, Badge } from '@/Components/ui';
import { Package, Save, Search, History, RefreshCw } from 'lucide-react';

interface Product {
    id: number;
    name: string;
    sku: string;
    stock_quantity: number;
    unit: string;
}

interface HistoryItem {
    id: number;
    product_name: string;
    quantity: number;
    notes: string;
    user_name: string;
    created_at: string;
}

interface StockOpnameIndexProps {
    products: Product[];
    history: HistoryItem[];
}

export default function StockOpnameIndex({ products, history }: StockOpnameIndexProps) {
    const [searchQuery, setSearchQuery] = useState('');
    const [stockUpdates, setStockUpdates] = useState<Record<number, number>>({});
    const [isSaving, setIsSaving] = useState(false);

    const filteredProducts = products.filter(p =>
        p.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
        p.sku?.toLowerCase().includes(searchQuery.toLowerCase())
    );

    const handleStockChange = (productId: number, value: string) => {
        const qty = parseInt(value) || 0;
        setStockUpdates(prev => ({
            ...prev,
            [productId]: qty
        }));
    };

    const getNewStock = (product: Product) => {
        return stockUpdates[product.id] ?? product.stock_quantity;
    };

    const getDifference = (product: Product) => {
        const newStock = getNewStock(product);
        return newStock - product.stock_quantity;
    };

    const hasChanges = Object.keys(stockUpdates).length > 0;

    const handleSave = () => {
        const items = Object.entries(stockUpdates).map(([productId, actualQuantity]) => ({
            product_id: parseInt(productId),
            actual_quantity: actualQuantity,
        }));

        if (items.length === 0) return;

        setIsSaving(true);
        router.post('/stock-opname', {
            items,
            notes: `Stock Opname - ${new Date().toLocaleDateString('id-ID')}`,
        }, {
            onFinish: () => {
                setIsSaving(false);
                setStockUpdates({});
            },
        });
    };

    const handleReset = () => {
        setStockUpdates({});
    };

    const columns = [
        {
            key: 'product',
            header: 'Produk',
            render: (product: Product) => (
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '40px',
                        height: '40px',
                        background: 'rgba(99, 102, 241, 0.15)',
                        borderRadius: '8px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center'
                    }}>
                        <Package size={18} style={{ color: '#818cf8' }} />
                    </div>
                    <div>
                        <p className="font-medium">{product.name}</p>
                        {product.sku && <p className="text-xs text-muted">{product.sku}</p>}
                    </div>
                </div>
            ),
        },
        {
            key: 'system_stock',
            header: 'Stok Sistem',
            render: (product: Product) => (
                <span>{product.stock_quantity} {product.unit}</span>
            ),
        },
        {
            key: 'actual_stock',
            header: 'Stok Aktual',
            render: (product: Product) => (
                <Input
                    type="number"
                    value={getNewStock(product).toString()}
                    onChange={(e) => handleStockChange(product.id, e.target.value)}
                    min="0"
                    style={{ width: '100px' }}
                />
            ),
        },
        {
            key: 'difference',
            header: 'Selisih',
            render: (product: Product) => {
                const diff = getDifference(product);
                if (diff === 0) return <span className="text-muted">0</span>;
                return (
                    <span style={{ color: diff > 0 ? '#10b981' : '#ef4444', fontWeight: 'bold' }}>
                        {diff > 0 ? '+' : ''}{diff}
                    </span>
                );
            },
        },
        {
            key: 'status',
            header: 'Status',
            render: (product: Product) => {
                const diff = getDifference(product);
                if (diff === 0) return <Badge variant="neutral">Sesuai</Badge>;
                if (diff > 0) return <Badge variant="success">Lebih</Badge>;
                return <Badge variant="danger">Kurang</Badge>;
            },
        },
    ];

    return (
        <AuthenticatedLayout
            title="Stock Opname"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Stock Opname</h1>
                        <p className="page-subtitle">Hitung dan sesuaikan stok secara fisik</p>
                    </div>
                    <div className="flex gap-2">
                        {hasChanges && (
                            <Button variant="secondary" onClick={handleReset}>
                                <RefreshCw size={18} />
                                Reset
                            </Button>
                        )}
                        <Button
                            onClick={handleSave}
                            isLoading={isSaving}
                            disabled={!hasChanges}
                            leftIcon={<Save size={18} />}
                        >
                            Simpan Opname
                        </Button>
                    </div>
                </div>
            }
        >
            <Head title="Stock Opname" />

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Stock List */}
                <div className="lg:col-span-2">
                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-4">
                                <CardTitle>Daftar Produk</CardTitle>
                                <div style={{ position: 'relative', width: '250px' }}>
                                    <Search
                                        size={18}
                                        style={{
                                            position: 'absolute',
                                            left: '12px',
                                            top: '50%',
                                            transform: 'translateY(-50%)',
                                            color: '#9ca3af'
                                        }}
                                    />
                                    <input
                                        type="text"
                                        placeholder="Cari produk..."
                                        value={searchQuery}
                                        onChange={(e) => setSearchQuery(e.target.value)}
                                        style={{
                                            width: '100%',
                                            padding: '8px 12px 8px 40px',
                                            borderRadius: '8px',
                                            border: '1px solid var(--border-primary)',
                                            background: 'var(--bg-tertiary)',
                                            color: 'var(--text-primary)',
                                            fontSize: '14px'
                                        }}
                                    />
                                </div>
                            </div>
                        </CardHeader>
                        <CardBody>
                            <Table
                                columns={columns}
                                data={filteredProducts}
                                keyExtractor={(p) => p.id}
                                emptyMessage="Tidak ada produk dengan tracking stok"
                            />
                        </CardBody>
                    </Card>
                </div>

                {/* History */}
                <div>
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <History size={18} />
                                Riwayat Opname
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            {history.length > 0 ? (
                                <div className="space-y-3">
                                    {history.map((item) => (
                                        <div
                                            key={item.id}
                                            className="p-3 rounded-lg"
                                            style={{ background: 'var(--bg-tertiary)' }}
                                        >
                                            <div className="flex items-center justify-between mb-1">
                                                <span className="font-medium text-sm">{item.product_name}</span>
                                                <span
                                                    className="text-sm font-bold"
                                                    style={{ color: item.quantity >= 0 ? '#10b981' : '#ef4444' }}
                                                >
                                                    {item.quantity >= 0 ? '+' : ''}{item.quantity}
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between text-xs text-muted">
                                                <span>{item.user_name}</span>
                                                <span>{item.created_at}</span>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="py-8 text-center text-muted">
                                    <History size={48} className="mx-auto mb-4 opacity-50" />
                                    <p>Belum ada riwayat opname</p>
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* Summary */}
                    {hasChanges && (
                        <Card className="mt-4">
                            <CardHeader>
                                <CardTitle>Ringkasan</CardTitle>
                            </CardHeader>
                            <CardBody>
                                <div className="space-y-2">
                                    <div className="flex justify-between">
                                        <span className="text-muted">Produk diubah</span>
                                        <span className="font-bold">{Object.keys(stockUpdates).length}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted">Selisih +</span>
                                        <span className="font-bold" style={{ color: '#10b981' }}>
                                            {Object.entries(stockUpdates).reduce((sum, [id, qty]) => {
                                                const product = products.find(p => p.id === parseInt(id));
                                                const diff = qty - (product?.stock_quantity || 0);
                                                return sum + (diff > 0 ? diff : 0);
                                            }, 0)}
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted">Selisih -</span>
                                        <span className="font-bold" style={{ color: '#ef4444' }}>
                                            {Object.entries(stockUpdates).reduce((sum, [id, qty]) => {
                                                const product = products.find(p => p.id === parseInt(id));
                                                const diff = qty - (product?.stock_quantity || 0);
                                                return sum + (diff < 0 ? Math.abs(diff) : 0);
                                            }, 0)}
                                        </span>
                                    </div>
                                </div>
                            </CardBody>
                        </Card>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
