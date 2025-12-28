import React from 'react';
import { Head, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Select, Badge } from '@/Components/ui';
import { BarChart3, TrendingUp, DollarSign, ShoppingCart, Package, CreditCard, Banknote, QrCode } from 'lucide-react';

interface ReportsIndexProps {
    stats: {
        revenue: number;
        transactions: number;
        avg_order: number;
        items_sold: number;
    };
    topProducts: Array<{
        id: number;
        name: string;
        sold: number;
        revenue: number;
    }>;
    paymentBreakdown: Record<string, number>;
    dailyRevenue: Array<{
        date: string;
        revenue: number;
        transactions: number;
    }>;
    period: string;
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const formatNumber = (num: number) => {
    return new Intl.NumberFormat('id-ID').format(num);
};

export default function ReportsIndex({
    stats = { revenue: 0, transactions: 0, avg_order: 0, items_sold: 0 },
    topProducts = [],
    paymentBreakdown = {},
    dailyRevenue = [],
    period = 'today'
}: ReportsIndexProps) {

    const handlePeriodChange = (newPeriod: string) => {
        router.get('/reports', { period: newPeriod }, { preserveState: true });
    };

    const paymentIcons: Record<string, React.ReactNode> = {
        cash: <Banknote size={16} />,
        card: <CreditCard size={16} />,
        transfer: <DollarSign size={16} />,
        qris: <QrCode size={16} />,
    };

    const paymentLabels: Record<string, string> = {
        cash: 'Tunai',
        card: 'Kartu',
        transfer: 'Transfer',
        qris: 'QRIS',
        other: 'Lainnya',
    };

    const totalPayments = Object.values(paymentBreakdown).reduce((sum, val) => sum + val, 0);

    return (
        <AuthenticatedLayout
            title="Reports"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Laporan</h1>
                        <p className="page-subtitle">Analisis penjualan dan performa</p>
                    </div>
                    <div className="flex items-center gap-3">
                        <a
                            href={`/export/sales?period=${period}`}
                            className="px-4 py-2 rounded-lg text-sm font-medium flex items-center gap-2"
                            style={{
                                background: 'rgba(16, 185, 129, 0.15)',
                                color: '#10b981',
                                border: '1px solid rgba(16, 185, 129, 0.3)'
                            }}
                        >
                            📥 Export CSV
                        </a>
                        <Select
                            options={[
                                { value: 'today', label: 'Hari ini' },
                                { value: 'week', label: 'Minggu ini' },
                                { value: 'month', label: 'Bulan ini' },
                                { value: 'year', label: 'Tahun ini' },
                            ]}
                            value={period}
                            onChange={(e) => handlePeriodChange(e.target.value)}
                        />
                    </div>
                </div>
            }
        >
            <Head title="Reports" />

            {/* Stats */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                <Card>
                    <CardBody style={{ textAlign: 'center', padding: '1.5rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(16, 185, 129, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 12px'
                        }}>
                            <DollarSign size={24} style={{ color: '#10b981' }} />
                        </div>
                        <p className="text-2xl font-bold">{formatCurrency(stats.revenue)}</p>
                        <p className="text-sm text-muted">Total Pendapatan</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody style={{ textAlign: 'center', padding: '1.5rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(99, 102, 241, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 12px'
                        }}>
                            <ShoppingCart size={24} style={{ color: '#818cf8' }} />
                        </div>
                        <p className="text-2xl font-bold">{formatNumber(stats.transactions)}</p>
                        <p className="text-sm text-muted">Total Transaksi</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody style={{ textAlign: 'center', padding: '1.5rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(245, 158, 11, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 12px'
                        }}>
                            <TrendingUp size={24} style={{ color: '#f59e0b' }} />
                        </div>
                        <p className="text-2xl font-bold">{formatCurrency(stats.avg_order)}</p>
                        <p className="text-sm text-muted">Rata-rata Order</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody style={{ textAlign: 'center', padding: '1.5rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(139, 92, 246, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 12px'
                        }}>
                            <Package size={24} style={{ color: '#8b5cf6' }} />
                        </div>
                        <p className="text-2xl font-bold">{formatNumber(stats.items_sold)}</p>
                        <p className="text-sm text-muted">Item Terjual</p>
                    </CardBody>
                </Card>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {/* Daily Revenue Chart Placeholder */}
                <Card>
                    <CardHeader>
                        <CardTitle>Grafik Pendapatan</CardTitle>
                    </CardHeader>
                    <CardBody>
                        {dailyRevenue.length > 0 ? (
                            <div className="space-y-2">
                                {dailyRevenue.slice(-7).map((day, i) => {
                                    const maxRevenue = Math.max(...dailyRevenue.map(d => d.revenue));
                                    const percentage = maxRevenue > 0 ? (day.revenue / maxRevenue) * 100 : 0;
                                    return (
                                        <div key={i} className="flex items-center gap-3">
                                            <span className="text-xs text-muted w-20">
                                                {new Date(day.date).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric' })}
                                            </span>
                                            <div className="flex-1 h-6 rounded-full overflow-hidden" style={{ background: 'var(--bg-tertiary)' }}>
                                                <div
                                                    className="h-full rounded-full"
                                                    style={{
                                                        width: `${percentage}%`,
                                                        background: 'linear-gradient(90deg, #6366f1, #8b5cf6)'
                                                    }}
                                                />
                                            </div>
                                            <span className="text-xs font-medium w-24 text-right">
                                                {formatCurrency(day.revenue)}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="h-64 flex items-center justify-center text-muted">
                                <BarChart3 size={64} className="opacity-30" />
                            </div>
                        )}
                    </CardBody>
                </Card>

                {/* Top Products */}
                <Card>
                    <CardHeader>
                        <CardTitle>Produk Terlaris</CardTitle>
                    </CardHeader>
                    <CardBody>
                        {topProducts.length > 0 ? (
                            <div className="space-y-3">
                                {topProducts.slice(0, 5).map((product, i) => (
                                    <div key={product.id} className="flex items-center justify-between py-2" style={{ borderBottom: '1px solid var(--border-primary)' }}>
                                        <div className="flex items-center gap-3">
                                            <span style={{
                                                width: '24px',
                                                height: '24px',
                                                borderRadius: '50%',
                                                background: 'rgba(99, 102, 241, 0.15)',
                                                color: '#818cf8',
                                                fontSize: '12px',
                                                display: 'flex',
                                                alignItems: 'center',
                                                justifyContent: 'center'
                                            }}>
                                                {i + 1}
                                            </span>
                                            <span>{product.name}</span>
                                        </div>
                                        <div className="text-right">
                                            <p className="font-medium">{product.sold} terjual</p>
                                            <p className="text-xs text-muted">{formatCurrency(product.revenue)}</p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="py-8 text-center text-muted">
                                <Package size={48} className="mx-auto mb-4 opacity-50" />
                                <p>Belum ada data produk</p>
                            </div>
                        )}
                    </CardBody>
                </Card>

                {/* Payment Breakdown */}
                <Card>
                    <CardHeader>
                        <CardTitle>Metode Pembayaran</CardTitle>
                    </CardHeader>
                    <CardBody>
                        {Object.keys(paymentBreakdown).length > 0 ? (
                            <div className="space-y-4">
                                {Object.entries(paymentBreakdown).map(([method, amount]) => {
                                    const percentage = totalPayments > 0 ? (amount / totalPayments) * 100 : 0;
                                    return (
                                        <div key={method}>
                                            <div className="flex items-center justify-between mb-1">
                                                <div className="flex items-center gap-2">
                                                    {paymentIcons[method]}
                                                    <span className="text-sm">{paymentLabels[method] || method}</span>
                                                </div>
                                                <span className="text-sm font-medium">{formatCurrency(amount)}</span>
                                            </div>
                                            <div className="h-2 rounded-full overflow-hidden" style={{ background: 'var(--bg-tertiary)' }}>
                                                <div
                                                    className="h-full rounded-full transition-all"
                                                    style={{
                                                        width: `${percentage}%`,
                                                        background: method === 'cash' ? '#10b981' :
                                                            method === 'card' ? '#6366f1' :
                                                                method === 'transfer' ? '#f59e0b' : '#8b5cf6'
                                                    }}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="py-8 text-center text-muted">
                                <CreditCard size={48} className="mx-auto mb-4 opacity-50" />
                                <p>Belum ada data pembayaran</p>
                            </div>
                        )}
                    </CardBody>
                </Card>

                {/* Quick Stats */}
                <Card>
                    <CardHeader>
                        <CardTitle>Ringkasan</CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="space-y-4">
                            <div className="flex justify-between items-center py-2" style={{ borderBottom: '1px solid var(--border-primary)' }}>
                                <span className="text-muted">Periode</span>
                                <Badge variant="primary">
                                    {period === 'today' ? 'Hari Ini' :
                                        period === 'week' ? 'Minggu Ini' :
                                            period === 'month' ? 'Bulan Ini' : 'Tahun Ini'}
                                </Badge>
                            </div>
                            <div className="flex justify-between items-center py-2" style={{ borderBottom: '1px solid var(--border-primary)' }}>
                                <span className="text-muted">Total Pendapatan</span>
                                <span className="font-bold" style={{ color: '#10b981' }}>{formatCurrency(stats.revenue)}</span>
                            </div>
                            <div className="flex justify-between items-center py-2" style={{ borderBottom: '1px solid var(--border-primary)' }}>
                                <span className="text-muted">Jumlah Transaksi</span>
                                <span className="font-bold">{stats.transactions}</span>
                            </div>
                            <div className="flex justify-between items-center py-2" style={{ borderBottom: '1px solid var(--border-primary)' }}>
                                <span className="text-muted">Rata-rata per Order</span>
                                <span className="font-bold">{formatCurrency(stats.avg_order)}</span>
                            </div>
                            <div className="flex justify-between items-center py-2">
                                <span className="text-muted">Item Terjual</span>
                                <span className="font-bold">{stats.items_sold}</span>
                            </div>
                        </div>
                    </CardBody>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
