import React from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge } from '@/Components/ui';
import { BarChart3, TrendingUp, Users, Clock, ShoppingCart, CreditCard, Package, Star } from 'lucide-react';

interface AnalyticsIndexProps {
    revenueTrend: Array<{ month: string; revenue: number; orders: number }>;
    topProducts: Array<{ name: string; sold: number; revenue: number }>;
    salesByHour: Array<{ hour: string; orders: number; revenue: number }>;
    salesByCategory: Array<{ category: string; revenue: number; percentage: number }>;
    paymentMethods: Array<{ method: string; count: number; amount: number }>;
    customerInsights: {
        new_customers: number;
        returning_customers: number;
        avg_order_value: number;
        avg_orders_per_customer: number;
    };
    employeePerformance: Array<{ name: string; orders: number; revenue: number }>;
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const formatNumber = (num: number) => new Intl.NumberFormat('id-ID').format(num);

export default function AnalyticsIndex({
    revenueTrend,
    topProducts,
    salesByHour,
    salesByCategory,
    paymentMethods,
    customerInsights,
    employeePerformance,
}: AnalyticsIndexProps) {

    const maxRevenue = Math.max(...revenueTrend.map(r => r.revenue)) || 1;
    const maxHourlyOrders = Math.max(...salesByHour.map(s => s.orders)) || 1;

    const categoryColors = ['#6366f1', '#10b981', '#f59e0b', '#ec4899', '#8b5cf6'];
    const paymentColors = ['#10b981', '#3b82f6', '#f59e0b', '#8b5cf6'];

    return (
        <AuthenticatedLayout
            title="Analytics"
            header={
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '48px',
                        height: '48px',
                        background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                        borderRadius: '12px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        color: 'white'
                    }}>
                        <BarChart3 size={24} />
                    </div>
                    <div>
                        <h1 className="page-title">Analytics</h1>
                        <p className="page-subtitle">Analisis mendalam performa bisnis</p>
                    </div>
                </div>
            }
        >
            <Head title="Analytics" />

            {/* Revenue Trend Chart */}
            <Card className="mb-6">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <TrendingUp size={20} /> Tren Pendapatan (12 Bulan)
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <div className="flex items-end gap-2" style={{ height: '200px' }}>
                        {revenueTrend.map((item, idx) => (
                            <div key={idx} className="flex-1 flex flex-col items-center">
                                <div
                                    className="w-full rounded-t transition-all hover:opacity-80"
                                    style={{
                                        height: `${(item.revenue / maxRevenue) * 160}px`,
                                        background: `linear-gradient(180deg, #6366f1, #8b5cf6)`,
                                        minHeight: '20px'
                                    }}
                                    title={`${formatCurrency(item.revenue)}\n${item.orders} orders`}
                                />
                                <span className="text-xs text-muted mt-2 transform -rotate-45 origin-top-left">
                                    {item.month.split(' ')[0]}
                                </span>
                            </div>
                        ))}
                    </div>
                </CardBody>
            </Card>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                {/* Top Products */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Star size={20} /> Produk Terlaris
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="space-y-3">
                            {topProducts.map((product, idx) => (
                                <div key={idx} className="flex items-center gap-3">
                                    <span
                                        className="w-8 h-8 rounded-full flex items-center justify-center text-white font-bold text-sm"
                                        style={{ background: categoryColors[idx % categoryColors.length] }}
                                    >
                                        {idx + 1}
                                    </span>
                                    <div className="flex-1">
                                        <p className="font-medium text-sm">{product.name}</p>
                                        <div className="flex justify-between text-xs text-muted">
                                            <span>{product.sold} terjual</span>
                                            <span className="font-medium" style={{ color: '#10b981' }}>
                                                {formatCurrency(product.revenue)}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </CardBody>
                </Card>

                {/* Sales by Category */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Package size={20} /> Penjualan per Kategori
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="space-y-3">
                            {salesByCategory.map((cat, idx) => (
                                <div key={idx}>
                                    <div className="flex justify-between mb-1">
                                        <span className="text-sm font-medium">{cat.category}</span>
                                        <span className="text-sm text-muted">{cat.percentage}%</span>
                                    </div>
                                    <div className="h-3 rounded-full overflow-hidden" style={{ background: 'var(--bg-tertiary)' }}>
                                        <div
                                            className="h-full rounded-full transition-all"
                                            style={{
                                                width: `${cat.percentage}%`,
                                                background: categoryColors[idx % categoryColors.length]
                                            }}
                                        />
                                    </div>
                                    <p className="text-xs text-muted mt-1">{formatCurrency(cat.revenue)}</p>
                                </div>
                            ))}
                        </div>
                    </CardBody>
                </Card>
            </div>

            {/* Sales by Hour */}
            <Card className="mb-6">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Clock size={20} /> Penjualan per Jam
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <div className="flex items-end gap-1" style={{ height: '120px' }}>
                        {salesByHour.map((item, idx) => (
                            <div key={idx} className="flex-1 flex flex-col items-center">
                                <div
                                    className="w-full rounded-t transition-all hover:opacity-80"
                                    style={{
                                        height: `${(item.orders / maxHourlyOrders) * 100}px`,
                                        background: item.orders > maxHourlyOrders * 0.7 ? '#10b981' :
                                            item.orders > maxHourlyOrders * 0.4 ? '#f59e0b' : '#6b7280',
                                        minHeight: '5px'
                                    }}
                                    title={`${item.hour}\n${item.orders} orders\n${formatCurrency(item.revenue)}`}
                                />
                                <span className="text-xs text-muted mt-1">
                                    {item.hour.split(':')[0]}
                                </span>
                            </div>
                        ))}
                    </div>
                </CardBody>
            </Card>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                {/* Payment Methods */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <CreditCard size={20} /> Metode Pembayaran
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="space-y-3">
                            {paymentMethods.map((pm, idx) => (
                                <div
                                    key={idx}
                                    className="flex items-center justify-between p-3 rounded-lg"
                                    style={{ background: `${paymentColors[idx]}15` }}
                                >
                                    <div className="flex items-center gap-2">
                                        <div
                                            className="w-3 h-3 rounded-full"
                                            style={{ background: paymentColors[idx] }}
                                        />
                                        <span className="font-medium">{pm.method}</span>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-semibold">{formatCurrency(pm.amount)}</p>
                                        <p className="text-xs text-muted">{pm.count}x</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </CardBody>
                </Card>

                {/* Customer Insights */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Users size={20} /> Insight Pelanggan
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="grid grid-cols-2 gap-4">
                            <div className="p-3 rounded-lg text-center" style={{ background: 'rgba(16, 185, 129, 0.1)' }}>
                                <p className="text-2xl font-bold" style={{ color: '#10b981' }}>{customerInsights.new_customers}</p>
                                <p className="text-xs text-muted">Pelanggan Baru</p>
                            </div>
                            <div className="p-3 rounded-lg text-center" style={{ background: 'rgba(99, 102, 241, 0.1)' }}>
                                <p className="text-2xl font-bold" style={{ color: '#6366f1' }}>{customerInsights.returning_customers}</p>
                                <p className="text-xs text-muted">Pelanggan Kembali</p>
                            </div>
                            <div className="p-3 rounded-lg text-center" style={{ background: 'rgba(245, 158, 11, 0.1)' }}>
                                <p className="text-lg font-bold" style={{ color: '#f59e0b' }}>{formatCurrency(customerInsights.avg_order_value)}</p>
                                <p className="text-xs text-muted">Rata-rata Order</p>
                            </div>
                            <div className="p-3 rounded-lg text-center" style={{ background: 'rgba(139, 92, 246, 0.1)' }}>
                                <p className="text-2xl font-bold" style={{ color: '#8b5cf6' }}>{customerInsights.avg_orders_per_customer}</p>
                                <p className="text-xs text-muted">Order/Pelanggan</p>
                            </div>
                        </div>
                    </CardBody>
                </Card>

                {/* Employee Performance */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Users size={20} /> Performa Karyawan
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="space-y-3">
                            {employeePerformance.map((emp, idx) => (
                                <div
                                    key={idx}
                                    className="flex items-center justify-between p-3 rounded-lg"
                                    style={{ background: 'var(--bg-tertiary)' }}
                                >
                                    <div className="flex items-center gap-3">
                                        <div
                                            className="w-10 h-10 rounded-full flex items-center justify-center text-white font-bold"
                                            style={{ background: categoryColors[idx] }}
                                        >
                                            {emp.name.charAt(0)}
                                        </div>
                                        <span className="font-medium">{emp.name}</span>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-semibold" style={{ color: '#10b981' }}>{formatCurrency(emp.revenue)}</p>
                                        <p className="text-xs text-muted">{emp.orders} orders</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </CardBody>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
