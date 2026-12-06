import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { AreaChart, BarRow, Button, Card, CardBody, CardHeader, CardTitle, DonutChart, EmptyState, FilterChips, Input, PageHeader, Stagger, StatCard } from '@/Components/ui';
import type { ChartPoint, DonutDatum } from '@/Components/ui/charts';
import {
    BarChart3,
    Bike,
    Building2,
    CalendarRange,
    CircleDollarSign,
    Download,
    Flame,
    Package,
    Receipt,
    ShoppingBag,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { formatCompact, formatCurrency, formatCurrencyCompact, formatDate, formatNumber, orderTypeLabel, paymentMethodLabel, percentChange } from '@/lib/format';

interface Summary {
    revenue: number;
    transactions: number;
    avg_order: number;
    items_sold: number;
    expenses: number;
    discounts: number;
}

interface ReportsIndexProps {
    stats: Summary;
    previous: Summary;
    topProducts: Array<{ id: number; name: string; sold: number; revenue: number }>;
    paymentBreakdown: Record<string, number>;
    dailyRevenue: Array<{ date: string; revenue: number; transactions: number }>;
    orderTypes: Array<{ type: string; count: number; revenue: number }>;
    pnl?: {
        gross_sales: number;
        discounts: number;
        loyalty_discounts: number;
        refunds: number;
        refund_count: number;
        net_sales: number;
        cogs: number;
        gross_profit: number;
        gross_margin: number;
        expenses: number;
        channel_commissions?: number;
        net_profit: number;
        tax_collected: number;
        service_charge_collected: number;
    };
    channelBreakdown?: Array<{
        channel: string;
        count: number;
        revenue: number;
        commission: number;
    }>;
    audit?: {
        refund_count: number;
        refund_total: number;
        cancelled_count: number;
        cancelled_total: number;
        discounted_orders_count: number;
        recent_exceptions: Array<{
            id: number;
            order_number: string;
            payment_status: string;
            total: number;
            cashier: string;
            reason: string;
            created_at: string;
        }>;
    };
    period: string;
    range: { from: string; to: string };
}

const presets = [
    { value: 'today', label: 'Hari ini' },
    { value: 'yesterday', label: 'Kemarin' },
    { value: '7days', label: '7 hari' },
    { value: 'month', label: 'Bulan ini' },
    { value: '30days', label: '30 hari' },
    { value: 'year', label: 'Tahun ini' },
];

const presetSuffix: Record<string, string> = {
    today: 'vs kemarin',
    yesterday: 'vs sehari sebelumnya',
    week: 'vs minggu lalu',
    '7days': 'vs 7 hari lalu',
    month: 'vs periode lalu',
    '30days': 'vs 30 hari lalu',
    year: 'vs periode lalu',
    custom: 'vs periode sebelumnya',
};

const paymentColors: Record<string, string> = {
    cash: '#10b981',
    qris: '#6366f1',
    card: '#f59e0b',
    transfer: '#06b6d4',
    other: '#94a3b8',
};

const typeColors: Record<string, string> = {
    dine_in: '#6366f1',
    takeaway: '#f59e0b',
    delivery: '#10b981',
};

const delta = (current: number, previous: number, suffix: string) => {
    const pct = percentChange(current, previous);
    if (pct === null) return null;
    return { value: pct, type: (pct > 0.05 ? 'up' : pct < -0.05 ? 'down' : 'flat') as 'up' | 'down' | 'flat', suffix };
};

const shortDate = (iso: string) => formatDate(iso, { day: 'numeric', month: 'short' });

/** Collapse a long daily series so the chart stays readable. */
function bucketSeries(days: ReportsIndexProps['dailyRevenue']): ChartPoint[] {
    if (days.length <= 45) {
        return days.map((d) => ({ label: shortDate(d.date), value: d.revenue, sub: `${d.transactions} transaksi` }));
    }
    const byMonth = days.length > 120;
    const groups = new Map<string, { label: string; value: number; tx: number }>();
    days.forEach((d, i) => {
        const key = byMonth ? d.date.slice(0, 7) : String(Math.floor(i / 7));
        const label = byMonth ? formatDate(d.date, { month: 'short', year: '2-digit' }) : `${shortDate(d.date)}+`;
        const g = groups.get(key) ?? { label, value: 0, tx: 0 };
        g.value += d.revenue;
        g.tx += d.transactions;
        groups.set(key, g);
    });
    return [...groups.values()].map((g) => ({ label: g.label, value: g.value, sub: `${g.tx} transaksi` }));
}

export default function ReportsIndex({ stats, previous, topProducts, paymentBreakdown, dailyRevenue, orderTypes, pnl, channelBreakdown = [], audit, period, range }: ReportsIndexProps) {
    const [from, setFrom] = useState(range.from);
    const [to, setTo] = useState(range.to);

    const go = (params: Record<string, string>) => router.get('/reports', params, { preserveState: true, preserveScroll: true });

    const suffix = presetSuffix[period] ?? presetSuffix.custom;
    const exportHref = period === 'custom' ? `/export/sales?from=${range.from}&to=${range.to}` : `/export/sales?period=${period}`;
    const exportPnlHref = period === 'custom' ? `/export/pnl?from=${range.from}&to=${range.to}` : `/export/pnl?period=${period}`;

    const series = useMemo(() => bucketSeries(dailyRevenue), [dailyRevenue]);
    const bestDay = useMemo(() => dailyRevenue.reduce<(typeof dailyRevenue)[number] | null>((best, d) => (d.revenue > (best?.revenue ?? 0) ? d : best), null), [dailyRevenue]);
    const activeDays = dailyRevenue.filter((d) => d.revenue > 0).length;
    const profit = stats.revenue - stats.expenses;
    const prevProfit = previous.revenue - previous.expenses;

    const paymentData: DonutDatum[] = Object.entries(paymentBreakdown)
        .filter(([, v]) => v > 0)
        .map(([k, v]) => ({ label: paymentMethodLabel[k] ?? k, value: v, color: paymentColors[k] ?? paymentColors.other }));
    const paymentTotal = paymentData.reduce((s, d) => s + d.value, 0);

    const typeData: DonutDatum[] = orderTypes.map((t) => ({ label: orderTypeLabel[t.type] ?? t.type, value: t.revenue, color: typeColors[t.type] ?? '#94a3b8' }));
    const typeTotal = orderTypes.reduce((s, t) => s + t.count, 0);

    const maxSold = Math.max(1, ...topProducts.map((p) => p.sold));
    const isEmpty = stats.transactions === 0;
    const customChanged = from !== range.from || to !== range.to;

    return (
        <AuthenticatedLayout
            title="Laporan"
            header={
                <PageHeader
                    icon={<BarChart3 size={24} />}
                    title="Laporan penjualan"
                    subtitle={`${shortDate(range.from)}${range.from === range.to ? '' : ` – ${shortDate(range.to)}`} • hanya order lunas yang tidak dibatalkan`}
                    actions={
                        <div className="flex items-center gap-2">
                            <Link href="/reports/consolidated">
                                <Button variant="secondary" leftIcon={<Building2 size={16} />}>
                                    Laporan Cabang
                                </Button>
                            </Link>
                            <a href={exportHref}>
                                <Button variant="secondary" leftIcon={<Download size={18} />}>
                                    Ekspor CSV
                                </Button>
                            </a>
                        </div>
                    }
                />
            }
        >
            <Head title="Laporan" />

            <Card className="mb-6">
                <CardBody>
                    <div className="report-toolbar">
                        <FilterChips value={period === 'custom' || period === 'week' ? '' : period} onChange={(v) => v && go({ period: v })} options={presets} />
                        <div className="report-range">
                            <CalendarRange size={16} />
                            <Input type="date" aria-label="Dari tanggal" value={from} max={to} onChange={(e) => setFrom(e.target.value)} />
                            <span>–</span>
                            <Input type="date" aria-label="Sampai tanggal" value={to} min={from} onChange={(e) => setTo(e.target.value)} />
                            <Button size="sm" variant={period === 'custom' ? 'primary' : 'secondary'} disabled={!from || !to || (!customChanged && period === 'custom')} onClick={() => go({ from, to })}>
                                Terapkan
                            </Button>
                        </div>
                    </div>
                </CardBody>
            </Card>

            <Stagger className="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
                <StatCard label="Pendapatan" count={stats.revenue} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="success" change={delta(stats.revenue, previous.revenue, suffix)} />
                <StatCard label="Transaksi" count={stats.transactions} icon={<Receipt size={22} />} iconColor="primary" change={delta(stats.transactions, previous.transactions, suffix)} />
                <StatCard label="Rata-rata order" count={stats.avg_order} format={formatCurrency} icon={<TrendingUp size={22} />} iconColor="warning" change={delta(stats.avg_order, previous.avg_order, suffix)} />
                <StatCard label="Item terjual" count={stats.items_sold} icon={<ShoppingBag size={22} />} iconColor="primary" change={delta(stats.items_sold, previous.items_sold, suffix)} />
                <StatCard label="Pengeluaran" count={stats.expenses} format={formatCurrency} icon={<Wallet size={22} />} iconColor="danger" change={delta(stats.expenses, previous.expenses, suffix)} hint={stats.discounts > 0 ? `Diskon diberikan ${formatCurrency(stats.discounts)}` : undefined} />
                <StatCard label="Estimasi laba kas" count={profit} format={formatCurrency} icon={<Flame size={22} />} iconColor={profit >= 0 ? 'success' : 'danger'} change={delta(profit, prevProfit, suffix)} hint="pendapatan − pengeluaran" />
            </Stagger>

            {isEmpty ? (
                <Card>
                    <EmptyState icon={<BarChart3 size={30} />} title="Belum ada penjualan" description="Tidak ada order lunas pada periode ini. Coba pilih rentang tanggal lain." />
                </Card>
            ) : (
                <>
                    <Card className="mb-6">
                        <CardHeader>
                            <CardTitle>Tren pendapatan</CardTitle>
                            {bestDay && (
                                <span className="text-sm text-muted">
                                    Hari terbaik: <strong style={{ color: 'var(--text-primary)' }}>{shortDate(bestDay.date)}</strong> • {formatCurrencyCompact(bestDay.revenue)}
                                </span>
                            )}
                        </CardHeader>
                        <CardBody>
                            <AreaChart data={series} height={280} color="#10b981" formatValue={formatCurrency} formatTick={formatCompact} />
                            <div className="report-insights">
                                <div>
                                    <small>Rata-rata per hari aktif</small>
                                    <strong>{formatCurrency(activeDays ? stats.revenue / activeDays : 0)}</strong>
                                </div>
                                <div>
                                    <small>Hari berjualan</small>
                                    <strong>
                                        {activeDays} / {dailyRevenue.length}
                                    </strong>
                                </div>
                                <div>
                                    <small>Transaksi per hari aktif</small>
                                    <strong>{activeDays ? (stats.transactions / activeDays).toFixed(1) : '0'}</strong>
                                </div>
                            </div>
                        </CardBody>
                    </Card>

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Metode pembayaran</CardTitle>
                            </CardHeader>
                            <CardBody>
                                <div className="report-donut">
                                    <DonutChart data={paymentData} centerLabel={formatCurrencyCompact(paymentTotal)} centerSub="diterima" />
                                    <ul className="report-legend">
                                        {paymentData.map((d) => (
                                            <li key={d.label}>
                                                <i style={{ background: d.color }} />
                                                <span>{d.label}</span>
                                                <strong>{formatCurrency(d.value)}</strong>
                                                <small>{paymentTotal ? ((d.value / paymentTotal) * 100).toFixed(0) : 0}%</small>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </CardBody>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Tipe order</CardTitle>
                            </CardHeader>
                            <CardBody>
                                <div className="report-donut">
                                    <DonutChart data={typeData} centerLabel={formatNumber(typeTotal)} centerSub="order" />
                                    <ul className="report-legend">
                                        {orderTypes.map((t) => (
                                            <li key={t.type}>
                                                <i style={{ background: typeColors[t.type] ?? '#94a3b8' }} />
                                                <span>{orderTypeLabel[t.type] ?? t.type}</span>
                                                <strong>{formatCurrency(t.revenue)}</strong>
                                                <small>{t.count} order</small>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </CardBody>
                        </Card>
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle>
                                <Package size={18} style={{ display: 'inline', verticalAlign: '-3px', marginRight: 8 }} />
                                Produk terlaris
                            </CardTitle>
                            <span className="text-xs text-muted">10 teratas berdasarkan jumlah terjual</span>
                        </CardHeader>
                        <CardBody>
                            {topProducts.length === 0 ? (
                                <p className="text-muted text-sm">Belum ada data produk.</p>
                            ) : (
                                <div className="space-y-3">
                                    {topProducts.map((p, i) => (
                                        <BarRow
                                            key={`${p.id}-${p.name}`}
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
                                            color={i === 0 ? 'var(--color-warning-500)' : 'var(--color-primary-500)'}
                                        />
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {pnl && (
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
                            <Card>
                                <CardHeader>
                                    <CardTitle>Laporan Laba Rugi (P&amp;L) &amp; Pajak</CardTitle>
                                    <a href={exportPnlHref}>
                                        <Button size="sm" variant="secondary" leftIcon={<Download size={14} />}>
                                            Ekspor P&amp;L
                                        </Button>
                                    </a>
                                </CardHeader>
                                <CardBody>
                                    <dl className="order-dl">
                                        <div>
                                            <dt>Penjualan kotor (Gross sales)</dt>
                                            <dd className="tabular-nums">{formatCurrency(pnl.gross_sales)}</dd>
                                        </div>
                                        <div>
                                            <dt>Diskon promo</dt>
                                            <dd className="tabular-nums text-danger">-{formatCurrency(pnl.discounts)}</dd>
                                        </div>
                                        {pnl.loyalty_discounts > 0 && (
                                            <div>
                                                <dt>Tukar poin loyalitas</dt>
                                                <dd className="tabular-nums text-danger">-{formatCurrency(pnl.loyalty_discounts)}</dd>
                                            </div>
                                        )}
                                        <div>
                                            <dt>Penjualan bersih (Net sales)</dt>
                                            <dd className="font-semibold tabular-nums">{formatCurrency(pnl.net_sales)}</dd>
                                        </div>
                                        <div>
                                            <dt>HPP / COGS</dt>
                                            <dd className="tabular-nums text-danger">-{formatCurrency(pnl.cogs)}</dd>
                                        </div>
                                        <div>
                                            <dt>Laba kotor (Margin {pnl.gross_margin}%)</dt>
                                            <dd className="font-semibold tabular-nums">{formatCurrency(pnl.gross_profit)}</dd>
                                        </div>
                                        <div>
                                            <dt>Biaya operasional</dt>
                                            <dd className="tabular-nums text-danger">-{formatCurrency(pnl.expenses)}</dd>
                                        </div>
                                        {(pnl.channel_commissions ?? 0) > 0 && (
                                            <div>
                                                <dt>Komisi channel delivery</dt>
                                                <dd className="tabular-nums text-danger">-{formatCurrency(pnl.channel_commissions ?? 0)}</dd>
                                            </div>
                                        )}
                                        <div className="is-total">
                                            <dt>Laba bersih (Net profit)</dt>
                                            <dd className="tabular-nums" style={{ color: pnl.net_profit >= 0 ? 'var(--color-success-500)' : 'var(--color-danger-500)' }}>
                                                {formatCurrency(pnl.net_profit)}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>Pajak terkumpul (PPN / PB1)</dt>
                                            <dd className="tabular-nums">{formatCurrency(pnl.tax_collected)}</dd>
                                        </div>
                                        <div>
                                            <dt>Service charge terkumpul</dt>
                                            <dd className="tabular-nums">{formatCurrency(pnl.service_charge_collected)}</dd>
                                        </div>
                                    </dl>
                                </CardBody>
                            </Card>

                            {audit && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle>Audit Void, Refund &amp; Diskon</CardTitle>
                                    </CardHeader>
                                    <CardBody>
                                        <div className="grid grid-cols-3 gap-3 mb-4">
                                            <div className="p-3 rounded-lg border" style={{ borderColor: 'var(--border-color)' }}>
                                                <p className="text-xs text-muted">Refund</p>
                                                <strong className="tabular-nums">{audit.refund_count}×</strong>
                                                <p className="text-xs text-muted tabular-nums">{formatCurrency(audit.refund_total)}</p>
                                            </div>
                                            <div className="p-3 rounded-lg border" style={{ borderColor: 'var(--border-color)' }}>
                                                <p className="text-xs text-muted">Void / Batal</p>
                                                <strong className="tabular-nums">{audit.cancelled_count}×</strong>
                                                <p className="text-xs text-muted tabular-nums">{formatCurrency(audit.cancelled_total)}</p>
                                            </div>
                                            <div className="p-3 rounded-lg border" style={{ borderColor: 'var(--border-color)' }}>
                                                <p className="text-xs text-muted">Order berdiskon</p>
                                                <strong className="tabular-nums">{audit.discounted_orders_count}×</strong>
                                                <p className="text-xs text-muted tabular-nums">{formatCurrency(pnl.discounts)}</p>
                                            </div>
                                        </div>

                                        {audit.recent_exceptions.length === 0 ? (
                                            <p className="text-sm text-muted">Tidak ada transaksi void atau refund pada periode ini.</p>
                                        ) : (
                                            <div className="space-y-2">
                                                {audit.recent_exceptions.map((ex) => (
                                                    <div key={ex.id} className="flex items-center justify-between gap-3 py-2 border-b text-sm" style={{ borderColor: 'var(--border-color)' }}>
                                                        <div className="min-w-0">
                                                            <strong>{ex.order_number}</strong> • <span className="text-muted">{ex.cashier}</span>
                                                            <p className="text-xs text-muted truncate">{ex.reason}</p>
                                                        </div>
                                                        <span className="font-semibold tabular-nums">{formatCurrency(ex.total)}</span>
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </CardBody>
                                </Card>
                            )}
                        </div>
                    )}

                    {channelBreakdown.length > 0 && (
                        <Card className="mt-6">
                            <CardHeader>
                                <CardTitle>
                                    <Bike size={18} className="title-icon" /> Performa Channel Delivery
                                </CardTitle>
                            </CardHeader>
                            <CardBody>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                    {channelBreakdown.map((ch) => (
                                        <div key={ch.channel} className="p-3 rounded-lg border" style={{ borderColor: 'var(--border-color)' }}>
                                            <div className="flex items-center justify-between mb-1">
                                                <strong className="capitalize">{ch.channel}</strong>
                                                <span className="text-xs text-muted">{formatNumber(ch.count)} order</span>
                                            </div>
                                            <p className="text-base font-semibold tabular-nums">{formatCurrency(ch.revenue)}</p>
                                            <p className="text-xs text-danger tabular-nums">Komisi: -{formatCurrency(ch.commission)}</p>
                                        </div>
                                    ))}
                                </div>
                            </CardBody>
                        </Card>
                    )}
                </>
            )}
        </AuthenticatedLayout>
    );
}
