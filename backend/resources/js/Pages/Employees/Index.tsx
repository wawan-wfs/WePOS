import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody, Badge, Table, Button, Input, Select, Modal, useToast } from '@/Components/ui';
import { Users, Plus, Edit, Trash2, Search, Shield, ToggleLeft, ToggleRight } from 'lucide-react';
import type { User, PaginatedData } from '@/types';

interface Role {
    id: number;
    name: string;
}

interface EmployeesIndexProps {
    employees: PaginatedData<User>;
    roles: Role[];
    filters: {
        search: string;
        role: string;
        is_active: string;
    };
}

export default function EmployeesIndex({ employees, roles, filters }: EmployeesIndexProps) {
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [employeeToDelete, setEmployeeToDelete] = useState<User | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const toast = useToast();

    const handleDelete = () => {
        if (!employeeToDelete) return;
        setIsDeleting(true);
        router.delete(`/employees/${employeeToDelete.id}`, {
            onFinish: () => {
                setIsDeleting(false);
                setIsDeleteModalOpen(false);
                setEmployeeToDelete(null);
            },
            onSuccess: () => toast.success('Karyawan berhasil dihapus'),
            onError: () => toast.error('Gagal menghapus karyawan'),
        });
    };

    const handleToggleStatus = (employee: User) => {
        router.post(`/employees/${employee.id}/toggle-status`, {}, {
            onSuccess: () => toast.success('Status karyawan diperbarui'),
        });
    };

    const roleColors: Record<string, string> = {
        owner: '#6366f1',
        manager: '#10b981',
        cashier: '#f59e0b',
        staff: '#8b5cf6',
    };

    const columns = [
        {
            key: 'name',
            header: 'Karyawan',
            render: (employee: User) => (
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
                        {employee.name.charAt(0).toUpperCase()}
                    </div>
                    <div>
                        <p className="font-medium">{employee.name}</p>
                        <p className="text-xs text-muted">{employee.email}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'role',
            header: 'Peran',
            render: (employee: User) => {
                const roleName = employee.roles?.[0]?.name || 'staff';
                return (
                    <div className="flex items-center gap-2">
                        <Shield size={14} style={{ color: roleColors[roleName] || '#6b7280' }} />
                        <span className="capitalize">{roleName}</span>
                    </div>
                );
            },
        },
        {
            key: 'status',
            header: 'Status',
            render: (employee: User) => (
                <button
                    onClick={() => handleToggleStatus(employee)}
                    className="flex items-center gap-2 cursor-pointer"
                    title={employee.is_active !== false ? 'Klik untuk nonaktifkan' : 'Klik untuk aktifkan'}
                >
                    {employee.is_active !== false ? (
                        <>
                            <ToggleRight size={20} style={{ color: '#10b981' }} />
                            <Badge variant="success">Aktif</Badge>
                        </>
                    ) : (
                        <>
                            <ToggleLeft size={20} style={{ color: '#6b7280' }} />
                            <Badge variant="neutral">Nonaktif</Badge>
                        </>
                    )}
                </button>
            ),
        },
        {
            key: 'created_at',
            header: 'Bergabung',
            render: (employee: User) => (
                <span className="text-sm text-muted">
                    {new Date(employee.created_at).toLocaleDateString('id-ID', {
                        day: 'numeric',
                        month: 'short',
                        year: 'numeric'
                    })}
                </span>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (employee: User) => (
                <div className="flex items-center justify-end gap-2">
                    <Link href={`/employees/${employee.id}/edit`}>
                        <Button variant="ghost" size="sm" className="btn-icon">
                            <Edit size={16} />
                        </Button>
                    </Link>
                    <Button
                        variant="ghost"
                        size="sm"
                        className="btn-icon"
                        onClick={() => {
                            setEmployeeToDelete(employee);
                            setIsDeleteModalOpen(true);
                        }}
                    >
                        <Trash2 size={16} style={{ color: '#ef4444' }} />
                    </Button>
                </div>
            ),
        },
    ];

    // Stats
    const totalEmployees = employees.total || 0;
    const activeEmployees = employees.data?.filter(e => e.is_active !== false).length || 0;

    return (
        <AuthenticatedLayout
            title="Karyawan"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Karyawan</h1>
                        <p className="page-subtitle">Kelola karyawan dan akses pengguna</p>
                    </div>
                    <Link href="/employees/create">
                        <Button leftIcon={<Plus size={18} />}>
                            Tambah Karyawan
                        </Button>
                    </Link>
                </div>
            }
        >
            <Head title="Karyawan" />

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
                            <Users size={24} style={{ color: '#818cf8' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{totalEmployees}</p>
                            <p className="text-sm text-muted">Total Karyawan</p>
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
                            <Users size={24} style={{ color: '#10b981' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{activeEmployees}</p>
                            <p className="text-sm text-muted">Aktif</p>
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
                            <Shield size={24} style={{ color: '#8b5cf6' }} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold">{roles.length}</p>
                            <p className="text-sm text-muted">Peran</p>
                        </div>
                    </CardBody>
                </Card>
            </div>

            {/* Filters */}
            <Card className="mb-6">
                <CardBody>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <Input
                            placeholder="Cari karyawan..."
                            leftAddon={<Search size={18} />}
                            defaultValue={filters.search}
                            onChange={(e) => {
                                router.get('/employees', { ...filters, search: e.target.value }, { preserveState: true });
                            }}
                        />
                        <Select
                            options={[
                                { value: '', label: 'Semua Peran' },
                                ...roles.map(r => ({ value: r.name, label: r.name.charAt(0).toUpperCase() + r.name.slice(1) }))
                            ]}
                            value={filters.role}
                            onChange={(e) => {
                                router.get('/employees', { ...filters, role: e.target.value }, { preserveState: true });
                            }}
                        />
                        <Select
                            options={[
                                { value: '', label: 'Semua Status' },
                                { value: 'true', label: 'Aktif' },
                                { value: 'false', label: 'Nonaktif' },
                            ]}
                            value={filters.is_active}
                            onChange={(e) => {
                                router.get('/employees', { ...filters, is_active: e.target.value }, { preserveState: true });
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
                        data={employees.data || []}
                        keyExtractor={(e) => e.id}
                        emptyMessage="Belum ada karyawan"
                    />
                </CardBody>
            </Card>

            {/* Pagination info */}
            {employees.total > 0 && (
                <div className="mt-4 text-sm text-muted text-center">
                    Menampilkan {employees.data?.length || 0} dari {employees.total} karyawan
                </div>
            )}

            {/* Delete Modal */}
            <Modal
                isOpen={isDeleteModalOpen}
                onClose={() => setIsDeleteModalOpen(false)}
                title="Hapus Karyawan"
            >
                <div className="space-y-4">
                    <p>
                        Apakah Anda yakin ingin menghapus karyawan{' '}
                        <strong>{employeeToDelete?.name}</strong>?
                    </p>
                    <div className="flex gap-3 justify-end">
                        <Button variant="secondary" onClick={() => setIsDeleteModalOpen(false)}>
                            Batal
                        </Button>
                        <Button variant="danger" onClick={handleDelete} isLoading={isDeleting}>
                            Hapus
                        </Button>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
