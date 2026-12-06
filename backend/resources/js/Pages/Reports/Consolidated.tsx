import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, CardBody, FilterChips, Input, PageHeader, Stagger, StatCard, Table } from '@/Components/ui';
import { ArrowLeft, ArrowRightLeft, Building2, CalendarRange, CircleDollarSign, Receipt, TrendingUp, Wallet } from 'lucide-react';
import { formatCurrency, formatDate, formatNumber } from '@/lib/format';

interface OutletRow {
    store_id: number;
    name: string;
    transactions: number;
    revenue: number;
    cogs: number;
    commissions: number;
    expenses: number;
    net_profit: number;
}

interface ConsolidatedProps {
    outlets: OutletRow[];
    totals: {
        transactions: number;
        revenue: number;
        cogs: number;
        commissions: number;
        expenses: number;
        net_profit: number;
    };
    period: string;
    range: { from: string; to: string };
}

const presets = [
    { value: 'today', label: 'Hari ini' },
    { value: '7days', label: '7 hari' },
    { value: 'month', label: 'Bulan ini' },
    { value: '30days', label: '30 hari' },
    { value: 'year', label: 'Tahun ini' },
];

export default function ConsolidatedReport({ outlets, totals, period, range }: ConsolidatedProps) {
    const [from, setFrom] = useState(range.from);
    const [to, setTo] = useState(range.to);

    const go = (params: Record<string, string>) => {
        router.get('/reports/consolidated', params, { preserveState: true, preserveScroll: true });
    };

    const customChanged = from !== range.from || to !== range.to;
    const shortDate = (iso: string) => formatDate(iso, { day: 'numeric', month: 'short' });

    const columns = [
        {
            key: 'name',
            header: 'Outlet / Cabang',
            render: (row: OutletRow) => (
                <div className="flex items-center gap-2">
                    <Building2 size={16} className="text-muted" />
                    <strong>{row.name}</strong>
                </div>
            ),
        },
        {
            key: 'transactions',
            header: 'Transaksi',
            render: (row: OutletRow) => <span className="tabular-nums">{formatNumber(row.transactions)}</span>,
        },
        {
            key: 'revenue',
            header: 'Omzet',
            render: (row: OutletRow) => <span className="font-semibold tabular-nums">{formatCurrency(row.revenue)}</span>,
        },
        {
            key: 'cogs',
            header: 'HPP / COGS',
            render: (row: OutletRow) => <span className="tabular-nums text-muted">{formatCurrency(row.cogs)}</span>,
        },
        {
            key: 'commissions',
            header: 'Komisi Delivery',
            render: (row: OutletRow) => <span className="tabular-nums text-danger">-{formatCurrency(row.commissions)}</span>,
        },
        {
            key: 'expenses',
            header: 'Operasional',
            render: (row: OutletRow) => <span className="tabular-nums text-danger">-{formatCurrency(row.expenses)}</span>,
        },
        {
            key: 'net_profit',
            header: 'Laba Bersih',
            render: (row: OutletRow) => (
                <Badge variant={row.net_profit >= 0 ? 'success' : 'danger'} className="tabular-nums">
                    {formatCurrency(row.net_profit)}
                </Badge>
            ),
        },
        {
            key: 'action',
            header: '',
            render: (row: OutletRow) => (
                <Button size="sm" variant="ghost" leftIcon={<ArrowRightLeft size={14} />} onClick={() => router.post('/stores/switch', { store_id: row.store_id })}>
                    Buka
                </Button>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Laporan Cabang"
            header={
                <PageHeader
                    icon={<Building2 size={24} />}
                    title="Laporan Konsolidasi Multi-Outlet"
                    subtitle={`${shortDate(range.from)}${range.from === range.to ? '' : ` – ${shortDate(range.to)}`} • ${outlets.length} cabang aktif`}
                    actions={
                        <Link href="/reports">
                            <Button variant="secondary" leftIcon={<ArrowLeft size={16} />}>
                                Kembali ke Laporan
                            </Button>
                        </Link>
                    }
                />
            }
        >
            <Head title="Laporan Cabang" />

            <Card className="mb-6">
                <CardBody>
                    <div className="report-toolbar">
                        <FilterChips value={period === 'custom' ? '' : period} onChange={(v) => v && go({ period: v })} options={presets} />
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

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Total Omzet" count={totals.revenue} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="success" />
                <StatCard label="Total Transaksi" count={totals.transactions} icon={<Receipt size={22} />} iconColor="primary" />
                <StatCard label="Biaya + Komisi" count={totals.expenses + totals.commissions} format={formatCurrency} icon={<Wallet size={22} />} iconColor="danger" />
                <StatCard label="Total Laba Bersih" count={totals.net_profit} format={formatCurrency} icon={<TrendingUp size={22} />} iconColor={totals.net_profit >= 0 ? 'success' : 'danger'} />
            </Stagger>

            <Table columns={columns} data={outlets} keyExtractor={(o) => o.store_id} emptyMessage="Belum ada data cabang" emptyIcon={<Building2 size={30} />} />
        </AuthenticatedLayout>
    );
}
