import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Avatar, Badge, Button, Card, CardBody, FilterChips, Input, PageHeader, Pagination, Stagger, StatCard, Table } from '@/Components/ui';
import { AlertTriangle, CalendarClock, CheckCircle2, CircleDollarSign, Clock, Download, Eye, FilterX, Scale, TrendingUp, Wallet } from 'lucide-react';
import { DifferenceBadge, formatDuration } from '@/Components/ShiftBits';
import { useFilters } from '@/hooks/useUtility';
import { useNow } from '@/hooks/useMotion';
import { formatCurrency, formatDateTime } from '@/lib/format';
import type { Shift, PaginatedData } from '@/types';

interface ShiftsIndexProps {
    shifts: PaginatedData<Shift>;
    stats: {
        total_shifts: number;
        active_shifts: number;
        total_sales_today: number;
        avg_sales_per_shift: number;
        cash_difference_30d: number;
        mismatched_30d: number;
    };
    filters: { status: string; from: string; to: string };
}

export default function ShiftsIndex({ shifts, stats, filters: initial }: ShiftsIndexProps) {
    const { filters, setFilter, setFilters } = useFilters('/shifts', initial, { only: ['shifts', 'stats', 'filters'] });
    const now = useNow(30_000);
    const hasFilters = !!(filters.status || filters.from || filters.to);

    const columns = [
        {
            key: 'user',
            header: 'Kasir',
            render: (shift: Shift) => (
                <div className="flex items-center gap-3">
                    <Avatar fallback={shift.user?.name ?? 'U'} />
                    <div>
                        <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                            {shift.user?.name || 'Tidak diketahui'}
                        </p>
                        <p className="text-xs text-muted">{formatDateTime(shift.opened_at)}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'duration',
            header: 'Durasi',
            render: (shift: Shift) => (
                <span className="inline-flex items-center gap-2 text-sm">
                    <Clock size={14} className="text-muted" />
                    {formatDuration(shift.opened_at, shift.closed_at, now)}
                </span>
            ),
        },
        {
            key: 'cash',
            header: 'Kas awal → akhir',
            render: (shift: Shift) => (
                <div className="text-sm tabular-nums">
                    <span>{formatCurrency(shift.opening_cash)}</span>
                    <span className="text-muted"> → </span>
                    <span>{shift.closed_at ? formatCurrency(shift.closing_cash ?? 0) : '…'}</span>
                </div>
            ),
        },
        {
            key: 'sales',
            header: 'Penjualan',
            render: (shift: Shift) => (
                <div>
                    <p className="font-bold tabular-nums" style={{ color: 'var(--color-success-500)' }}>
                        {formatCurrency(shift.total_sales)}
                    </p>
                    <p className="text-xs text-muted">{shift.total_transactions} transaksi</p>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (shift: Shift) => (
                <Badge variant={shift.status === 'open' ? 'success' : 'neutral'} dot>
                    {shift.status === 'open' ? 'Aktif' : 'Selesai'}
                </Badge>
            ),
        },
        {
            key: 'difference',
            header: 'Selisih kas',
            render: (shift: Shift) => (shift.status === 'open' ? <span className="text-muted">—</span> : <DifferenceBadge value={shift.cash_difference} />),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (shift: Shift) => (
                <Link href={`/shifts/${shift.id}`} onClick={(e) => e.stopPropagation()}>
                    <Button variant="ghost" size="sm" className="btn-icon" aria-label="Detail shift">
                        <Eye size={16} />
                    </Button>
                </Link>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Shift"
            header={
                <PageHeader
                    icon={<CalendarClock size={24} />}
                    title="Riwayat shift"
                    subtitle="Kas laci, penjualan, dan selisih per kasir"
                    actions={
                        <a href="/export/shifts">
                            <Button variant="secondary" leftIcon={<Download size={18} />}>
                                Ekspor CSV
                            </Button>
                        </a>
                    }
                />
            }
        >
            <Head title="Shift" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Shift aktif" count={stats.active_shifts} icon={<CheckCircle2 size={22} />} iconColor="success" hint={`dari ${stats.total_shifts} shift`} />
                <StatCard label="Penjualan hari ini" count={stats.total_sales_today} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="warning" />
                <StatCard label="Rata-rata / shift" count={stats.avg_sales_per_shift} format={formatCurrency} icon={<TrendingUp size={22} />} iconColor="primary" hint="shift yang sudah ditutup" />
                <StatCard
                    label="Selisih kas 30 hari"
                    count={stats.cash_difference_30d}
                    format={(n) => (Math.abs(n) < 1 ? 'Rp 0' : `${n < 0 ? '−' : '+'}${formatCurrency(Math.abs(n))}`)}
                    icon={stats.mismatched_30d > 0 ? <AlertTriangle size={22} /> : <Scale size={22} />}
                    iconColor={stats.mismatched_30d > 0 ? 'danger' : 'success'}
                    hint={stats.mismatched_30d > 0 ? `${stats.mismatched_30d} shift tidak sesuai` : 'semua shift sesuai'}
                />
            </Stagger>

            <Card className="mb-6">
                <CardBody>
                    <div className="flex items-end justify-between gap-4 flex-wrap">
                        <FilterChips
                            value={filters.status}
                            onChange={(v) => setFilter('status', v)}
                            options={[
                                { value: '', label: 'Semua' },
                                { value: 'open', label: 'Aktif', count: stats.active_shifts },
                                { value: 'closed', label: 'Selesai' },
                            ]}
                        />
                        <div className="report-range">
                            <Input type="date" aria-label="Dari tanggal" value={filters.from} max={filters.to || undefined} onChange={(e) => setFilter('from', e.target.value)} />
                            <span>–</span>
                            <Input type="date" aria-label="Sampai tanggal" value={filters.to} min={filters.from || undefined} onChange={(e) => setFilter('to', e.target.value)} />
                            {hasFilters && (
                                <Button variant="ghost" size="sm" leftIcon={<FilterX size={16} />} onClick={() => setFilters({ status: '', from: '', to: '' })}>
                                    Reset
                                </Button>
                            )}
                        </div>
                    </div>
                </CardBody>
            </Card>

            <Table
                columns={columns}
                data={shifts.data || []}
                keyExtractor={(s) => s.id}
                onRowClick={(s) => router.visit(`/shifts/${s.id}`)}
                emptyMessage={hasFilters ? 'Tidak ada shift yang cocok' : 'Belum ada riwayat shift'}
                emptyDescription={hasFilters ? 'Ubah atau reset filter.' : 'Shift muncul setelah kasir membuka kas di POS.'}
                emptyIcon={<Wallet size={30} />}
            />

            <Pagination links={shifts.links} from={shifts.from} to={shifts.to} total={shifts.total} noun="shift" />
        </AuthenticatedLayout>
    );
}
