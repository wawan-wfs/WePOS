import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Table } from '@/Components/ui';
import { ArrowLeft, Receipt, User, Calendar, CreditCard, ShoppingCart, Printer } from 'lucide-react';
import type { Order } from '@/types';

interface OrderShowProps {
    order: Order;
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

export default function OrderShow({ order }: OrderShowProps) {
    const statusColors: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
        completed: 'success',
        processing: 'warning',
        pending: 'warning',
        cancelled: 'danger',
        ready: 'success',
    };

    const statusLabels: Record<string, string> = {
        completed: 'Selesai',
        processing: 'Diproses',
        pending: 'Menunggu',
        cancelled: 'Dibatalkan',
        ready: 'Siap',
    };

    const paymentMethodLabels: Record<string, string> = {
        cash: 'Tunai',
        card: 'Kartu',
        transfer: 'Transfer',
        qris: 'QRIS',
        other: 'Lainnya',
    };

    const itemColumns = [
        {
            key: 'name',
            header: 'Produk',
            render: (item: typeof order.items[0]) => (
                <div>
                    <p className="font-medium">{item.name}</p>
                    {item.notes && <p className="text-xs text-muted">{item.notes}</p>}
                </div>
            ),
        },
        {
            key: 'quantity',
            header: 'Qty',
            render: (item: typeof order.items[0]) => <span>{item.quantity}x</span>,
        },
        {
            key: 'price',
            header: 'Harga',
            render: (item: typeof order.items[0]) => <span>{formatCurrency(item.unit_price)}</span>,
        },
        {
            key: 'subtotal',
            header: 'Subtotal',
            render: (item: typeof order.items[0]) => (
                <span className="font-medium">{formatCurrency(item.subtotal)}</span>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title={`Order ${order.order_number}`}
            header={
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-4">
                        <Link href="/orders">
                            <Button variant="ghost" size="sm">
                                <ArrowLeft size={20} />
                            </Button>
                        </Link>
                        <div>
                            <h1 className="page-title">{order.order_number}</h1>
                            <p className="page-subtitle">{formatDateTime(order.created_at)}</p>
                        </div>
                    </div>
                    <div className="flex gap-2">
                        <Badge variant={statusColors[order.status] || 'neutral'} className="text-sm px-3 py-1">
                            {statusLabels[order.status] || order.status}
                        </Badge>
                        <a href={`/receipt/${order.id}`} target="_blank" rel="noopener noreferrer">
                            <Button variant="secondary" leftIcon={<Printer size={18} />}>
                                Cetak Struk
                            </Button>
                        </a>
                    </div>
                </div>
            }
        >
            <Head title={`Order ${order.order_number}`} />

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Order Details */}
                <div className="lg:col-span-2 space-y-6">
                    {/* Items */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ShoppingCart size={20} />
                                Item Pesanan
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            <Table
                                columns={itemColumns}
                                data={order.items || []}
                                keyExtractor={(item) => item.id}
                                emptyMessage="Tidak ada item"
                            />
                        </CardBody>
                    </Card>

                    {/* Payment Info */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CreditCard size={20} />
                                Pembayaran
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            {order.payments && order.payments.length > 0 ? (
                                <div className="space-y-3">
                                    {order.payments.map((payment) => (
                                        <div
                                            key={payment.id}
                                            className="flex items-center justify-between p-3 rounded-lg"
                                            style={{ background: 'var(--bg-tertiary)' }}
                                        >
                                            <div className="flex items-center gap-3">
                                                <CreditCard size={18} style={{ color: '#818cf8' }} />
                                                <span className="capitalize">
                                                    {paymentMethodLabels[payment.payment_method] || payment.payment_method}
                                                </span>
                                            </div>
                                            <span className="font-semibold">{formatCurrency(payment.amount)}</span>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-muted text-center py-4">Belum ada pembayaran</p>
                            )}
                        </CardBody>
                    </Card>
                </div>

                {/* Summary Sidebar */}
                <div className="space-y-6">
                    {/* Customer Info */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <User size={20} />
                                Pelanggan
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            <div className="space-y-3">
                                <div className="flex justify-between">
                                    <span className="text-muted">Nama</span>
                                    <span className="font-medium">{order.customer?.name || 'Walk-in'}</span>
                                </div>
                                {order.customer?.phone && (
                                    <div className="flex justify-between">
                                        <span className="text-muted">Telepon</span>
                                        <span>{order.customer.phone}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span className="text-muted">Tipe</span>
                                    <span className="capitalize">
                                        {order.order_type === 'dine_in' ? 'Dine In' :
                                            order.order_type === 'takeaway' ? 'Take Away' : 'Delivery'}
                                    </span>
                                </div>
                                {order.table_number && (
                                    <div className="flex justify-between">
                                        <span className="text-muted">Meja</span>
                                        <span>{order.table_number}</span>
                                    </div>
                                )}
                            </div>
                        </CardBody>
                    </Card>

                    {/* Order Summary */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Receipt size={20} />
                                Ringkasan
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            <div className="space-y-3">
                                <div className="flex justify-between">
                                    <span className="text-muted">Subtotal</span>
                                    <span>{formatCurrency(order.subtotal)}</span>
                                </div>
                                {order.discount_amount > 0 && (
                                    <div className="flex justify-between">
                                        <span className="text-muted">Diskon</span>
                                        <span style={{ color: '#10b981' }}>-{formatCurrency(order.discount_amount)}</span>
                                    </div>
                                )}
                                {order.tax_amount > 0 && (
                                    <div className="flex justify-between">
                                        <span className="text-muted">Pajak</span>
                                        <span>{formatCurrency(order.tax_amount)}</span>
                                    </div>
                                )}
                                {order.service_charge > 0 && (
                                    <div className="flex justify-between">
                                        <span className="text-muted">Service</span>
                                        <span>{formatCurrency(order.service_charge)}</span>
                                    </div>
                                )}
                                <div className="pt-3 border-t" style={{ borderColor: 'var(--border-primary)' }}>
                                    <div className="flex justify-between">
                                        <span className="font-semibold">Total</span>
                                        <span className="text-xl font-bold" style={{ color: '#818cf8' }}>
                                            {formatCurrency(order.total)}
                                        </span>
                                    </div>
                                </div>
                                {order.paid_amount > 0 && (
                                    <>
                                        <div className="flex justify-between">
                                            <span className="text-muted">Dibayar</span>
                                            <span>{formatCurrency(order.paid_amount)}</span>
                                        </div>
                                        <div className="flex justify-between">
                                            <span className="text-muted">Kembalian</span>
                                            <span>{formatCurrency(order.change_amount)}</span>
                                        </div>
                                    </>
                                )}
                            </div>
                        </CardBody>
                    </Card>

                    {/* Meta Info */}
                    <Card>
                        <CardBody>
                            <div className="space-y-2 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted">Kasir</span>
                                    <span>{order.user?.name}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted">Waktu</span>
                                    <span>{formatDateTime(order.created_at)}</span>
                                </div>
                            </div>
                        </CardBody>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
