import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Badge, Card, CardHeader, CardTitle, CardBody, Table } from '@/Components/ui';
import { ArrowLeft, Clock, Banknote, CreditCard, QrCode, Wallet } from 'lucide-react';
import type { Shift, Order, CashDrawerLog } from '@/types';

interface ShowShiftProps {
    shift: Shift;
    stats: {
        total_orders: number;
        completed_orders: number;
        cancelled_orders: number;
        total_sales: number;
        payment_breakdown: {
            cash: number;
            card: number;
            transfer: number;
            qris: number;
            other: number;
        };
    };
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const formatDate = (date: string) => {
    return new Date(date).toLocaleDateString('id-ID', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

export default function ShowShift({ shift, stats }: ShowShiftProps) {
    const cashLogColumns = [
        {
            key: 'type',
            header: 'Tipe',
            render: (log: CashDrawerLog) => (
                <Badge variant={log.type === 'cash_in' ? 'success' : 'danger'}>
                    {log.type === 'cash_in' ? 'Masuk' : 'Keluar'}
                </Badge>
            ),
        },
        {
            key: 'amount',
            header: 'Jumlah',
            render: (log: CashDrawerLog) => formatCurrency(log.amount),
        },
        {
            key: 'reason',
            header: 'Alasan',
            render: (log: CashDrawerLog) => log.reason,
        },
        {
            key: 'user',
            header: 'Oleh',
            render: (log: CashDrawerLog) => log.user?.name || '-',
        },
    ];

    return (
        <AuthenticatedLayout
            title={`Shift #${shift.id}`}
            header={
                <div className="flex items-center gap-4">
                    <Link href="/shifts">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={18} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Detail Shift</h1>
                        <p className="page-subtitle">{shift.user?.name} - {formatDate(shift.opened_at)}</p>
                    </div>
                    <Badge variant={shift.status === 'open' ? 'success' : 'neutral'} className="ml-auto">
                        {shift.status === 'open' ? 'Aktif' : 'Selesai'}
                    </Badge>
                </div>
            }
        >
            <Head title={`Shift #${shift.id}`} />

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Stats */}
                <div className="lg:col-span-2 space-y-6">
                    {/* Summary Cards */}
                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                        <Card>
                            <CardBody className="text-center">
                                <p className="text-2xl font-bold text-primary-400">{stats.completed_orders}</p>
                                <p className="text-sm text-muted">Transaksi</p>
                            </CardBody>
                        </Card>
                        <Card>
                            <CardBody className="text-center">
                                <p className="text-2xl font-bold text-success-500">{formatCurrency(stats.total_sales)}</p>
                                <p className="text-sm text-muted">Total Penjualan</p>
                            </CardBody>
                        </Card>
                        <Card>
                            <CardBody className="text-center">
                                <p className="text-2xl font-bold">{formatCurrency(shift.opening_cash)}</p>
                                <p className="text-sm text-muted">Kas Awal</p>
                            </CardBody>
                        </Card>
                        <Card>
                            <CardBody className="text-center">
                                <p className="text-2xl font-bold">
                                    {shift.closing_cash !== null && shift.closing_cash !== undefined
                                        ? formatCurrency(shift.closing_cash)
                                        : '-'}
                                </p>
                                <p className="text-sm text-muted">Kas Akhir</p>
                            </CardBody>
                        </Card>
                    </div>

                    {/* Payment Breakdown */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Breakdown Pembayaran</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <div className="grid grid-cols-2 sm:grid-cols-5 gap-4">
                                <div className="flex items-center gap-3 p-3 bg-tertiary rounded-lg">
                                    <Banknote className="text-success-500" size={24} />
                                    <div>
                                        <p className="text-xs text-muted">Cash</p>
                                        <p className="font-semibold">{formatCurrency(stats.payment_breakdown.cash)}</p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-3 p-3 bg-tertiary rounded-lg">
                                    <CreditCard className="text-primary-400" size={24} />
                                    <div>
                                        <p className="text-xs text-muted">Card</p>
                                        <p className="font-semibold">{formatCurrency(stats.payment_breakdown.card)}</p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-3 p-3 bg-tertiary rounded-lg">
                                    <Wallet className="text-warning-500" size={24} />
                                    <div>
                                        <p className="text-xs text-muted">Transfer</p>
                                        <p className="font-semibold">{formatCurrency(stats.payment_breakdown.transfer)}</p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-3 p-3 bg-tertiary rounded-lg">
                                    <QrCode className="text-secondary" size={24} />
                                    <div>
                                        <p className="text-xs text-muted">QRIS</p>
                                        <p className="font-semibold">{formatCurrency(stats.payment_breakdown.qris)}</p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-3 p-3 bg-tertiary rounded-lg">
                                    <Wallet className="text-muted" size={24} />
                                    <div>
                                        <p className="text-xs text-muted">Lainnya</p>
                                        <p className="font-semibold">{formatCurrency(stats.payment_breakdown.other)}</p>
                                    </div>
                                </div>
                            </div>
                        </CardBody>
                    </Card>

                    {/* Cash Drawer Logs */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Kas Masuk/Keluar</CardTitle>
                        </CardHeader>
                        <CardBody className="p-0">
                            <Table
                                columns={cashLogColumns}
                                data={shift.cash_logs || []}
                                keyExtractor={(log) => log.id}
                                emptyMessage="Tidak ada kas masuk/keluar"
                            />
                        </CardBody>
                    </Card>
                </div>

                {/* Sidebar */}
                <div className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Informasi Shift</CardTitle>
                        </CardHeader>
                        <CardBody className="space-y-4">
                            <div>
                                <p className="text-sm text-muted">Kasir</p>
                                <p className="font-medium">{shift.user?.name}</p>
                            </div>
                            <div>
                                <p className="text-sm text-muted">Dibuka</p>
                                <p className="font-medium">{formatDate(shift.opened_at)}</p>
                            </div>
                            {shift.closed_at && (
                                <div>
                                    <p className="text-sm text-muted">Ditutup</p>
                                    <p className="font-medium">{formatDate(shift.closed_at)}</p>
                                </div>
                            )}
                            {shift.cash_difference !== null && shift.cash_difference !== undefined && (
                                <div>
                                    <p className="text-sm text-muted">Selisih Kas</p>
                                    <p className={`font-medium ${shift.cash_difference >= 0 ? 'text-success-500' : 'text-danger-500'}`}>
                                        {formatCurrency(shift.cash_difference)}
                                    </p>
                                </div>
                            )}
                            {shift.notes && (
                                <div>
                                    <p className="text-sm text-muted">Catatan</p>
                                    <p>{shift.notes}</p>
                                </div>
                            )}
                        </CardBody>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
