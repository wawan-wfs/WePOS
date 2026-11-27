import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Avatar, Badge, Button, Card, CardBody, CardHeader, CardTitle, DonutChart, EmptyState, PageHeader, Stagger, StatCard, Table } from '@/Components/ui';
import type { DonutDatum } from '@/Components/ui/charts';
import { ArrowDownCircle, ArrowLeft, ArrowUpCircle, Banknote, CircleDollarSign, Clock, Eye, Receipt, Scale, ShoppingBag } from 'lucide-react';
import { useNow } from '@/hooks/useMotion';
import { formatCurrency, formatCurrencyCompact, formatDateTime, orderStatusMeta, paymentMethodLabel, paymentStatusMeta, timeAgo } from '@/lib/format';
import { DifferenceBadge, formatDuration } from '@/Components/ShiftBits';
import type { Shift, CashDrawerLog } from '@/types';

interface ShiftOrder {
    id: number;
    order_number: string;
    total: number;
    status: string;
    payment_status: string;
    methods: string[];
    created_at: string;
}

interface ShowShiftProps {
    shift: Shift;
    orders: ShiftOrder[];
    stats: {
        total_orders: number;
        completed_orders: number;
        cancelled_orders: number;
        total_sales: number;
        payment_breakdown: Record<string, number>;
        cash_sales: number;
        cash_in: number;
        cash_out: number;
        expected_cash: number;
        recognized_sales?:number;
        credit_sales?:{recognized_credit_sales_minor:number;voided_gross_minor:number;outstanding_minor:number;cash_deposit_minor:number;noncash_deposit_minor:number;recognized_credit_orders:number;drawer:{cash_in_minor:number;cash_out_minor:number}};
    };
}

const methodColors: Record<string, string> = { cash: '#10b981', qris: '#6366f1', card: '#f59e0b', transfer: '#06b6d4', other: '#94a3b8' };

export default function ShowShift({ shift, orders, stats }: ShowShiftProps) {
    const now = useNow(30_000);
    const isOpen = shift.status === 'open';
    const counted = shift.closing_cash !== null && shift.closing_cash !== undefined ? Number(shift.closing_cash) : null;

    const breakdown: DonutDatum[] = Object.entries(stats.payment_breakdown)
        .filter(([, v]) => v > 0)
        .map(([k, v]) => ({ label: paymentMethodLabel[k] ?? k, value: v, color: methodColors[k] ?? methodColors.other }));
    const breakdownTotal = breakdown.reduce((s, d) => s + d.value, 0);

    const cashLogColumns = [
        {
            key: 'type',
            header: 'Tipe',
            render: (log: CashDrawerLog) => (
                <Badge variant={log.type === 'cash_in' ? 'success' : 'danger'}>
                    {log.type === 'cash_in' ? 'Kas masuk' : 'Kas keluar'}
                </Badge>
            ),
        },
        {
            key: 'amount',
            header: 'Jumlah',
            render: (log: CashDrawerLog) => (
                <span className="font-semibold tabular-nums" style={{ color: log.type === 'cash_in' ? 'var(--color-success-500)' : 'var(--color-danger-500)' }}>
                    {log.type === 'cash_in' ? '+' : '−'}
                    {formatCurrency(log.amount)}
                </span>
            ),
        },
        { key: 'reason', header: 'Alasan', render: (log: CashDrawerLog) => log.reason },
        { key: 'user', header: 'Oleh', render: (log: CashDrawerLog) => log.user?.name || '—' },
        { key: 'time', header: 'Waktu', render: (log: CashDrawerLog) => <span className="text-sm text-muted">{formatDateTime(log.created_at)}</span> },
    ];

    const orderColumns = [
        {
            key: 'order',
            header: 'Order',
            render: (o: ShiftOrder) => (
                <div>
                    <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                        {o.order_number}
                    </p>
                    <p className="text-xs text-muted">{timeAgo(o.created_at)}</p>
                </div>
            ),
        },
        {
            key: 'method',
            header: 'Bayar',
            render: (o: ShiftOrder) => <span className="text-sm">{o.methods.map((m) => paymentMethodLabel[m] ?? m).join(' + ') || '—'}</span>,
        },
        {
            key: 'status',
            header: 'Status',
            render: (o: ShiftOrder) => {
                const s = orderStatusMeta[o.status] ?? { label: o.status, variant: 'neutral' as const };
                const p = paymentStatusMeta[o.payment_status] ?? { label: o.payment_status, variant: 'neutral' as const };
                return (
                    <div className="flex flex-wrap gap-1">
                        <Badge variant={s.variant} dot>
                            {s.label}
                        </Badge>
                        <Badge variant={p.variant}>{p.label}</Badge>
                    </div>
                );
            },
        },
        {
            key: 'total',
            header: 'Total',
            className: 'text-right',
            render: (o: ShiftOrder) => <span className="font-bold tabular-nums">{formatCurrency(o.total)}</span>,
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (o: ShiftOrder) => (
                <Link href={`/orders/${o.id}`} onClick={(e) => e.stopPropagation()}>
                    <Button variant="ghost" size="sm" className="btn-icon" aria-label={`Detail ${o.order_number}`}>
                        <Eye size={16} />
                    </Button>
                </Link>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title={`Shift #${shift.id}`}
            header={
                <PageHeader
                    icon={<Clock size={24} />}
                    title={`Shift #${shift.id}`}
                    subtitle={`${shift.user?.name ?? '—'} • ${formatDateTime(shift.opened_at)}${shift.closed_at ? ` → ${formatDateTime(shift.closed_at)}` : ''}`}
                    actions={
                        <>
                            <Badge variant={isOpen ? 'success' : 'neutral'} dot>
                                {isOpen ? 'Aktif' : 'Selesai'} • {formatDuration(shift.opened_at, shift.closed_at, now)}
                            </Badge>
                            <Link href="/shifts">
                                <Button variant="secondary" leftIcon={<ArrowLeft size={18} />}>
                                    Kembali
                                </Button>
                            </Link>
                        </>
                    }
                />
            }
        >
            <Head title={`Shift #${shift.id}`} />

            {stats.credit_sales&&<section className="rounded-2xl border p-5 mb-6 space-y-4" aria-label="Rekonsiliasi kredit shift">
                <div className="flex flex-wrap justify-between gap-3"><div><p className="text-xs uppercase tracking-widest text-muted">WePOS by WFS Project · Shift evidence</p><h2 className="text-xl font-bold">Penjualan dan piutang shift</h2></div><div><p className="text-xs text-muted">Penjualan diakui (lunas + kredit)</p><strong className="text-xl">{formatCurrency(stats.recognized_sales??stats.total_sales)}</strong></div></div>
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">{[['Kredit aktif',stats.credit_sales.recognized_credit_sales_minor],['Sisa piutang',stats.credit_sales.outstanding_minor],['Uang muka nonkas',stats.credit_sales.noncash_deposit_minor],['Void kredit',stats.credit_sales.voided_gross_minor],['Kas kredit masuk',stats.credit_sales.drawer.cash_in_minor],['Kas kredit keluar',stats.credit_sales.drawer.cash_out_minor]].map(([label,value])=><div key={label} className="border rounded-xl p-3"><p className="text-sm text-muted">{label}</p><strong>{formatCurrency(Number(value)/100)}</strong></div>)}</div>
                <p className="text-xs text-muted">Status terkini order shift asal; collection bukan penjualan baru. Kas kredit sudah masuk log laci, bukan snapshot penutupan historis.</p>
            </section>}
            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Penjualan lunas" count={stats.total_sales} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="success" />
                <StatCard label="Transaksi lunas" count={orders.filter((o) => o.payment_status === 'paid' && o.status !== 'cancelled').length} icon={<Receipt size={22} />} iconColor="primary" hint={stats.cancelled_orders > 0 ? `${stats.cancelled_orders} dibatalkan` : undefined} />
                <StatCard label="Penjualan tunai" count={stats.cash_sales} format={formatCurrency} icon={<Banknote size={22} />} iconColor="warning" />
                <StatCard label="Order total" count={stats.total_orders} icon={<ShoppingBag size={22} />} iconColor="primary" hint={`${stats.completed_orders} selesai`} />
            </Stagger>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>
                            <Scale size={18} className="title-icon" /> Rekonsiliasi kas laci
                        </CardTitle>
                        {!isOpen && <DifferenceBadge value={shift.cash_difference} />}
                    </CardHeader>
                    <CardBody>
                        <dl className="recon">
                            <div>
                                <dt>Kas awal</dt>
                                <dd>{formatCurrency(shift.opening_cash)}</dd>
                            </div>
                            <div className="is-plus">
                                <dt>
                                    <ArrowUpCircle size={14} /> Penjualan tunai
                                </dt>
                                <dd>+{formatCurrency(stats.cash_sales)}</dd>
                            </div>
                            <div className="is-plus">
                                <dt>
                                    <ArrowUpCircle size={14} /> Kas masuk
                                </dt>
                                <dd>{stats.cash_in > 0 ? '+' : ''}{formatCurrency(stats.cash_in)}</dd>
                            </div>
                            <div className="is-minus">
                                <dt>
                                    <ArrowDownCircle size={14} /> Kas keluar
                                </dt>
                                <dd>{stats.cash_out > 0 ? '−' : ''}{formatCurrency(stats.cash_out)}</dd>
                            </div>
                            <div className="is-total">
                                <dt>Seharusnya di laci</dt>
                                <dd>{formatCurrency(stats.expected_cash)}</dd>
                            </div>
                            <div>
                                <dt>Dihitung kasir</dt>
                                <dd>{counted === null ? 'Belum ditutup' : formatCurrency(counted)}</dd>
                            </div>
                            {counted !== null && (
                                <div className={Math.abs(counted - stats.expected_cash) < 1 ? 'is-ok' : 'is-diff'}>
                                    <dt>Selisih</dt>
                                    <dd>{Math.abs(counted - stats.expected_cash) < 1 ? 'Sesuai' : `${counted - stats.expected_cash > 0 ? '+' : '−'}${formatCurrency(Math.abs(counted - stats.expected_cash))}`}</dd>
                                </div>
                            )}
                        </dl>
                        {shift.notes && <p className="recon-note">“{shift.notes}”</p>}
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Metode pembayaran</CardTitle>
                    </CardHeader>
                    <CardBody>
                        {breakdown.length === 0 ? (
                            <p className="text-sm text-muted">Belum ada pembayaran.</p>
                        ) : (
                            <div className="report-donut" style={{ gap: 18 }}>
                                <DonutChart data={breakdown} size={150} thickness={18} centerLabel={formatCurrencyCompact(breakdownTotal)} centerSub="diterima" />
                                <ul className="report-legend" style={{ minWidth: 150 }}>
                                    {breakdown.map((d) => (
                                        <li key={d.label}>
                                            <i style={{ background: d.color }} />
                                            <span>{d.label}</span>
                                            <strong>{formatCurrency(d.value)}</strong>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </CardBody>
                </Card>
            </div>

            <div className="grid grid-cols-1 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle>Kas masuk / keluar</CardTitle>
                    </CardHeader>
                    <CardBody className="p-0">
                        <Table columns={cashLogColumns} data={shift.cash_logs || []} keyExtractor={(log) => log.id} emptyMessage="Tidak ada kas masuk / keluar" />
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Order dalam shift ini</CardTitle>
                        <span className="text-sm text-muted">{orders.length} order</span>
                    </CardHeader>
                    <CardBody className="p-0">
                        {orders.length === 0 ? (
                            <EmptyState icon={<Receipt size={28} />} title="Belum ada order" description="Order yang dibuat selama shift ini akan muncul di sini." />
                        ) : (
                            <Table columns={orderColumns} data={orders} keyExtractor={(o) => o.id} onRowClick={(o) => router.visit(`/orders/${o.id}`)} />
                        )}
                    </CardBody>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
