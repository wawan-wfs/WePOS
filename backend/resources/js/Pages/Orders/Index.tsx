import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody, Badge, Table, Button, Select, Input, PageHeader, StatCard, FilterChips, Pagination, SearchInput, Stagger } from '@/Components/ui';
import { ReceiptText, ShoppingCart, Eye, Calendar, CheckCircle2, Hourglass, DollarSign, XCircle, FilterX } from 'lucide-react';
import { useFilters } from '@/hooks/useUtility';
import { formatCurrency, formatDateTime, orderStatusMeta, orderTypeLabel, paymentStatusMeta, timeAgo } from '@/lib/format';
import type { Order, PaginatedData } from '@/types';

interface OrdersIndexProps {
    orders: PaginatedData<Order>;
    stats: { total: number; completed: number; active: number; cancelled: number; revenue: number };
    filters: { status: string; payment_status: string; date: string; search: string };
}

export default function OrdersIndex({ orders, stats, filters: initial }: OrdersIndexProps) {
    const { filters, setFilter, setFilters } = useFilters('/orders', initial, { only: ['orders', 'stats', 'filters'] });
    const hasFilters = !!(filters.status || filters.payment_status || filters.date || filters.search);

    const columns = [
        {
            key: 'order_number',
            header: 'No. Order',
            render: (order: Order) => (
                <div className="flex items-center gap-3">
                    <div className="icon-tile icon-tile-primary" style={{ width: 40, height: 40 }}>
                        <ReceiptText size={18} />
                    </div>
                    <div>
                        <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                            {order.order_number}
                        </p>
                        <p className="text-xs text-muted">{order.customer?.name || 'Walk-in'}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'order_type',
            header: 'Tipe',
            render: (order: Order) => (
                <div>
                    <span className="text-sm">{orderTypeLabel[order.order_type] ?? order.order_type}</span>
                    {order.table_number && <p className="text-xs text-muted">{order.table_number}</p>}
                </div>
            ),
        },
        {
            key: 'items_count',
            header: 'Item',
            render: (order: Order) => <span className="text-sm">{order.items?.reduce((s, i) => s + i.quantity, 0) ?? 0}</span>,
        },
        {
            key: 'total',
            header: 'Total',
            render: (order: Order) => (
                <span className="font-bold tabular-nums" style={{ color: 'var(--color-primary-400)' }}>
                    {formatCurrency(order.total)}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (order: Order) => {
                const s = orderStatusMeta[order.status] ?? { label: order.status, variant: 'neutral' as const };
                const p = paymentStatusMeta[order.payment_status] ?? { label: order.payment_status, variant: 'neutral' as const };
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
            key: 'created_at',
            header: 'Waktu',
            render: (order: Order) => (
                <div>
                    <p className="text-sm">{formatDateTime(order.created_at)}</p>
                    <p className="text-xs text-muted">{timeAgo(order.created_at)}</p>
                </div>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (order: Order) => (
                <Link href={`/orders/${order.id}`} onClick={(e) => e.stopPropagation()}>
                    <Button variant="ghost" size="sm" className="btn-icon" aria-label={`Detail ${order.order_number}`}>
                        <Eye size={16} />
                    </Button>
                </Link>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Orders"
            header={
                <PageHeader
                    icon={<ReceiptText size={24} />}
                    title="Orders"
                    subtitle="Riwayat semua transaksi"
                    actions={
                        <Link href="/pos">
                            <Button leftIcon={<ShoppingCart size={18} />}>Buat order baru</Button>
                        </Link>
                    }
                />
            }
        >
            <Head title="Orders" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Total order" count={stats.total} icon={<ReceiptText size={22} />} iconColor="primary" />
                <StatCard label="Berjalan" count={stats.active} icon={<Hourglass size={22} />} iconColor="warning" hint="menunggu / diproses / siap" />
                <StatCard label="Selesai" count={stats.completed} icon={<CheckCircle2 size={22} />} iconColor="success" />
                <StatCard label="Pendapatan" count={stats.revenue} format={formatCurrency} icon={<DollarSign size={22} />} iconColor="success" hint="dari order yang sesuai filter" />
            </Stagger>

            <Card className="mb-6">
                <CardBody>
                    <div className="space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4" style={{ alignItems: 'end' }}>
                            <SearchInput
                                placeholder="Cari no. order / pelanggan…"
                                value={filters.search}
                                onChange={(e) => setFilter('search', e.target.value)}
                                onClear={() => setFilter('search', '')}
                            />
                            <Select
                                value={filters.payment_status}
                                onChange={(e) => setFilter('payment_status', e.target.value)}
                                options={[
                                    { value: '', label: 'Semua pembayaran' },
                                    { value: 'paid', label: 'Lunas' },
                                    { value: 'unpaid', label: 'Belum bayar' },
                                    { value: 'refunded', label: 'Dikembalikan' },
                                ]}
                            />
                            <Input type="date" value={filters.date} onChange={(e) => setFilter('date', e.target.value)} leftAddon={<Calendar size={18} />} />
                        </div>

                        <div className="flex items-center justify-between gap-4 flex-wrap">
                            <FilterChips
                                value={filters.status}
                                onChange={(v) => setFilter('status', v)}
                                options={[
                                    { value: '', label: 'Semua' },
                                    { value: 'active', label: 'Berjalan', count: stats.active },
                                    { value: 'completed', label: 'Selesai' },
                                    { value: 'cancelled', label: 'Dibatalkan', count: stats.cancelled },
                                ]}
                            />
                            {hasFilters && (
                                <Button variant="ghost" size="sm" leftIcon={<FilterX size={16} />} onClick={() => setFilters({ status: '', payment_status: '', date: '', search: '' })}>
                                    Reset filter
                                </Button>
                            )}
                        </div>
                    </div>
                </CardBody>
            </Card>

            <Table
                columns={columns}
                data={orders.data}
                keyExtractor={(o) => o.id}
                onRowClick={(o) => router.visit(`/orders/${o.id}`)}
                emptyMessage={hasFilters ? 'Tidak ada order yang cocok' : 'Belum ada order'}
                emptyDescription={hasFilters ? 'Coba ubah atau reset filter pencarian.' : 'Order dari POS akan muncul di sini.'}
                emptyIcon={<XCircle size={30} />}
            />

            <Pagination links={orders.links} from={orders.from} to={orders.to} total={orders.total} noun="order" />
        </AuthenticatedLayout>
    );
}
