import React, { useMemo } from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Avatar, BarChart, BarRow, Card, CardBody, CardHeader, CardTitle, DonutChart, EmptyState, PageHeader, Stagger, StatCard } from '@/Components/ui';
import type { DonutDatum } from '@/Components/ui/charts';
import { Activity, BarChart3, CircleDollarSign, Clock, CreditCard, Crown, Layers, Package, Receipt, Repeat, UserPlus, Users } from 'lucide-react';
import { formatCompact, formatCurrency, formatCurrencyCompact, formatNumber, paymentMethodLabel, percentChange } from '@/lib/format';

interface AnalyticsIndexProps {
    revenueTrend: Array<{ month: string; revenue: number; orders: number }>;
    topProducts: Array<{ name: string; sold: number; revenue: number }>;
    salesByHour: Array<{ hour: string; orders: number; revenue: number }>;
    heatmap: number[][];
    headline: { revenue: number; orders: number; previous_revenue: number; previous_orders: number };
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

const palette = ['#0d9488', '#3b82f6', '#f59e0b', '#ec4899', '#06b6d4', '#8b5cf6', '#f97316', '#94a3b8'];
const days = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const change = (current: number, previous: number) => {
    const pct = percentChange(current, previous);
    if (pct === null) return null;
    return { value: pct, type: (pct > 0.05 ? 'up' : pct < -0.05 ? 'down' : 'flat') as 'up' | 'down' | 'flat', suffix: 'vs 30 hari sebelumnya' };
};

export default function AnalyticsIndex({ revenueTrend, topProducts, salesByHour, heatmap, headline, salesByCategory, paymentMethods, customerInsights, employeePerformance }: AnalyticsIndexProps) {
    const trend = revenueTrend.map((r) => ({ label: r.month.split(' ')[0], value: r.revenue, sub: `${r.month} • ${r.orders} order` }));
    const hasTrend = revenueTrend.some((r) => r.revenue > 0);

    const peakHour = salesByHour.reduce((best, h) => (h.orders > best.orders ? h : best), salesByHour[0] ?? { hour: '-', orders: 0, revenue: 0 });
    const hourData = salesByHour.map((h) => ({
        label: h.hour.slice(0, 2),
        value: h.orders,
        sub: `${h.hour} • ${formatCurrency(h.revenue)}`,
        color: h.hour === peakHour.hour && h.orders > 0 ? 'var(--color-success-500)' : undefined,
    }));

    const heatMax = useMemo(() => Math.max(1, ...heatmap.flat()), [heatmap]);
    const heatTotal = heatmap.flat().reduce((s, n) => s + n, 0);
    const hourLabels = salesByHour.map((h) => h.hour.slice(0, 2));

    const categoryData: DonutDatum[] = salesByCategory.map((c, i) => ({ label: c.category, value: c.revenue, color: palette[i % palette.length] }));
    const categoryTotal = salesByCategory.reduce((s, c) => s + c.revenue, 0);

    const paymentData: DonutDatum[] = paymentMethods.map((p, i) => ({ label: paymentMethodLabel[p.method] ?? p.method, value: p.amount, color: palette[i % palette.length] }));
    const paymentTotal = paymentMethods.reduce((s, p) => s + p.amount, 0);

    const maxSold = Math.max(1, ...topProducts.map((p) => p.sold));
    const maxEmp = Math.max(1, ...employeePerformance.map((e) => e.revenue));

    return (
        <AuthenticatedLayout
            title="Analitik"
            header={<PageHeader icon={<BarChart3 size={24} />} title="Analitik" subtitle="Analisis mendalam performa bisnis — hanya order lunas yang tidak dibatalkan" />}
        >
            <Head title="Analitik" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Pendapatan 30 hari" count={headline.revenue} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="success" change={change(headline.revenue, headline.previous_revenue)} />
                <StatCard label="Order 30 hari" count={headline.orders} icon={<Receipt size={22} />} iconColor="primary" change={change(headline.orders, headline.previous_orders)} />
                <StatCard label="Pelanggan baru" count={customerInsights.new_customers} icon={<UserPlus size={22} />} iconColor="warning" hint="30 hari terakhir" />
                <StatCard label="Pelanggan kembali" count={customerInsights.returning_customers} icon={<Repeat size={22} />} iconColor="primary" hint={`${customerInsights.avg_orders_per_customer} order / pelanggan`} />
            </Stagger>

            <Card className="mb-6">
                <CardHeader>
                    <CardTitle>
                        <Activity size={18} className="title-icon" /> Tren pendapatan 12 bulan
                    </CardTitle>
                    <span className="text-sm text-muted">Rata-rata order {formatCurrency(customerInsights.avg_order_value)}</span>
                </CardHeader>
                <CardBody>
                    {hasTrend ? (
                        <BarChart data={trend} height={260} formatValue={formatCurrency} highlightMax />
                    ) : (
                        <EmptyState icon={<BarChart3 size={28} />} title="Belum ada data" description="Tren akan muncul setelah ada transaksi." />
                    )}
                </CardBody>
            </Card>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Clock size={18} className="title-icon" /> Jam tersibuk
                        </CardTitle>
                        <span className="text-sm text-muted">
                            {peakHour.orders > 0 ? (
                                <>
                                    Puncak <strong style={{ color: 'var(--text-primary)' }}>{peakHour.hour}</strong> • {peakHour.orders} order
                                </>
                            ) : (
                                '30 hari terakhir'
                            )}
                        </span>
                    </CardHeader>
                    <CardBody>
                        <BarChart data={hourData} height={220} formatValue={(n) => `${formatNumber(n)} order`} />
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Layers size={18} className="title-icon" /> Peta panas hari × jam
                        </CardTitle>
                        <span className="text-sm text-muted">{formatNumber(heatTotal)} order • 30 hari</span>
                    </CardHeader>
                    <CardBody>
                        <div className="heatmap" role="img" aria-label="Peta panas jumlah order per hari dan jam">
                            <div className="heatmap-row heatmap-head">
                                <span />
                                {hourLabels.map((h, i) => (
                                    <span key={h} className="heatmap-hour">
                                        {i % 2 === 0 ? h : ''}
                                    </span>
                                ))}
                            </div>
                            {heatmap.map((row, d) => (
                                <div key={days[d]} className="heatmap-row">
                                    <span className="heatmap-day">{days[d]}</span>
                                    {row.map((n, h) => (
                                        <span
                                            key={h}
                                            className="heatmap-cell"
                                            title={`${days[d]} ${hourLabels[h]}:00 — ${n} order`}
                                            style={{ ['--heat' as string]: n / heatMax, animationDelay: `${(d * 15 + h) * 6}ms` } as React.CSSProperties}
                                        />
                                    ))}
                                </div>
                            ))}
                        </div>
                        <div className="heatmap-legend">
                            <small>Sepi</small>
                            <i />
                            <small>Ramai</small>
                        </div>
                    </CardBody>
                </Card>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Crown size={18} className="title-icon" /> Produk terlaris
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        {topProducts.length === 0 ? (
                            <p className="text-muted text-sm">Belum ada penjualan.</p>
                        ) : (
                            <div className="space-y-3">
                                {topProducts.map((p, i) => (
                                    <BarRow
                                        key={p.name}
                                        index={i}
                                        label={
                                            <span className="flex items-center gap-3">
                                                <span className="rank-chip">{i + 1}</span>
                                                {p.name}
                                            </span>
                                        }
                                        value={p.sold}
                                        max={maxSold}
                                        sub={`${formatNumber(p.sold)} terjual`}
                                        right={formatCurrency(p.revenue)}
                                        color={i === 0 ? 'var(--color-primary-500)' : 'var(--color-slate-500)'}
                                    />
                                ))}
                            </div>
                        )}
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Package size={18} className="title-icon" /> Penjualan per kategori
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        {categoryData.length === 0 ? (
                            <p className="text-muted text-sm">Belum ada penjualan.</p>
                        ) : (
                            <div className="report-donut">
                                <DonutChart data={categoryData} centerLabel={formatCurrencyCompact(categoryTotal)} centerSub="total" />
                                <ul className="report-legend">
                                    {salesByCategory.map((c, i) => (
                                        <li key={c.category}>
                                            <i style={{ background: palette[i % palette.length] }} />
                                            <span>{c.category}</span>
                                            <strong>{formatCurrency(c.revenue)}</strong>
                                            <small>{c.percentage}%</small>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </CardBody>
                </Card>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <CreditCard size={18} className="title-icon" /> Metode pembayaran
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        {paymentData.length === 0 ? (
                            <p className="text-muted text-sm">Belum ada pembayaran.</p>
                        ) : (
                            <div className="report-donut">
                                <DonutChart data={paymentData} centerLabel={formatCurrencyCompact(paymentTotal)} centerSub="diterima" />
                                <ul className="report-legend">
                                    {paymentMethods.map((p, i) => (
                                        <li key={p.method}>
                                            <i style={{ background: palette[i % palette.length] }} />
                                            <span>{paymentMethodLabel[p.method] ?? p.method}</span>
                                            <strong>{formatCurrency(p.amount)}</strong>
                                            <small>{formatCompact(p.count)} transaksi</small>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Users size={18} className="title-icon" /> Performa karyawan
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        {employeePerformance.length === 0 ? (
                            <p className="text-muted text-sm">Belum ada transaksi per karyawan.</p>
                        ) : (
                            <div className="space-y-3">
                                {employeePerformance.map((e, i) => (
                                    <BarRow
                                        key={e.name}
                                        index={i}
                                        label={
                                            <span className="flex items-center gap-3">
                                                <Avatar size="sm" fallback={e.name} />
                                                {e.name}
                                            </span>
                                        }
                                        value={e.revenue}
                                        max={maxEmp}
                                        sub={`${formatNumber(e.orders)} order`}
                                        right={formatCurrency(e.revenue)}
                                        color={i === 0 ? 'var(--color-primary-500)' : 'var(--color-slate-500)'}
                                    />
                                ))}
                            </div>
                        )}
                    </CardBody>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
