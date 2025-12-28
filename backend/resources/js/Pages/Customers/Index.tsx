import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Input, Select, Modal, Table, useToast } from '@/Components/ui';
import { Users, Plus, Edit, Trash2, Search, Star, Gift, TrendingUp, Eye, Phone, Mail } from 'lucide-react';
import type { Customer, PaginatedData } from '@/types';

interface CustomersIndexProps {
    customers: PaginatedData<Customer>;
    stats: {
        total: number;
        new_this_month: number;
        total_points: number;
        top_spender: string;
    };
    filters: {
        search: string;
        tier: string;
        sort: string;
        dir: string;
    };
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const getTier = (points: number) => {
    if (points >= 10000) return { name: 'Platinum', color: '#a855f7', bg: 'rgba(168, 85, 247, 0.15)' };
    if (points >= 5000) return { name: 'Gold', color: '#f59e0b', bg: 'rgba(245, 158, 11, 0.15)' };
    if (points >= 1000) return { name: 'Silver', color: '#6b7280', bg: 'rgba(107, 114, 128, 0.15)' };
    return { name: 'Bronze', color: '#cd7c32', bg: 'rgba(205, 124, 50, 0.15)' };
};

export default function CustomersIndex({ customers, stats, filters }: CustomersIndexProps) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [customerToDelete, setCustomerToDelete] = useState<Customer | null>(null);
    const [editingCustomer, setEditingCustomer] = useState<Customer | null>(null);

    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: '',
        phone: '',
        email: '',
        address: '',
        notes: '',
        birthday: '',
    });

    const toast = useToast();

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editingCustomer) {
            put(`/customers/${editingCustomer.id}`, {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    setEditingCustomer(null);
                    toast.success('Pelanggan berhasil diperbarui');
                },
                onError: () => toast.error('Gagal memperbarui pelanggan'),
            });
        } else {
            post('/customers', {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    toast.success('Pelanggan berhasil ditambahkan');
                },
                onError: () => toast.error('Gagal menambahkan pelanggan'),
            });
        }
    };

    const handleEdit = (customer: Customer) => {
        setEditingCustomer(customer);
        setData({
            name: customer.name,
            phone: customer.phone || '',
            email: customer.email || '',
            address: customer.address || '',
            notes: customer.notes || '',
            birthday: '',
        });
        setIsModalOpen(true);
    };

    const handleDelete = () => {
        if (!customerToDelete) return;
        router.delete(`/customers/${customerToDelete.id}`, {
            onSuccess: () => {
                setIsDeleteModalOpen(false);
                setCustomerToDelete(null);
            },
        });
    };

    const openCreateModal = () => {
        setEditingCustomer(null);
        reset();
        setIsModalOpen(true);
    };

    const columns = [
        {
            key: 'name',
            header: 'Pelanggan',
            render: (customer: Customer) => {
                const tier = getTier(customer.loyalty_points);
                return (
                    <div className="flex items-center gap-3">
                        <div style={{
                            width: '44px',
                            height: '44px',
                            background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                            borderRadius: '50%',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            color: 'white',
                            fontWeight: 'bold',
                            fontSize: '16px'
                        }}>
                            {customer.name.charAt(0).toUpperCase()}
                        </div>
                        <div>
                            <div className="flex items-center gap-2">
                                <p className="font-medium">{customer.name}</p>
                                <span
                                    className="text-xs px-2 py-0.5 rounded-full"
                                    style={{ background: tier.bg, color: tier.color }}
                                >
                                    {tier.name}
                                </span>
                            </div>
                            <div className="flex items-center gap-3 text-xs text-muted">
                                {customer.phone && (
                                    <span className="flex items-center gap-1">
                                        <Phone size={12} /> {customer.phone}
                                    </span>
                                )}
                                {customer.email && (
                                    <span className="flex items-center gap-1">
                                        <Mail size={12} /> {customer.email}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                );
            },
        },
        {
            key: 'points',
            header: 'Poin',
            render: (customer: Customer) => (
                <div className="flex items-center gap-2">
                    <Star size={16} style={{ color: '#f59e0b' }} />
                    <span className="font-semibold">{customer.loyalty_points.toLocaleString()}</span>
                </div>
            ),
        },
        {
            key: 'transactions',
            header: 'Transaksi',
            render: (customer: Customer) => (
                <span>{customer.total_transactions}</span>
            ),
        },
        {
            key: 'total_spent',
            header: 'Total Belanja',
            render: (customer: Customer) => (
                <span className="font-medium">{formatCurrency(customer.total_spent)}</span>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (customer: Customer) => (
                <div className="flex items-center justify-end gap-2">
                    <Link href={`/customers/${customer.id}`}>
                        <Button variant="ghost" size="sm">
                            <Eye size={16} />
                        </Button>
                    </Link>
                    <Button variant="ghost" size="sm" onClick={() => handleEdit(customer)}>
                        <Edit size={16} />
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => {
                            setCustomerToDelete(customer);
                            setIsDeleteModalOpen(true);
                        }}
                    >
                        <Trash2 size={16} style={{ color: '#ef4444' }} />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Pelanggan"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Pelanggan</h1>
                        <p className="page-subtitle">Kelola data dan loyalty pelanggan</p>
                    </div>
                    <Button leftIcon={<Plus size={18} />} onClick={openCreateModal}>
                        Tambah Pelanggan
                    </Button>
                </div>
            }
        >
            <Head title="Pelanggan" />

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
                            <Users size={24} style={{ color: '#818cf8' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.total}</p>
                            <p className="text-sm text-muted">Total Pelanggan</p>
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
                            <TrendingUp size={24} style={{ color: '#10b981' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.new_this_month}</p>
                            <p className="text-sm text-muted">Baru Bulan Ini</p>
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
                            <Star size={24} style={{ color: '#f59e0b' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.total_points.toLocaleString()}</p>
                            <p className="text-sm text-muted">Total Poin</p>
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
                            <Gift size={24} style={{ color: '#8b5cf6' }} />
                        </div>
                        <div>
                            <p className="text-lg font-bold truncate" style={{ maxWidth: '150px' }}>
                                {stats.top_spender}
                            </p>
                            <p className="text-sm text-muted">Top Spender</p>
                        </div>
                    </CardBody>
                </Card>
            </div>

            {/* Filters */}
            <Card className="mb-6">
                <CardBody>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <Input
                            placeholder="Cari pelanggan..."
                            leftAddon={<Search size={18} />}
                            defaultValue={filters.search}
                            onChange={(e) => {
                                router.get('/customers', { ...filters, search: e.target.value }, { preserveState: true });
                            }}
                        />
                        <Select
                            options={[
                                { value: '', label: 'Semua Tier' },
                                { value: 'platinum', label: '💎 Platinum (10k+)' },
                                { value: 'gold', label: '🥇 Gold (5k-10k)' },
                                { value: 'silver', label: '🥈 Silver (1k-5k)' },
                                { value: 'bronze', label: '🥉 Bronze (<1k)' },
                            ]}
                            value={filters.tier}
                            onChange={(e) => {
                                router.get('/customers', { ...filters, tier: e.target.value }, { preserveState: true });
                            }}
                        />
                        <Select
                            options={[
                                { value: 'name', label: 'Urutkan: Nama' },
                                { value: 'loyalty_points', label: 'Urutkan: Poin' },
                                { value: 'total_spent', label: 'Urutkan: Total Belanja' },
                                { value: 'created_at', label: 'Urutkan: Terbaru' },
                            ]}
                            value={filters.sort}
                            onChange={(e) => {
                                router.get('/customers', { ...filters, sort: e.target.value, dir: 'desc' }, { preserveState: true });
                            }}
                        />
                    </div>
                </CardBody>
            </Card>

            {/* Table */}
            <Card>
                <CardBody>
                    <Table
                        columns={columns}
                        data={customers.data || []}
                        keyExtractor={(c) => c.id}
                        emptyMessage="Belum ada pelanggan"
                    />
                </CardBody>
            </Card>

            {/* Pagination */}
            {customers.total > 0 && (
                <div className="mt-4 text-sm text-muted text-center">
                    Menampilkan {customers.data?.length || 0} dari {customers.total} pelanggan
                </div>
            )}

            {/* Add/Edit Modal */}
            <Modal
                isOpen={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                title={editingCustomer ? 'Edit Pelanggan' : 'Tambah Pelanggan'}
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <Input
                        label="Nama"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        error={errors.name}
                        placeholder="Nama pelanggan"
                        required
                    />
                    <div className="grid grid-cols-2 gap-4">
                        <Input
                            label="No. Telepon"
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                            error={errors.phone}
                            placeholder="08xx xxxx xxxx"
                        />
                        <Input
                            label="Email"
                            type="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            error={errors.email}
                            placeholder="email@example.com"
                        />
                    </div>
                    <Input
                        label="Alamat"
                        value={data.address}
                        onChange={(e) => setData('address', e.target.value)}
                        placeholder="Alamat lengkap"
                    />
                    <Input
                        label="Tanggal Lahir"
                        type="date"
                        value={data.birthday}
                        onChange={(e) => setData('birthday', e.target.value)}
                    />
                    <Input
                        label="Catatan"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        placeholder="Catatan tambahan"
                    />
                    <div className="flex gap-3 justify-end pt-4">
                        <Button variant="secondary" type="button" onClick={() => setIsModalOpen(false)}>
                            Batal
                        </Button>
                        <Button type="submit" isLoading={processing}>
                            {editingCustomer ? 'Simpan' : 'Tambah'}
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Delete Modal */}
            <Modal
                isOpen={isDeleteModalOpen}
                onClose={() => setIsDeleteModalOpen(false)}
                title="Hapus Pelanggan"
            >
                <div className="space-y-4">
                    <p>
                        Hapus pelanggan <strong>{customerToDelete?.name}</strong>?
                        Semua riwayat transaksi akan tetap tersimpan.
                    </p>
                    <div className="flex gap-3 justify-end">
                        <Button variant="secondary" onClick={() => setIsDeleteModalOpen(false)}>
                            Batal
                        </Button>
                        <Button variant="danger" onClick={handleDelete}>
                            Hapus
                        </Button>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
