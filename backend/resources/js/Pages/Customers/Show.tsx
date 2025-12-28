import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Input, Modal, Table } from '@/Components/ui';
import { ArrowLeft, Star, Gift, ShoppingCart, Calendar, Phone, Mail, MapPin, Plus, Minus } from 'lucide-react';
import type { Customer, Order } from '@/types';

interface CustomerShowProps {
    customer: Customer;
    recentOrders: Order[];
    purchaseStats: {
        avg_order: number;
        last_visit: string | null;
        favorite_items: string[];
    };
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
};

const getTier = (points: number) => {
    if (points >= 10000) return { name: 'Platinum', color: '#a855f7', bg: 'rgba(168, 85, 247, 0.15)', icon: '💎' };
    if (points >= 5000) return { name: 'Gold', color: '#f59e0b', bg: 'rgba(245, 158, 11, 0.15)', icon: '🥇' };
    if (points >= 1000) return { name: 'Silver', color: '#6b7280', bg: 'rgba(107, 114, 128, 0.15)', icon: '🥈' };
    return { name: 'Bronze', color: '#cd7c32', bg: 'rgba(205, 124, 50, 0.15)', icon: '🥉' };
};

const getNextTier = (points: number) => {
    if (points >= 10000) return null;
    if (points >= 5000) return { name: 'Platinum', required: 10000 };
    if (points >= 1000) return { name: 'Gold', required: 5000 };
    return { name: 'Silver', required: 1000 };
};

export default function CustomerShow({ customer, recentOrders, purchaseStats }: CustomerShowProps) {
    const [isPointsModalOpen, setIsPointsModalOpen] = useState(false);
    const [pointsAction, setPointsAction] = useState<'add' | 'redeem'>('add');

    const { data, setData, post, processing, reset } = useForm({
        points: '',
        reason: '',
    });

    const tier = getTier(customer.loyalty_points);
    const nextTier = getNextTier(customer.loyalty_points);

    const handlePointsSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        const url = pointsAction === 'add'
            ? `/customers/${customer.id}/add-points`
            : `/customers/${customer.id}/redeem-points`;

        post(url, {
            onSuccess: () => {
                setIsPointsModalOpen(false);
                reset();
            },
        });
    };

    const openPointsModal = (action: 'add' | 'redeem') => {
        setPointsAction(action);
        reset();
        setIsPointsModalOpen(true);
    };

    const orderColumns = [
        {
            key: 'order_number',
            header: 'No. Order',
            render: (order: Order) => (
                <Link href={`/orders/${order.id}`} className="text-primary-400 hover:underline">
                    {order.order_number}
                </Link>
            ),
        },
        {
            key: 'total',
            header: 'Total',
            render: (order: Order) => formatCurrency(order.total),
        },
        {
            key: 'status',
            header: 'Status',
            render: (order: Order) => (
                <Badge variant={order.status === 'completed' ? 'success' : 'neutral'}>
                    {order.status}
                </Badge>
            ),
        },
        {
            key: 'created_at',
            header: 'Tanggal',
            render: (order: Order) => formatDate(order.created_at),
        },
    ];

    return (
        <AuthenticatedLayout
            title={customer.name}
            header={
                <div className="flex items-center gap-4">
                    <Link href="/customers">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={20} />
                        </Button>
                    </Link>
                    <div className="flex items-center gap-3">
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                            borderRadius: '50%',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            color: 'white',
                            fontWeight: 'bold',
                            fontSize: '20px'
                        }}>
                            {customer.name.charAt(0).toUpperCase()}
                        </div>
                        <div>
                            <h1 className="page-title flex items-center gap-2">
                                {customer.name}
                                <span
                                    className="text-sm px-2 py-1 rounded-full"
                                    style={{ background: tier.bg, color: tier.color }}
                                >
                                    {tier.icon} {tier.name}
                                </span>
                            </h1>
                            <p className="page-subtitle">Member sejak {formatDate(customer.created_at)}</p>
                        </div>
                    </div>
                </div>
            }
        >
            <Head title={customer.name} />

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Main Content */}
                <div className="lg:col-span-2 space-y-6">
                    {/* Loyalty Card */}
                    <Card style={{
                        background: 'linear-gradient(135deg, #1e1b4b 0%, #312e81 50%, #4c1d95 100%)',
                        border: 'none'
                    }}>
                        <CardBody className="p-6">
                            <div className="flex justify-between items-start mb-6">
                                <div>
                                    <p className="text-white/70 text-sm mb-1">Total Poin</p>
                                    <p className="text-4xl font-bold text-white flex items-center gap-3">
                                        <Star size={32} style={{ color: '#f59e0b' }} />
                                        {customer.loyalty_points.toLocaleString()}
                                    </p>
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        onClick={() => openPointsModal('add')}
                                        style={{ background: 'rgba(255,255,255,0.1)', border: 'none' }}
                                    >
                                        <Plus size={16} /> Tambah
                                    </Button>
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        onClick={() => openPointsModal('redeem')}
                                        style={{ background: 'rgba(255,255,255,0.1)', border: 'none' }}
                                    >
                                        <Minus size={16} /> Tukar
                                    </Button>
                                </div>
                            </div>

                            {nextTier && (
                                <div>
                                    <div className="flex justify-between text-sm text-white/70 mb-2">
                                        <span>Progress ke {nextTier.name}</span>
                                        <span>{nextTier.required - customer.loyalty_points} poin lagi</span>
                                    </div>
                                    <div className="h-2 rounded-full bg-white/20 overflow-hidden">
                                        <div
                                            className="h-full rounded-full transition-all"
                                            style={{
                                                width: `${(customer.loyalty_points / nextTier.required) * 100}%`,
                                                background: 'linear-gradient(90deg, #f59e0b, #eab308)'
                                            }}
                                        />
                                    </div>
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* Recent Orders */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ShoppingCart size={20} />
                                Riwayat Transaksi
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            {recentOrders.length > 0 ? (
                                <Table
                                    columns={orderColumns}
                                    data={recentOrders}
                                    keyExtractor={(o) => o.id}
                                />
                            ) : (
                                <p className="text-muted text-center py-8">Belum ada transaksi</p>
                            )}
                        </CardBody>
                    </Card>
                </div>

                {/* Sidebar */}
                <div className="space-y-6">
                    {/* Contact Info */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Informasi Kontak</CardTitle>
                        </CardHeader>
                        <CardBody className="space-y-4">
                            {customer.phone && (
                                <div className="flex items-center gap-3">
                                    <div style={{
                                        width: '36px',
                                        height: '36px',
                                        background: 'rgba(99, 102, 241, 0.15)',
                                        borderRadius: '8px',
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'center'
                                    }}>
                                        <Phone size={18} style={{ color: '#818cf8' }} />
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted">Telepon</p>
                                        <p className="font-medium">{customer.phone}</p>
                                    </div>
                                </div>
                            )}
                            {customer.email && (
                                <div className="flex items-center gap-3">
                                    <div style={{
                                        width: '36px',
                                        height: '36px',
                                        background: 'rgba(16, 185, 129, 0.15)',
                                        borderRadius: '8px',
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'center'
                                    }}>
                                        <Mail size={18} style={{ color: '#10b981' }} />
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted">Email</p>
                                        <p className="font-medium">{customer.email}</p>
                                    </div>
                                </div>
                            )}
                            {customer.address && (
                                <div className="flex items-center gap-3">
                                    <div style={{
                                        width: '36px',
                                        height: '36px',
                                        background: 'rgba(245, 158, 11, 0.15)',
                                        borderRadius: '8px',
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'center'
                                    }}>
                                        <MapPin size={18} style={{ color: '#f59e0b' }} />
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted">Alamat</p>
                                        <p className="font-medium">{customer.address}</p>
                                    </div>
                                </div>
                            )}
                            {!customer.phone && !customer.email && !customer.address && (
                                <p className="text-muted text-center py-4">Belum ada info kontak</p>
                            )}
                        </CardBody>
                    </Card>

                    {/* Stats */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Statistik</CardTitle>
                        </CardHeader>
                        <CardBody className="space-y-3">
                            <div className="flex justify-between">
                                <span className="text-muted">Total Transaksi</span>
                                <span className="font-bold">{customer.total_transactions}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted">Total Belanja</span>
                                <span className="font-bold" style={{ color: '#10b981' }}>
                                    {formatCurrency(customer.total_spent)}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted">Rata-rata Order</span>
                                <span className="font-bold">{formatCurrency(purchaseStats.avg_order)}</span>
                            </div>
                            {purchaseStats.last_visit && (
                                <div className="flex justify-between">
                                    <span className="text-muted">Kunjungan Terakhir</span>
                                    <span>{formatDate(purchaseStats.last_visit)}</span>
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* Notes */}
                    {customer.notes && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Catatan</CardTitle>
                            </CardHeader>
                            <CardBody>
                                <p className="text-muted">{customer.notes}</p>
                            </CardBody>
                        </Card>
                    )}
                </div>
            </div>

            {/* Points Modal */}
            <Modal
                isOpen={isPointsModalOpen}
                onClose={() => setIsPointsModalOpen(false)}
                title={pointsAction === 'add' ? 'Tambah Poin' : 'Tukar Poin'}
            >
                <form onSubmit={handlePointsSubmit} className="space-y-4">
                    <div className="text-center py-4">
                        <p className="text-muted mb-2">Poin Saat Ini</p>
                        <p className="text-3xl font-bold flex items-center justify-center gap-2">
                            <Star size={28} style={{ color: '#f59e0b' }} />
                            {customer.loyalty_points.toLocaleString()}
                        </p>
                    </div>

                    <Input
                        label={pointsAction === 'add' ? 'Jumlah Poin' : 'Poin Ditukar'}
                        type="number"
                        value={data.points}
                        onChange={(e) => setData('points', e.target.value)}
                        placeholder="0"
                        min="1"
                        max={pointsAction === 'redeem' ? customer.loyalty_points : undefined}
                        required
                    />

                    {pointsAction === 'add' && (
                        <Input
                            label="Alasan"
                            value={data.reason}
                            onChange={(e) => setData('reason', e.target.value)}
                            placeholder="Contoh: Bonus ulang tahun"
                        />
                    )}

                    {pointsAction === 'redeem' && (
                        <div className="p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                            <p className="text-sm text-muted">
                                Nilai tukar: <strong>{formatCurrency(parseInt(data.points || '0') * 100)}</strong>
                            </p>
                            <p className="text-xs text-muted mt-1">1 poin = Rp 100</p>
                        </div>
                    )}

                    <div className="flex gap-3 justify-end pt-4">
                        <Button variant="secondary" type="button" onClick={() => setIsPointsModalOpen(false)}>
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            isLoading={processing}
                            variant={pointsAction === 'add' ? 'primary' : 'danger'}
                        >
                            {pointsAction === 'add' ? 'Tambah Poin' : 'Tukar Poin'}
                        </Button>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
