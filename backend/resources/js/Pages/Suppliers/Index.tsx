import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Input, Modal, Table, useToast } from '@/Components/ui';
import { Building, Phone, Mail, MapPin, Plus, Edit, Trash2, ShoppingCart, DollarSign } from 'lucide-react';

interface Supplier {
    id: number;
    name: string;
    contact_person: string;
    phone: string;
    email?: string;
    address?: string;
    category: string;
    status: string;
    total_orders: number;
    total_value: number;
    last_order?: string;
}

interface SuppliersIndexProps {
    suppliers: Supplier[];
    stats: {
        total_suppliers: number;
        active_suppliers: number;
        total_orders: number;
        total_value: number;
    };
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

export default function SuppliersIndex({ suppliers, stats }: SuppliersIndexProps) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingSupplier, setEditingSupplier] = useState<Supplier | null>(null);

    const { data, setData, post, put, processing, reset } = useForm({
        name: '',
        contact_person: '',
        phone: '',
        email: '',
        address: '',
        category: '',
    });

    const openCreateModal = () => {
        setEditingSupplier(null);
        reset();
        setIsModalOpen(true);
    };

    const openEditModal = (supplier: Supplier) => {
        setEditingSupplier(supplier);
        setData({
            name: supplier.name,
            contact_person: supplier.contact_person,
            phone: supplier.phone,
            email: supplier.email || '',
            address: supplier.address || '',
            category: supplier.category,
        });
        setIsModalOpen(true);
    };

    const toast = useToast();

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editingSupplier) {
            put(`/suppliers/${editingSupplier.id}`, {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    toast.success('Supplier berhasil diperbarui');
                },
                onError: () => toast.error('Gagal memperbarui supplier'),
            });
        } else {
            post('/suppliers', {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    toast.success('Supplier berhasil ditambahkan');
                },
                onError: () => toast.error('Gagal menambahkan supplier'),
            });
        }
    };

    const columns = [
        {
            key: 'name',
            header: 'Supplier',
            render: (s: Supplier) => (
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '40px',
                        height: '40px',
                        background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                        borderRadius: '10px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        color: 'white',
                        fontWeight: 'bold'
                    }}>
                        {s.name.charAt(0)}
                    </div>
                    <div>
                        <p className="font-medium">{s.name}</p>
                        <p className="text-xs text-muted">{s.contact_person}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'contact',
            header: 'Kontak',
            render: (s: Supplier) => (
                <div className="text-sm">
                    <p className="flex items-center gap-1"><Phone size={12} /> {s.phone}</p>
                    {s.email && <p className="flex items-center gap-1 text-muted"><Mail size={12} /> {s.email}</p>}
                </div>
            ),
        },
        {
            key: 'category',
            header: 'Kategori',
            render: (s: Supplier) => <Badge variant="neutral">{s.category}</Badge>,
        },
        {
            key: 'orders',
            header: 'Total Order',
            render: (s: Supplier) => (
                <div>
                    <p className="font-medium">{s.total_orders}x</p>
                    <p className="text-xs text-muted">{formatCurrency(s.total_value)}</p>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (s: Supplier) => (
                <Badge variant={s.status === 'active' ? 'success' : 'neutral'}>
                    {s.status === 'active' ? 'Aktif' : 'Nonaktif'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (s: Supplier) => (
                <div className="flex items-center justify-end gap-2">
                    <Button variant="ghost" size="sm" onClick={() => openEditModal(s)}>
                        <Edit size={16} />
                    </Button>
                    <Button variant="ghost" size="sm" onClick={() => router.delete(`/suppliers/${s.id}`)}>
                        <Trash2 size={16} style={{ color: '#ef4444' }} />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Suppliers"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Suppliers</h1>
                        <p className="page-subtitle">Kelola supplier dan vendor</p>
                    </div>
                    <Button leftIcon={<Plus size={18} />} onClick={openCreateModal}>
                        Tambah Supplier
                    </Button>
                </div>
            }
        >
            <Head title="Suppliers" />

            {/* Stats */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                <Card>
                    <CardBody className="text-center p-4">
                        <Building size={24} style={{ color: '#6366f1', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{stats.total_suppliers}</p>
                        <p className="text-sm text-muted">Total Supplier</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <Building size={24} style={{ color: '#10b981', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{stats.active_suppliers}</p>
                        <p className="text-sm text-muted">Supplier Aktif</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <ShoppingCart size={24} style={{ color: '#f59e0b', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{stats.total_orders}</p>
                        <p className="text-sm text-muted">Total Order</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <DollarSign size={24} style={{ color: '#8b5cf6', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{formatCurrency(stats.total_value)}</p>
                        <p className="text-sm text-muted">Total Nilai</p>
                    </CardBody>
                </Card>
            </div>

            {/* Table */}
            <Card>
                <CardBody>
                    <Table
                        columns={columns}
                        data={suppliers}
                        keyExtractor={(s) => s.id}
                        emptyMessage="Belum ada supplier"
                    />
                </CardBody>
            </Card>

            {/* Modal */}
            <Modal
                isOpen={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                title={editingSupplier ? 'Edit Supplier' : 'Tambah Supplier'}
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <Input
                        label="Nama Supplier"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        required
                    />
                    <Input
                        label="Contact Person"
                        value={data.contact_person}
                        onChange={(e) => setData('contact_person', e.target.value)}
                        required
                    />
                    <div className="grid grid-cols-2 gap-4">
                        <Input
                            label="Telepon"
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                            required
                        />
                        <Input
                            label="Email"
                            type="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                        />
                    </div>
                    <Input
                        label="Alamat"
                        value={data.address}
                        onChange={(e) => setData('address', e.target.value)}
                    />
                    <Input
                        label="Kategori"
                        value={data.category}
                        onChange={(e) => setData('category', e.target.value)}
                        placeholder="Bahan Baku, Packaging, dll"
                    />
                    <div className="flex justify-end gap-3 pt-4">
                        <Button variant="secondary" type="button" onClick={() => setIsModalOpen(false)}>
                            Batal
                        </Button>
                        <Button type="submit" isLoading={processing}>
                            {editingSupplier ? 'Simpan' : 'Tambah'}
                        </Button>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
