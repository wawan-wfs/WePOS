import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Table, Modal } from '@/Components/ui';
import { Clock, DollarSign, Calendar, User, ArrowUpRight, ArrowDownRight, Eye, TrendingUp } from 'lucide-react';
import type { Shift, PaginatedData } from '@/types';

interface ShiftsIndexProps {
    shifts: PaginatedData<Shift>;
    stats: {
        total_shifts: number;
        active_shifts: number;
        total_sales_today: number;
        avg_sales_per_shift: number;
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
    return new Date(dateString).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const formatDuration = (start: string, end?: string) => {
    const startDate = new Date(start);
    const endDate = end ? new Date(end) : new Date();
    const diff = endDate.getTime() - startDate.getTime();
    const hours = Math.floor(diff / (1000 * 60 * 60));
    const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
    return `${hours}j ${minutes}m`;
};

export default function ShiftsIndex({ shifts, stats }: ShiftsIndexProps) {
    const [selectedShift, setSelectedShift] = useState<Shift | null>(null);
    const [isDetailModalOpen, setIsDetailModalOpen] = useState(false);

    const columns = [
        {
            key: 'user',
            header: 'Kasir',
            render: (shift: Shift) => (
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '40px',
                        height: '40px',
                        background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                        borderRadius: '50%',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        color: 'white',
                        fontWeight: 'bold'
                    }}>
                        {shift.user?.name?.charAt(0).toUpperCase() || 'U'}
                    </div>
                    <div>
                        <p className="font-medium">{shift.user?.name || 'Unknown'}</p>
                        <p className="text-xs text-muted">{formatDateTime(shift.opened_at)}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'duration',
            header: 'Durasi',
            render: (shift: Shift) => (
                <div className="flex items-center gap-2">
                    <Clock size={16} style={{ color: '#6b7280' }} />
                    <span>{formatDuration(shift.opened_at, shift.closed_at || undefined)}</span>
                </div>
            ),
        },
        {
            key: 'cash',
            header: 'Kas',
            render: (shift: Shift) => (
                <div className="text-sm">
                    <div className="flex items-center gap-2">
                        <ArrowUpRight size={14} style={{ color: '#10b981' }} />
                        <span>{formatCurrency(shift.opening_cash)}</span>
                    </div>
                    {shift.closed_at && (
                        <div className="flex items-center gap-2 text-muted">
                            <ArrowDownRight size={14} style={{ color: '#ef4444' }} />
                            <span>{formatCurrency(shift.closing_cash || 0)}</span>
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'sales',
            header: 'Penjualan',
            render: (shift: Shift) => (
                <div>
                    <p className="font-semibold" style={{ color: '#10b981' }}>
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
                <Badge variant={shift.status === 'open' ? 'success' : 'neutral'}>
                    {shift.status === 'open' ? 'Aktif' : 'Tutup'}
                </Badge>
            ),
        },
        {
            key: 'difference',
            header: 'Selisih',
            render: (shift: Shift) => {
                if (!shift.closed_at) return <span className="text-muted">-</span>;
                const diff = shift.cash_difference || 0;
                return (
                    <span style={{
                        color: diff === 0 ? '#6b7280' : diff > 0 ? '#10b981' : '#ef4444',
                        fontWeight: 'bold'
                    }}>
                        {diff === 0 ? 'Sesuai' : formatCurrency(diff)}
                    </span>
                );
            },
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (shift: Shift) => (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => {
                        setSelectedShift(shift);
                        setIsDetailModalOpen(true);
                    }}
                >
                    <Eye size={16} />
                </Button>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Shifts"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Riwayat Shift</h1>
                        <p className="page-subtitle">Lihat riwayat shift dan penjualan</p>
                    </div>
                    <a
                        href="/export/shifts"
                        className="px-4 py-2 rounded-lg text-sm font-medium flex items-center gap-2"
                        style={{
                            background: 'rgba(16, 185, 129, 0.15)',
                            color: '#10b981',
                            border: '1px solid rgba(16, 185, 129, 0.3)'
                        }}
                    >
                        📥 Export CSV
                    </a>
                </div>
            }
        >
            <Head title="Shifts" />

            {/* Stats */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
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
                            <Calendar size={24} style={{ color: '#818cf8' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.total_shifts}</p>
                            <p className="text-sm text-muted">Total Shift</p>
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
                            <Clock size={24} style={{ color: '#10b981' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.active_shifts}</p>
                            <p className="text-sm text-muted">Shift Aktif</p>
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
                            <DollarSign size={24} style={{ color: '#f59e0b' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{formatCurrency(stats.total_sales_today)}</p>
                            <p className="text-sm text-muted">Penjualan Hari Ini</p>
                        </div>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody style={{ display: 'flex', alignItems: 'center', gap: '1rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(139, 92, 246, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center'
                        }}>
                            <TrendingUp size={24} style={{ color: '#8b5cf6' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{formatCurrency(stats.avg_sales_per_shift)}</p>
                            <p className="text-sm text-muted">Rata-rata / Shift</p>
                        </div>
                    </CardBody>
                </Card>
            </div>

            {/* Table */}
            <Card>
                <CardBody>
                    <Table
                        columns={columns}
                        data={shifts.data || []}
                        keyExtractor={(s) => s.id}
                        emptyMessage="Belum ada riwayat shift"
                    />
                </CardBody>
            </Card>

            {/* Pagination */}
            {shifts.total > 0 && (
                <div className="mt-4 text-sm text-muted text-center">
                    Menampilkan {shifts.data?.length || 0} dari {shifts.total} shift
                </div>
            )}

            {/* Detail Modal */}
            <Modal
                isOpen={isDetailModalOpen}
                onClose={() => setIsDetailModalOpen(false)}
                title={`Shift ${selectedShift?.user?.name || ''}`}
                size="lg"
            >
                {selectedShift && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="p-4 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted mb-1">Dibuka</p>
                                <p className="font-medium">{formatDateTime(selectedShift.opened_at)}</p>
                            </div>
                            <div className="p-4 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted mb-1">Ditutup</p>
                                <p className="font-medium">
                                    {selectedShift.closed_at ? formatDateTime(selectedShift.closed_at) : 'Masih aktif'}
                                </p>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-4">
                            <div className="p-4 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted mb-1">Kas Awal</p>
                                <p className="font-medium text-lg">{formatCurrency(selectedShift.opening_cash)}</p>
                            </div>
                            <div className="p-4 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted mb-1">Kas Akhir</p>
                                <p className="font-medium text-lg">
                                    {selectedShift.closing_cash ? formatCurrency(selectedShift.closing_cash) : '-'}
                                </p>
                            </div>
                        </div>

                        <div className="p-4 rounded-lg" style={{ background: 'rgba(16, 185, 129, 0.1)' }}>
                            <p className="text-sm text-muted mb-1">Total Penjualan</p>
                            <p className="font-bold text-2xl" style={{ color: '#10b981' }}>
                                {formatCurrency(selectedShift.total_sales)}
                            </p>
                            <p className="text-sm text-muted">{selectedShift.total_transactions} transaksi</p>
                        </div>

                        {selectedShift.closed_at && (
                            <div className="grid grid-cols-2 gap-4">
                                <div className="p-4 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                    <p className="text-sm text-muted mb-1">Kas Diharapkan</p>
                                    <p className="font-medium">{formatCurrency(selectedShift.expected_cash || 0)}</p>
                                </div>
                                <div className="p-4 rounded-lg" style={{
                                    background: selectedShift.cash_difference === 0
                                        ? 'rgba(16, 185, 129, 0.1)'
                                        : 'rgba(239, 68, 68, 0.1)'
                                }}>
                                    <p className="text-sm text-muted mb-1">Selisih</p>
                                    <p className="font-medium" style={{
                                        color: selectedShift.cash_difference === 0 ? '#10b981' : '#ef4444'
                                    }}>
                                        {selectedShift.cash_difference === 0
                                            ? 'Sesuai'
                                            : formatCurrency(selectedShift.cash_difference || 0)}
                                    </p>
                                </div>
                            </div>
                        )}

                        {selectedShift.notes && (
                            <div className="p-4 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted mb-1">Catatan</p>
                                <p>{selectedShift.notes}</p>
                            </div>
                        )}

                        <div className="flex justify-end pt-4">
                            <Button variant="secondary" onClick={() => setIsDetailModalOpen(false)}>
                                Tutup
                            </Button>
                        </div>
                    </div>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
