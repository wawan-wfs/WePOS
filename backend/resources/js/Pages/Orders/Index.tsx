import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody, Badge, Table, Button, Input, Select } from '@/Components/ui';
import { ShoppingCart, Eye, Search, Calendar } from 'lucide-react';
import type { Order, PaginatedData } from '@/types';

interface OrdersIndexProps {
    orders: PaginatedData<Order>;
    filters: {
        status: string;
        payment_status: string;
        date: string;
        search: string;
    };
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const formatDateTime = (dateString: string) => {
    const date = new Date(dateString);
    return date.toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

export default function OrdersIndex({ orders, filters }: OrdersIndexProps) {
    const statusColors: Record<string, 'success' | 'warning' | 'info' | 'danger' | 'neutral'> = {
        completed: 'success',
        processing: 'info',
        pending: 'warning',
        cancelled: 'danger',
        ready: 'info',
    };

    const statusLabels: Record<string, string> = {
        completed: 'Selesai',
        processing: 'Diproses',
        pending: 'Menunggu',
        cancelled: 'Dibatalkan',
        ready: 'Siap',
    };

    const paymentStatusColors: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
        paid: 'success',
        unpaid: 'warning',
        partial: 'warning',
        refunded: 'danger',
    };

    const paymentStatusLabels: Record<string, string> = {
        paid: 'Lunas',
        unpaid: 'Belum Bayar',
        partial: 'Sebagian',
        refunded: 'Refund',
    };

    const columns = [
        {
            key: 'order_number',
            header: 'No. Order',
            render: (order: Order) => (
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
                        <ShoppingCart size={18} style={{ color: '#818cf8' }} />
                    </div>
                    <div>
                        <p className="font-medium">{order.order_number}</p>
                        <p className="text-xs text-muted">{order.customer?.name || 'Walk-in'}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'order_type',
            header: 'Tipe',
            render: (order: Order) => (
                <span className="text-sm capitalize">
                    {order.order_type === 'dine_in' ? 'Dine In' :
                        order.order_type === 'takeaway' ? 'Take Away' : 'Delivery'}
                </span>
            ),
        },
        {
            key: 'items_count',
            header: 'Items',
            render: (order: Order) => (
                <span>{order.items?.length || 0} item</span>
            ),
        },
        {
            key: 'total',
            header: 'Total',
            render: (order: Order) => (
                <span className="font-semibold" style={{ color: '#818cf8' }}>
                    {formatCurrency(order.total)}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (order: Order) => (
                <div className="flex flex-col gap-1">
                    <Badge variant={statusColors[order.status] || 'neutral'}>
                        {statusLabels[order.status] || order.status}
                    </Badge>
                    <Badge variant={paymentStatusColors[order.payment_status] || 'neutral'} className="text-xs">
                        {paymentStatusLabels[order.payment_status] || order.payment_status}
                    </Badge>
                </div>
            ),
        },
        {
            key: 'created_at',
            header: 'Waktu',
            render: (order: Order) => (
                <span className="text-sm text-muted">{formatDateTime(order.created_at)}</span>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (order: Order) => (
                <Link href={`/orders/${order.id}`}>
                    <Button variant="ghost" size="sm" className="btn-icon">
                        <Eye size={16} />
                    </Button>
                </Link>
            ),
        },
    ];

    // Stats cards
    const totalOrders = orders.data?.length || 0;
    const completedOrders = orders.data?.filter(o => o.status === 'completed').length || 0;
    const totalRevenue = orders.data?.filter(o => o.status === 'completed').reduce((sum, o) => sum + (Number(o.total) || 0), 0) || 0;

    return (
        <AuthenticatedLayout
            title="Orders"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Orders</h1>
                        <p className="page-subtitle">Daftar semua transaksi</p>
                    </div>
                    <div className="flex gap-2">
                        <Link href="/pos">
                            <Button leftIcon={<ShoppingCart size={18} />}>
                                Buat Order Baru
                            </Button>
                        </Link>
                    </div>
                </div>
            }
        >
            <Head title="Orders" />

            {/* Stats */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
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
                            <ShoppingCart size={24} style={{ color: '#818cf8' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{orders.total || totalOrders}</p>
                            <p className="text-sm text-muted">Total Order</p>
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
                            <ShoppingCart size={24} style={{ color: '#10b981' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{completedOrders}</p>
                            <p className="text-sm text-muted">Selesai</p>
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
                            <ShoppingCart size={24} style={{ color: '#f59e0b' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{formatCurrency(totalRevenue)}</p>
                            <p className="text-sm text-muted">Pendapatan</p>
                        </div>
                    </CardBody>
                </Card>
            </div>

            {/* Filters */}
            <Card className="mb-6">
                <CardBody>
                    <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
                        <Input
                            placeholder="Cari order..."
                            leftAddon={<Search size={18} />}
                            defaultValue={filters.search}
                        />
                        <Select
                            options={[
                                { value: '', label: 'Semua Status' },
                                { value: 'completed', label: 'Selesai' },
                                { value: 'pending', label: 'Menunggu' },
                                { value: 'processing', label: 'Diproses' },
                                { value: 'cancelled', label: 'Dibatalkan' },
                            ]}
                            defaultValue={filters.status}
                        />
                        <Select
                            options={[
                                { value: '', label: 'Semua Pembayaran' },
                                { value: 'paid', label: 'Lunas' },
                                { value: 'unpaid', label: 'Belum Bayar' },
                            ]}
                            defaultValue={filters.payment_status}
                        />
                        <Input
                            type="date"
                            leftAddon={<Calendar size={18} />}
                            defaultValue={filters.date}
                        />
                    </div>
                </CardBody>
            </Card>

            {/* Orders Table */}
            <Table
                columns={columns}
                data={orders.data || []}
                keyExtractor={(order) => order.id}
                emptyMessage="Belum ada order"
            />

            {/* Pagination info */}
            {orders.total > 0 && (
                <div className="mt-4 text-sm text-muted text-center">
                    Menampilkan {orders.data?.length || 0} dari {orders.total} order
                </div>
            )}
        </AuthenticatedLayout>
    );
}
