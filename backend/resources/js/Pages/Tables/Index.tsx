import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody, Badge, Button, useToast } from '@/Components/ui';
import { Users, Clock, ShoppingCart, Eye, Utensils, Coffee, Star } from 'lucide-react';
import type { Order } from '@/types';

interface Table {
    id: number;
    name: string;
    capacity: number;
    zone: string;
    x: number;
    y: number;
}

interface TablesIndexProps {
    tables: Table[];
    activeOrders: Record<string, Order[]>;
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const zoneIcons: Record<string, React.ReactNode> = {
    Indoor: <Utensils size={16} />,
    Outdoor: <Coffee size={16} />,
    VIP: <Star size={16} />,
};

const zoneColors: Record<string, string> = {
    Indoor: '#6366f1',
    Outdoor: '#10b981',
    VIP: '#f59e0b',
};

export default function TablesIndex({ tables, activeOrders }: TablesIndexProps) {
    const [selectedZone, setSelectedZone] = useState<string | null>(null);

    const zones = [...new Set(tables.map(t => t.zone))];

    const filteredTables = selectedZone
        ? tables.filter(t => t.zone === selectedZone)
        : tables;

    const getTableStatus = (table: Table) => {
        const orders = activeOrders[table.name] || [];
        if (orders.length === 0) return 'available';
        if (orders.some(o => o.status === 'ready')) return 'ready';
        if (orders.some(o => o.status === 'processing')) return 'occupied';
        return 'occupied';
    };

    const statusColors: Record<string, { bg: string; border: string; text: string }> = {
        available: { bg: 'rgba(16, 185, 129, 0.1)', border: '#10b981', text: '#10b981' },
        occupied: { bg: 'rgba(99, 102, 241, 0.1)', border: '#6366f1', text: '#6366f1' },
        ready: { bg: 'rgba(245, 158, 11, 0.1)', border: '#f59e0b', text: '#f59e0b' },
        reserved: { bg: 'rgba(139, 92, 246, 0.1)', border: '#8b5cf6', text: '#8b5cf6' },
    };

    const statusLabels: Record<string, string> = {
        available: 'Tersedia',
        occupied: 'Terisi',
        ready: 'Siap Antar',
        reserved: 'Reservasi',
    };

    // Stats
    const totalTables = tables.length;
    const occupiedTables = tables.filter(t => getTableStatus(t) !== 'available').length;
    const availableTables = totalTables - occupiedTables;

    return (
        <AuthenticatedLayout
            title="Meja"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Manajemen Meja</h1>
                        <p className="page-subtitle">Lihat status dan kelola meja</p>
                    </div>
                    <div className="flex items-center gap-3">
                        {/* Zone Filter */}
                        <div className="flex gap-2">
                            <button
                                onClick={() => setSelectedZone(null)}
                                className={`px-3 py-1.5 rounded-lg text-sm font-medium transition-all ${selectedZone === null ? 'ring-2 ring-offset-2' : ''
                                    }`}
                                style={{
                                    background: 'var(--bg-tertiary)',
                                    color: 'var(--text-primary)',
                                }}
                            >
                                Semua
                            </button>
                            {zones.map(zone => (
                                <button
                                    key={zone}
                                    onClick={() => setSelectedZone(zone)}
                                    className={`px-3 py-1.5 rounded-lg text-sm font-medium flex items-center gap-1.5 transition-all ${selectedZone === zone ? 'ring-2 ring-offset-2' : ''
                                        }`}
                                    style={{
                                        background: `${zoneColors[zone]}20`,
                                        color: zoneColors[zone],
                                    }}
                                >
                                    {zoneIcons[zone]} {zone}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
            }
        >
            <Head title="Meja" />

            {/* Stats */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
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
                            <Users size={24} style={{ color: '#10b981' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{availableTables}</p>
                            <p className="text-sm text-muted">Meja Tersedia</p>
                        </div>
                    </CardBody>
                </Card>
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
                            <ShoppingCart size={24} style={{ color: '#6366f1' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{occupiedTables}</p>
                            <p className="text-sm text-muted">Meja Terisi</p>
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
                            <Utensils size={24} style={{ color: '#f59e0b' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{totalTables}</p>
                            <p className="text-sm text-muted">Total Meja</p>
                        </div>
                    </CardBody>
                </Card>
            </div>

            {/* Tables Grid */}
            <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
                {filteredTables.map(table => {
                    const status = getTableStatus(table);
                    const orders = activeOrders[table.name] || [];
                    const colors = statusColors[status];

                    return (
                        <Card
                            key={table.id}
                            className="cursor-pointer hover:scale-105 transition-transform"
                            style={{
                                background: colors.bg,
                                border: `2px solid ${colors.border}`,
                            }}
                        >
                            <CardBody className="text-center p-4">
                                <div className="flex justify-between items-start mb-2">
                                    <span
                                        className="text-xs px-2 py-0.5 rounded"
                                        style={{ background: `${zoneColors[table.zone]}30`, color: zoneColors[table.zone] }}
                                    >
                                        {table.zone}
                                    </span>
                                    <span className="text-xs text-muted flex items-center gap-1">
                                        <Users size={12} /> {table.capacity}
                                    </span>
                                </div>

                                <h3 className="text-lg font-bold mb-1" style={{ color: colors.text }}>
                                    {table.name}
                                </h3>

                                <Badge
                                    variant={status === 'available' ? 'success' : status === 'ready' ? 'warning' : 'neutral'}
                                    className="text-xs"
                                >
                                    {statusLabels[status]}
                                </Badge>

                                {orders.length > 0 && (
                                    <div className="mt-3 pt-3 border-t" style={{ borderColor: colors.border }}>
                                        <p className="text-xs text-muted mb-1">Order #{orders[0].order_number}</p>
                                        <p className="font-semibold text-sm" style={{ color: colors.text }}>
                                            {formatCurrency(orders[0].total)}
                                        </p>
                                        <Link href={`/orders/${orders[0].id}`}>
                                            <Button variant="ghost" size="sm" className="mt-2">
                                                <Eye size={14} /> Detail
                                            </Button>
                                        </Link>
                                    </div>
                                )}

                                {status === 'available' && (
                                    <Link href="/pos" className="mt-3 block">
                                        <Button variant="ghost" size="sm" className="w-full">
                                            + Order Baru
                                        </Button>
                                    </Link>
                                )}
                            </CardBody>
                        </Card>
                    );
                })}
            </div>

            {/* Legend */}
            <div className="mt-6 flex flex-wrap gap-4 justify-center">
                {Object.entries(statusColors).map(([status, colors]) => (
                    <div key={status} className="flex items-center gap-2">
                        <div
                            className="w-4 h-4 rounded"
                            style={{ background: colors.bg, border: `2px solid ${colors.border}` }}
                        />
                        <span className="text-sm text-muted">{statusLabels[status]}</span>
                    </div>
                ))}
            </div>
        </AuthenticatedLayout>
    );
}
