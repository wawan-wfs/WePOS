import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Input, Select, Modal, Table, useToast } from '@/Components/ui';
import { Percent, Tag, Plus, Edit, Trash2, Calendar, Gift, TrendingUp } from 'lucide-react';

interface Discount {
    id: number;
    name: string;
    code: string;
    type: 'percentage' | 'fixed';
    value: number;
    min_order: number;
    max_discount?: number;
    start_date?: string;
    end_date?: string;
    usage_count: number;
    usage_limit?: number;
    is_active: boolean;
}

interface DiscountsIndexProps {
    discounts: Discount[];
    stats: {
        total_discounts: number;
        active_discounts: number;
        total_uses: number;
    };
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const formatDate = (dateString?: string) => {
    if (!dateString) return '-';
    return new Date(dateString).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};

export default function DiscountsIndex({ discounts, stats }: DiscountsIndexProps) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingDiscount, setEditingDiscount] = useState<Discount | null>(null);

    const { data, setData, reset } = useForm({
        name: '',
        code: '',
        type: 'percentage',
        value: '',
        min_order: '',
        max_discount: '',
        start_date: '',
        end_date: '',
        usage_limit: '',
    });

    const openCreateModal = () => {
        setEditingDiscount(null);
        reset();
        setIsModalOpen(true);
    };

    const openEditModal = (discount: Discount) => {
        setEditingDiscount(discount);
        setData({
            name: discount.name,
            code: discount.code,
            type: discount.type,
            value: discount.value.toString(),
            min_order: discount.min_order.toString(),
            max_discount: discount.max_discount?.toString() || '',
            start_date: discount.start_date || '',
            end_date: discount.end_date || '',
            usage_limit: discount.usage_limit?.toString() || '',
        });
        setIsModalOpen(true);
    };

    const toast = useToast();

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editingDiscount) {
            router.put(`/discounts/${editingDiscount.id}`, data, {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    setEditingDiscount(null);
                    toast.success('Diskon berhasil diperbarui');
                },
                onError: () => toast.error('Gagal memperbarui diskon'),
            });
        } else {
            router.post('/discounts', data, {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    toast.success('Diskon berhasil ditambahkan');
                },
                onError: () => toast.error('Gagal menambahkan diskon'),
            });
        }
    };

    const handleDelete = (discount: Discount) => {
        if (confirm(`Hapus diskon "${discount.name}"?`)) {
            router.delete(`/discounts/${discount.id}`, {
                onSuccess: () => toast.success('Diskon berhasil dihapus'),
            });
        }
    };

    const columns = [
        {
            key: 'name',
            header: 'Nama & Kode',
            render: (discount: Discount) => (
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '40px',
                        height: '40px',
                        background: discount.type === 'percentage'
                            ? 'linear-gradient(135deg, #6366f1, #8b5cf6)'
                            : 'linear-gradient(135deg, #10b981, #059669)',
                        borderRadius: '10px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        color: 'white'
                    }}>
                        {discount.type === 'percentage' ? <Percent size={20} /> : <Tag size={20} />}
                    </div>
                    <div>
                        <p className="font-medium">{discount.name}</p>
                        <code className="text-xs px-2 py-0.5 rounded" style={{ background: 'var(--bg-tertiary)' }}>
                            {discount.code}
                        </code>
                    </div>
                </div>
            ),
        },
        {
            key: 'value',
            header: 'Nilai',
            render: (discount: Discount) => (
                <div>
                    <p className="font-semibold" style={{ color: '#10b981' }}>
                        {discount.type === 'percentage' ? `${discount.value}%` : formatCurrency(discount.value)}
                    </p>
                    {discount.max_discount && (
                        <p className="text-xs text-muted">Max: {formatCurrency(discount.max_discount)}</p>
                    )}
                </div>
            ),
        },
        {
            key: 'min_order',
            header: 'Min. Order',
            render: (discount: Discount) => (
                <span>{formatCurrency(discount.min_order)}</span>
            ),
        },
        {
            key: 'period',
            header: 'Periode',
            render: (discount: Discount) => (
                <div className="text-sm">
                    {!discount.start_date && !discount.end_date ? (
                        <span className="text-muted">Tidak terbatas</span>
                    ) : (
                        <>
                            <p>{formatDate(discount.start_date)}</p>
                            <p className="text-muted">s/d {formatDate(discount.end_date)}</p>
                        </>
                    )}
                </div>
            ),
        },
        {
            key: 'usage',
            header: 'Penggunaan',
            render: (discount: Discount) => (
                <div>
                    <p className="font-medium">{discount.usage_count}x</p>
                    {discount.usage_limit && (
                        <p className="text-xs text-muted">/ {discount.usage_limit} limit</p>
                    )}
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (discount: Discount) => (
                <Badge variant={discount.is_active ? 'success' : 'neutral'}>
                    {discount.is_active ? 'Aktif' : 'Nonaktif'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (discount: Discount) => (
                <div className="flex items-center justify-end gap-2">
                    <Button variant="ghost" size="sm" onClick={() => openEditModal(discount)}>
                        <Edit size={16} />
                    </Button>
                    <Button variant="ghost" size="sm" onClick={() => handleDelete(discount)}>
                        <Trash2 size={16} style={{ color: '#ef4444' }} />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Diskon & Promo"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Diskon & Promo</h1>
                        <p className="page-subtitle">Kelola diskon dan kode promo</p>
                    </div>
                    <Button leftIcon={<Plus size={18} />} onClick={openCreateModal}>
                        Tambah Diskon
                    </Button>
                </div>
            }
        >
            <Head title="Diskon & Promo" />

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
                            <Tag size={24} style={{ color: '#818cf8' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.total_discounts}</p>
                            <p className="text-sm text-muted">Total Diskon</p>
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
                            <Gift size={24} style={{ color: '#10b981' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.active_discounts}</p>
                            <p className="text-sm text-muted">Diskon Aktif</p>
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
                            <TrendingUp size={24} style={{ color: '#f59e0b' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.total_uses}</p>
                            <p className="text-sm text-muted">Total Penggunaan</p>
                        </div>
                    </CardBody>
                </Card>
            </div>

            {/* Table */}
            <Card>
                <CardBody>
                    <Table
                        columns={columns}
                        data={discounts}
                        keyExtractor={(d) => d.id}
                        emptyMessage="Belum ada diskon"
                    />
                </CardBody>
            </Card>

            {/* Modal */}
            <Modal
                isOpen={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                title={editingDiscount ? 'Edit Diskon' : 'Tambah Diskon'}
                size="lg"
            >
                <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '1rem' }}>
                    <div className="grid grid-cols-2 gap-4">
                        <Input
                            label="Nama Diskon"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder="Contoh: Diskon Akhir Tahun"
                        />
                        <Input
                            label="Kode Promo"
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value.toUpperCase())}
                            placeholder="NEWYEAR2025"
                        />
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                        <Select
                            label="Tipe Diskon"
                            options={[
                                { value: 'percentage', label: 'Persentase (%)' },
                                { value: 'fixed', label: 'Nominal (Rp)' },
                            ]}
                            value={data.type}
                            onChange={(e) => setData('type', e.target.value)}
                        />
                        <Input
                            label={data.type === 'percentage' ? 'Nilai (%)' : 'Nilai (Rp)'}
                            type="number"
                            value={data.value}
                            onChange={(e) => setData('value', e.target.value)}
                            placeholder={data.type === 'percentage' ? '20' : '25000'}
                        />
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                        <Input
                            label="Minimum Order (Rp)"
                            type="number"
                            value={data.min_order}
                            onChange={(e) => setData('min_order', e.target.value)}
                            placeholder="100000"
                        />
                        {data.type === 'percentage' && (
                            <Input
                                label="Max Diskon (Rp)"
                                type="number"
                                value={data.max_discount}
                                onChange={(e) => setData('max_discount', e.target.value)}
                                placeholder="50000"
                            />
                        )}
                    </div>

                    <div className="grid grid-cols-2 gap-4">
                        <Input
                            label="Tanggal Mulai"
                            type="date"
                            value={data.start_date}
                            onChange={(e) => setData('start_date', e.target.value)}
                        />
                        <Input
                            label="Tanggal Berakhir"
                            type="date"
                            value={data.end_date}
                            onChange={(e) => setData('end_date', e.target.value)}
                        />
                    </div>

                    <Input
                        label="Batas Penggunaan"
                        type="number"
                        value={data.usage_limit}
                        onChange={(e) => setData('usage_limit', e.target.value)}
                        placeholder="Kosongkan untuk tidak terbatas"
                    />

                    <div className="flex justify-end gap-3 pt-4">
                        <Button variant="secondary" onClick={() => setIsModalOpen(false)}>
                            Batal
                        </Button>
                        <Button type="submit">
                            {editingDiscount ? 'Simpan Perubahan' : 'Tambah Diskon'}
                        </Button>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
