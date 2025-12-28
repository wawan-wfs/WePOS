import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Input, Select, Modal, Table, useToast } from '@/Components/ui';
import { Calendar, Clock, Users, Phone, Edit, X, Check, Plus, ChevronLeft, ChevronRight } from 'lucide-react';

interface Reservation {
    id: number;
    customer_name: string;
    customer_phone: string;
    date: string;
    time: string;
    duration: number;
    party_size: number;
    table_id: number;
    table_name: string;
    status: string;
    notes?: string;
    created_at: string;
}

interface TableOption {
    id: number;
    name: string;
    capacity: number;
}

interface ReservationsIndexProps {
    reservations: Reservation[];
    tables: TableOption[];
    timeSlots: string[];
    selectedDate: string;
    stats: {
        today: number;
        pending: number;
        confirmed: number;
        total_guests: number;
    };
}

export default function ReservationsIndex({ reservations, tables, timeSlots, selectedDate, stats }: ReservationsIndexProps) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingReservation, setEditingReservation] = useState<Reservation | null>(null);

    const { data, setData, post, processing, reset, errors } = useForm({
        customer_name: '',
        customer_phone: '',
        date: selectedDate,
        time: '12:00',
        duration: 2,
        party_size: 2,
        table_id: '' as string | number,
        notes: '',
    });

    const handleDateChange = (days: number) => {
        const date = new Date(selectedDate);
        date.setDate(date.getDate() + days);
        router.get('/reservations', { date: date.toISOString().split('T')[0] }, { preserveState: true });
    };

    const openCreateModal = () => {
        setEditingReservation(null);
        reset();
        setData('date', selectedDate);
        setIsModalOpen(true);
    };

    const toast = useToast();

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/reservations', {
            onSuccess: () => {
                setIsModalOpen(false);
                reset();
                toast.success('Reservasi berhasil dibuat');
            },
            onError: (errors: any) => {
                const errorMsg = Object.values(errors).flat().join(', ') || 'Gagal membuat reservasi';
                toast.error(errorMsg);
            },
        });
    };

    const handleStatusUpdate = (id: number, status: string) => {
        router.post(`/reservations/${id}/status`, { status }, {
            preserveScroll: true,
            onSuccess: () => toast.success('Status reservasi diperbarui'),
        });
    };

    const statusColors: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
        confirmed: 'success',
        pending: 'warning',
        cancelled: 'danger',
        completed: 'neutral',
        no_show: 'danger',
    };

    const statusLabels: Record<string, string> = {
        confirmed: 'Dikonfirmasi',
        pending: 'Menunggu',
        cancelled: 'Dibatalkan',
        completed: 'Selesai',
        no_show: 'Tidak Datang',
    };

    const columns = [
        {
            key: 'time',
            header: 'Waktu',
            render: (r: Reservation) => (
                <div className="flex items-center gap-2">
                    <Clock size={16} style={{ color: '#6366f1' }} />
                    <span className="font-semibold">{r.time}</span>
                </div>
            ),
        },
        {
            key: 'customer',
            header: 'Pelanggan',
            render: (r: Reservation) => (
                <div>
                    <p className="font-medium">{r.customer_name}</p>
                    <p className="text-xs text-muted flex items-center gap-1">
                        <Phone size={12} /> {r.customer_phone}
                    </p>
                </div>
            ),
        },
        {
            key: 'party_size',
            header: 'Tamu',
            render: (r: Reservation) => (
                <div className="flex items-center gap-1">
                    <Users size={16} />
                    <span>{r.party_size} orang</span>
                </div>
            ),
        },
        {
            key: 'table',
            header: 'Meja',
            render: (r: Reservation) => <span>{r.table_name}</span>,
        },
        {
            key: 'duration',
            header: 'Durasi',
            render: (r: Reservation) => <span>{r.duration} jam</span>,
        },
        {
            key: 'status',
            header: 'Status',
            render: (r: Reservation) => (
                <Badge variant={statusColors[r.status] || 'neutral'}>
                    {statusLabels[r.status] || r.status}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (r: Reservation) => (
                <div className="flex items-center justify-end gap-1">
                    {r.status === 'pending' && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => handleStatusUpdate(r.id, 'confirmed')}
                        >
                            <Check size={16} style={{ color: '#10b981' }} />
                        </Button>
                    )}
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => handleStatusUpdate(r.id, 'cancelled')}
                    >
                        <X size={16} style={{ color: '#ef4444' }} />
                    </Button>
                </div>
            ),
        },
    ];

    const formatDate = (dateStr: string) => {
        return new Date(dateStr).toLocaleDateString('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    };

    return (
        <AuthenticatedLayout
            title="Reservasi"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Reservasi Meja</h1>
                        <p className="page-subtitle">Kelola reservasi pelanggan</p>
                    </div>
                    <Button leftIcon={<Plus size={18} />} onClick={openCreateModal}>
                        Tambah Reservasi
                    </Button>
                </div>
            }
        >
            <Head title="Reservasi" />

            {/* Date Navigation */}
            <Card className="mb-6">
                <CardBody>
                    <div className="flex items-center justify-between">
                        <Button variant="ghost" onClick={() => handleDateChange(-1)}>
                            <ChevronLeft size={20} />
                        </Button>
                        <div className="flex items-center gap-3">
                            <Calendar size={24} style={{ color: '#6366f1' }} />
                            <span className="text-lg font-semibold">{formatDate(selectedDate)}</span>
                        </div>
                        <Button variant="ghost" onClick={() => handleDateChange(1)}>
                            <ChevronRight size={20} />
                        </Button>
                    </div>
                </CardBody>
            </Card>

            {/* Stats */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                <Card>
                    <CardBody className="text-center p-4">
                        <p className="text-2xl font-bold" style={{ color: '#6366f1' }}>{stats.today}</p>
                        <p className="text-sm text-muted">Reservasi Hari Ini</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <p className="text-2xl font-bold" style={{ color: '#f59e0b' }}>{stats.pending}</p>
                        <p className="text-sm text-muted">Menunggu Konfirmasi</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <p className="text-2xl font-bold" style={{ color: '#10b981' }}>{stats.confirmed}</p>
                        <p className="text-sm text-muted">Dikonfirmasi</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <p className="text-2xl font-bold">{stats.total_guests}</p>
                        <p className="text-sm text-muted">Total Tamu</p>
                    </CardBody>
                </Card>
            </div>

            {/* Reservations Table */}
            <Card>
                <CardBody>
                    <Table
                        columns={columns}
                        data={reservations}
                        keyExtractor={(r) => r.id}
                        emptyMessage="Tidak ada reservasi untuk tanggal ini"
                    />
                </CardBody>
            </Card>

            {/* Create Modal */}
            <Modal
                isOpen={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                title="Tambah Reservasi"
                size="lg"
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="grid grid-cols-2 gap-4">
                        <Input
                            label="Nama Pelanggan"
                            value={data.customer_name}
                            onChange={(e) => setData('customer_name', e.target.value)}
                            placeholder="Nama lengkap"
                            required
                        />
                        <Input
                            label="No. Telepon"
                            value={data.customer_phone}
                            onChange={(e) => setData('customer_phone', e.target.value)}
                            placeholder="08xx xxxx xxxx"
                            required
                        />
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                        <Input
                            label="Tanggal"
                            type="date"
                            value={data.date}
                            onChange={(e) => setData('date', e.target.value)}
                            required
                        />
                        <Select
                            label="Waktu"
                            options={timeSlots.map(t => ({ value: t, label: t }))}
                            value={data.time}
                            onChange={(e) => setData('time', e.target.value)}
                        />
                    </div>

                    <div className="grid grid-cols-3 gap-4">
                        <Input
                            label="Jumlah Tamu"
                            type="number"
                            value={data.party_size}
                            onChange={(e) => setData('party_size', parseInt(e.target.value) || 1)}
                            min="1"
                            max="20"
                            required
                        />
                        <Input
                            label="Durasi (jam)"
                            type="number"
                            value={data.duration}
                            onChange={(e) => setData('duration', parseInt(e.target.value) || 1)}
                            min="1"
                            max="5"
                            required
                        />
                        <Select
                            label="Meja"
                            options={tables.map(t => ({ value: t.id.toString(), label: `${t.name} (${t.capacity} orang)` }))}
                            value={data.table_id?.toString() || ''}
                            onChange={(e) => setData('table_id', e.target.value)}
                        />
                    </div>

                    <Input
                        label="Catatan"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        placeholder="Catatan khusus (opsional)"
                    />

                    <div className="flex justify-end gap-3 pt-4">
                        <Button variant="secondary" type="button" onClick={() => setIsModalOpen(false)}>
                            Batal
                        </Button>
                        <Button type="submit" isLoading={processing}>
                            Simpan Reservasi
                        </Button>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
