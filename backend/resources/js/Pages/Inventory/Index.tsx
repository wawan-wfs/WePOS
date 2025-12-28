import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Table, Button } from '@/Components/ui';
import { Package, AlertTriangle, TrendingDown, DollarSign, ArrowUpRight, ArrowDownRight, Clock } from 'lucide-react';

interface InventoryIndexProps {
    products: Array<{
        id: number;
        name: string;
        sku: string;
        stock_quantity: number;
        low_stock_threshold: number;
        unit: string;
        is_low_stock: boolean;
    }>;
    stats: {
        total_products: number;
        low_stock: number;
        out_of_stock: number;
        total_value: number;
    };
    recentMovements: Array<{
        id: number;
        product_name: string;
        type: string;
        quantity: number;
        notes: string;
        user_name: string;
        created_at: string;
    }>;
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

export default function InventoryIndex({
    products = [],
    stats = { total_products: 0, low_stock: 0, out_of_stock: 0, total_value: 0 },
    recentMovements = []
}: InventoryIndexProps) {

    const movementTypes: Record<string, { label: string; color: string; icon: React.ReactNode }> = {
        in: { label: 'Masuk', color: '#10b981', icon: <ArrowUpRight size={16} /> },
        out: { label: 'Keluar', color: '#ef4444', icon: <ArrowDownRight size={16} /> },
        adjustment: { label: 'Penyesuaian', color: '#f59e0b', icon: <Clock size={16} /> },
        sale: { label: 'Penjualan', color: '#6366f1', icon: <ArrowDownRight size={16} /> },
        refund: { label: 'Refund', color: '#8b5cf6', icon: <ArrowUpRight size={16} /> },
    };

    const lowStockProducts = products.filter(p => p.is_low_stock);

    const stockColumns = [
        {
            key: 'name',
            header: 'Produk',
            render: (product: typeof products[0]) => (
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '40px',
                        height: '40px',
                        background: product.is_low_stock ? 'rgba(239, 68, 68, 0.15)' : 'rgba(99, 102, 241, 0.15)',
                        borderRadius: '8px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center'
                    }}>
                        {product.is_low_stock ? (
                            <AlertTriangle size={18} style={{ color: '#ef4444' }} />
                        ) : (
                            <Package size={18} style={{ color: '#818cf8' }} />
                        )}
                    </div>
                    <div>
                        <p className="font-medium">{product.name}</p>
                        {product.sku && <p className="text-xs text-muted">{product.sku}</p>}
                    </div>
                </div>
            ),
        },
        {
            key: 'stock',
            header: 'Stok',
            render: (product: typeof products[0]) => (
                <div>
                    <span className={`font-bold ${product.stock_quantity <= 0 ? 'text-red-500' : product.is_low_stock ? 'text-yellow-500' : ''}`}>
                        {product.stock_quantity}
                    </span>
                    <span className="text-muted text-sm"> {product.unit}</span>
                </div>
            ),
        },
        {
            key: 'threshold',
            header: 'Batas Minimum',
            render: (product: typeof products[0]) => (
                <span className="text-muted">{product.low_stock_threshold} {product.unit}</span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (product: typeof products[0]) => (
                <Badge variant={product.stock_quantity <= 0 ? 'danger' : product.is_low_stock ? 'warning' : 'success'}>
                    {product.stock_quantity <= 0 ? 'Habis' : product.is_low_stock ? 'Stok Rendah' : 'Normal'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (product: typeof products[0]) => (
                <Link href={`/products/${product.id}/stock`}>
                    <Button variant="ghost" size="sm">Kelola Stok</Button>
                </Link>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Inventory"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Inventori</h1>
                        <p className="page-subtitle">Kelola stok produk</p>
                    </div>
                    <div className="flex items-center gap-3">
                        <a
                            href="/export/inventory"
                            className="px-4 py-2 rounded-lg text-sm font-medium flex items-center gap-2"
                            style={{
                                background: 'rgba(16, 185, 129, 0.15)',
                                color: '#10b981',
                                border: '1px solid rgba(16, 185, 129, 0.3)'
                            }}
                        >
                            📥 Export
                        </a>
                        <Link href="/stock-opname">
                            <Button leftIcon={<Package size={18} />}>
                                Stock Opname
                            </Button>
                        </Link>
                    </div>
                </div>
            }
        >
            <Head title="Inventory" />

            {/* Stats */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                <Card>
                    <CardBody style={{ display: 'flex', alignItems: 'center', gap: '1rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(99, 102, 241, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center'
                        }}>
                            <Package size={24} style={{ color: '#818cf8' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.total_products}</p>
                            <p className="text-sm text-muted">Total Produk</p>
                        </div>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody style={{ display: 'flex', alignItems: 'center', gap: '1rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(245, 158, 11, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center'
                        }}>
                            <TrendingDown size={24} style={{ color: '#f59e0b' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.low_stock}</p>
                            <p className="text-sm text-muted">Stok Rendah</p>
                        </div>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody style={{ display: 'flex', alignItems: 'center', gap: '1rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(239, 68, 68, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center'
                        }}>
                            <AlertTriangle size={24} style={{ color: '#ef4444' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.out_of_stock}</p>
                            <p className="text-sm text-muted">Stok Habis</p>
                        </div>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody style={{ display: 'flex', alignItems: 'center', gap: '1rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(16, 185, 129, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center'
                        }}>
                            <DollarSign size={24} style={{ color: '#10b981' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{formatCurrency(stats.total_value)}</p>
                            <p className="text-sm text-muted">Nilai Stok</p>
                        </div>
                    </CardBody>
                </Card>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                {/* Recent Movements */}
                <Card className="lg:col-span-1">
                    <CardHeader>
                        <CardTitle>Pergerakan Stok Terakhir</CardTitle>
                    </CardHeader>
                    <CardBody>
                        {recentMovements.length > 0 ? (
                            <div className="space-y-3">
                                {recentMovements.slice(0, 5).map((movement) => {
                                    const typeInfo = movementTypes[movement.type] || movementTypes.adjustment;
                                    return (
                                        <div key={movement.id} className="flex items-center justify-between py-2" style={{ borderBottom: '1px solid var(--border-primary)' }}>
                                            <div className="flex items-center gap-3">
                                                <div style={{
                                                    width: '32px',
                                                    height: '32px',
                                                    borderRadius: '8px',
                                                    background: `${typeInfo.color}15`,
                                                    display: 'flex',
                                                    alignItems: 'center',
                                                    justifyContent: 'center',
                                                    color: typeInfo.color
                                                }}>
                                                    {typeInfo.icon}
                                                </div>
                                                <div>
                                                    <p className="text-sm font-medium">{movement.product_name}</p>
                                                    <p className="text-xs text-muted">{typeInfo.label}</p>
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <p className="font-medium" style={{ color: typeInfo.color }}>
                                                    {movement.type === 'in' || movement.type === 'refund' ? '+' : '-'}{movement.quantity}
                                                </p>
                                                <p className="text-xs text-muted">{movement.created_at}</p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="py-8 text-center text-muted">
                                <Clock size={48} className="mx-auto mb-4 opacity-50" />
                                <p>Belum ada pergerakan stok</p>
                            </div>
                        )}
                    </CardBody>
                </Card>

                {/* Low Stock Alert */}
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>Peringatan Stok Rendah</CardTitle>
                    </CardHeader>
                    <CardBody>
                        {lowStockProducts.length > 0 ? (
                            <Table
                                columns={stockColumns}
                                data={lowStockProducts}
                                keyExtractor={(p) => p.id}
                                emptyMessage="Tidak ada produk dengan stok rendah"
                            />
                        ) : (
                            <div className="py-8 text-center text-muted">
                                <Package size={48} className="mx-auto mb-4 opacity-50" />
                                <p>Semua stok dalam kondisi normal</p>
                            </div>
                        )}
                    </CardBody>
                </Card>
            </div>

            {/* All Products Stock */}
            <Card>
                <CardHeader>
                    <CardTitle>Semua Stok Produk</CardTitle>
                </CardHeader>
                <CardBody>
                    <Table
                        columns={stockColumns}
                        data={products}
                        keyExtractor={(p) => p.id}
                        emptyMessage="Tidak ada produk dengan tracking stok"
                    />
                </CardBody>
            </Card>
        </AuthenticatedLayout>
    );
}
