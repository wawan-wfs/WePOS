import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Input, Select, Modal, Table } from '@/Components/ui';
import { Receipt, Plus, Edit, Trash2, Search, Calendar, DollarSign, TrendingDown } from 'lucide-react';
import type { PaginatedData } from '@/types';

interface Expense {
    id: number;
    description: string;
    amount: number;
    category: string;
    date: string;
    reference: string;
    notes: string;
    user: { id: number; name: string };
    created_at: string;
}

interface ExpensesIndexProps {
    expenses: PaginatedData<Expense>;
    stats: {
        total_today: number;
        total_month: number;
        count_month: number;
    };
    categories: string[];
    filters: {
        search: string;
        category: string;
        from: string;
        to: string;
    };
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

export default function ExpensesIndex({ expenses, stats, categories, filters }: ExpensesIndexProps) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [expenseToDelete, setExpenseToDelete] = useState<Expense | null>(null);
    const [editingExpense, setEditingExpense] = useState<Expense | null>(null);

    const { data, setData, post, put, processing, errors, reset } = useForm({
        description: '',
        amount: '',
        category: '',
        date: new Date().toISOString().split('T')[0],
        reference: '',
        notes: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editingExpense) {
            put(`/expenses/${editingExpense.id}`, {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    setEditingExpense(null);
                },
            });
        } else {
            post('/expenses', {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                },
            });
        }
    };

    const handleEdit = (expense: Expense) => {
        setEditingExpense(expense);
        setData({
            description: expense.description,
            amount: expense.amount.toString(),
            category: expense.category || '',
            date: expense.date,
            reference: expense.reference || '',
            notes: expense.notes || '',
        });
        setIsModalOpen(true);
    };

    const handleDelete = () => {
        if (!expenseToDelete) return;
        router.delete(`/expenses/${expenseToDelete.id}`, {
            onSuccess: () => {
                setIsDeleteModalOpen(false);
                setExpenseToDelete(null);
            },
        });
    };

    const openCreateModal = () => {
        setEditingExpense(null);
        reset();
        setIsModalOpen(true);
    };

    const categoryColors: Record<string, string> = {
        'Bahan Baku': '#10b981',
        'Operasional': '#6366f1',
        'Gaji': '#f59e0b',
        'Utilitas': '#8b5cf6',
        'Maintenance': '#ef4444',
        'Lainnya': '#6b7280',
    };

    const columns = [
        {
            key: 'description',
            header: 'Deskripsi',
            render: (expense: Expense) => (
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '40px',
                        height: '40px',
                        background: 'rgba(239, 68, 68, 0.15)',
                        borderRadius: '8px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center'
                    }}>
                        <Receipt size={18} style={{ color: '#ef4444' }} />
                    </div>
                    <div>
                        <p className="font-medium">{expense.description}</p>
                        {expense.reference && (
                            <p className="text-xs text-muted">Ref: {expense.reference}</p>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'category',
            header: 'Kategori',
            render: (expense: Expense) => (
                <Badge variant="neutral">
                    {expense.category || 'Lainnya'}
                </Badge>
            ),
        },
        {
            key: 'amount',
            header: 'Jumlah',
            render: (expense: Expense) => (
                <span className="font-semibold" style={{ color: '#ef4444' }}>
                    -{formatCurrency(expense.amount)}
                </span>
            ),
        },
        {
            key: 'date',
            header: 'Tanggal',
            render: (expense: Expense) => (
                <span className="text-sm text-muted">
                    {new Date(expense.date).toLocaleDateString('id-ID', {
                        day: 'numeric',
                        month: 'short',
                        year: 'numeric'
                    })}
                </span>
            ),
        },
        {
            key: 'user',
            header: 'Oleh',
            render: (expense: Expense) => (
                <span className="text-sm text-muted">{expense.user?.name}</span>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (expense: Expense) => (
                <div className="flex items-center justify-end gap-2">
                    <Button variant="ghost" size="sm" onClick={() => handleEdit(expense)}>
                        <Edit size={16} />
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => {
                            setExpenseToDelete(expense);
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
            title="Pengeluaran"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Pengeluaran</h1>
                        <p className="page-subtitle">Catat dan kelola pengeluaran toko</p>
                    </div>
                    <div className="flex items-center gap-3">
                        <a
                            href="/export/expenses"
                            className="px-4 py-2 rounded-lg text-sm font-medium flex items-center gap-2"
                            style={{
                                background: 'rgba(16, 185, 129, 0.15)',
                                color: '#10b981',
                                border: '1px solid rgba(16, 185, 129, 0.3)'
                            }}
                        >
                            📥 Export
                        </a>
                        <Button leftIcon={<Plus size={18} />} onClick={openCreateModal}>
                            Tambah
                        </Button>
                    </div>
                </div>
            }
        >
            <Head title="Pengeluaran" />

            {/* Stats */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                <Card>
                    <CardBody style={{ display: 'flex', alignItems: 'center', gap: '1rem' }}>
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'rgba(239, 68, 68, 0.15)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center'
                        }}>
                            <DollarSign size={24} style={{ color: '#ef4444' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{formatCurrency(stats.total_today)}</p>
                            <p className="text-sm text-muted">Hari Ini</p>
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
                            <TrendingDown size={24} style={{ color: '#f59e0b' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{formatCurrency(stats.total_month)}</p>
                            <p className="text-sm text-muted">Bulan Ini</p>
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
                            <Receipt size={24} style={{ color: '#818cf8' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{stats.count_month}</p>
                            <p className="text-sm text-muted">Transaksi</p>
                        </div>
                    </CardBody>
                </Card>
            </div>

            {/* Filters */}
            <Card className="mb-6">
                <CardBody>
                    <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
                        <Input
                            placeholder="Cari pengeluaran..."
                            leftAddon={<Search size={18} />}
                            defaultValue={filters.search}
                        />
                        <Select
                            options={[
                                { value: '', label: 'Semua Kategori' },
                                ...categories.map(c => ({ value: c, label: c }))
                            ]}
                            value={filters.category}
                        />
                        <Input
                            type="date"
                            leftAddon={<Calendar size={18} />}
                            placeholder="Dari"
                            defaultValue={filters.from}
                        />
                        <Input
                            type="date"
                            leftAddon={<Calendar size={18} />}
                            placeholder="Sampai"
                            defaultValue={filters.to}
                        />
                    </div>
                </CardBody>
            </Card>

            {/* Table */}
            <Card>
                <CardBody>
                    <Table
                        columns={columns}
                        data={expenses.data || []}
                        keyExtractor={(e) => e.id}
                        emptyMessage="Belum ada pengeluaran"
                    />
                </CardBody>
            </Card>

            {/* Add/Edit Modal */}
            <Modal
                isOpen={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                title={editingExpense ? 'Edit Pengeluaran' : 'Tambah Pengeluaran'}
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <Input
                        label="Deskripsi"
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        error={errors.description}
                        placeholder="Contoh: Pembelian bahan baku"
                        required
                    />
                    <Input
                        label="Jumlah (Rp)"
                        type="number"
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                        error={errors.amount}
                        placeholder="0"
                        required
                    />
                    <Select
                        label="Kategori"
                        options={[
                            { value: '', label: 'Pilih kategori' },
                            { value: 'Bahan Baku', label: 'Bahan Baku' },
                            { value: 'Operasional', label: 'Operasional' },
                            { value: 'Gaji', label: 'Gaji' },
                            { value: 'Utilitas', label: 'Utilitas' },
                            { value: 'Maintenance', label: 'Maintenance' },
                            { value: 'Lainnya', label: 'Lainnya' },
                        ]}
                        value={data.category}
                        onChange={(e) => setData('category', e.target.value)}
                    />
                    <Input
                        label="Tanggal"
                        type="date"
                        value={data.date}
                        onChange={(e) => setData('date', e.target.value)}
                        error={errors.date}
                        required
                    />
                    <Input
                        label="Referensi/No. Nota"
                        value={data.reference}
                        onChange={(e) => setData('reference', e.target.value)}
                        placeholder="Opsional"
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
                            {editingExpense ? 'Simpan' : 'Tambah'}
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Delete Modal */}
            <Modal
                isOpen={isDeleteModalOpen}
                onClose={() => setIsDeleteModalOpen(false)}
                title="Hapus Pengeluaran"
            >
                <div className="space-y-4">
                    <p>
                        Hapus pengeluaran <strong>{expenseToDelete?.description}</strong>?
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
