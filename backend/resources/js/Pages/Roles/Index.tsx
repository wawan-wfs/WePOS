import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Modal } from '@/Components/ui';
import { Shield, Plus, Edit, Trash2, Users, Key } from 'lucide-react';

interface Role {
    id: number;
    name: string;
    users_count: number;
    permissions_count: number;
    permissions: string[];
}

interface RolesIndexProps {
    roles: Role[];
    permissions: Record<string, Array<{ id: number; name: string }>>;
}

export default function RolesIndex({ roles, permissions }: RolesIndexProps) {
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [roleToDelete, setRoleToDelete] = useState<Role | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);
    const [expandedRole, setExpandedRole] = useState<number | null>(null);

    const handleDelete = () => {
        if (!roleToDelete) return;
        setIsDeleting(true);
        router.delete(`/roles/${roleToDelete.id}`, {
            onFinish: () => {
                setIsDeleting(false);
                setIsDeleteModalOpen(false);
                setRoleToDelete(null);
            },
        });
    };

    const roleColors: Record<string, string> = {
        owner: '#6366f1',
        manager: '#10b981',
        cashier: '#f59e0b',
        staff: '#8b5cf6',
    };

    const roleDescriptions: Record<string, string> = {
        owner: 'Akses penuh ke semua fitur',
        manager: 'Mengelola operasional toko',
        cashier: 'Akses kasir dan transaksi',
        staff: 'Akses terbatas',
    };

    const isSystemRole = (name: string) => ['owner', 'manager', 'cashier'].includes(name);

    return (
        <AuthenticatedLayout
            title="Peran"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Peran & Izin</h1>
                        <p className="page-subtitle">Kelola peran dan hak akses pengguna</p>
                    </div>
                    <Link href="/roles/create">
                        <Button leftIcon={<Plus size={18} />}>
                            Tambah Peran
                        </Button>
                    </Link>
                </div>
            }
        >
            <Head title="Peran & Izin" />

            {/* Roles Grid */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                {roles.map((role) => (
                    <Card key={role.id} className="overflow-hidden">
                        <div
                            style={{
                                height: '4px',
                                background: roleColors[role.name] || '#6b7280'
                            }}
                        />
                        <CardBody>
                            <div className="flex items-start justify-between mb-4">
                                <div className="flex items-center gap-3">
                                    <div style={{
                                        width: '48px',
                                        height: '48px',
                                        borderRadius: '12px',
                                        background: `${roleColors[role.name] || '#6b7280'}20`,
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'center',
                                        color: roleColors[role.name] || '#6b7280'
                                    }}>
                                        <Shield size={24} />
                                    </div>
                                    <div>
                                        <h3 className="font-semibold text-lg capitalize">{role.name}</h3>
                                        <p className="text-sm text-muted">
                                            {roleDescriptions[role.name] || 'Peran kustom'}
                                        </p>
                                    </div>
                                </div>
                                {isSystemRole(role.name) && (
                                    <Badge variant="neutral">Sistem</Badge>
                                )}
                            </div>

                            <div className="flex items-center gap-4 mb-4">
                                <div className="flex items-center gap-2 text-sm text-muted">
                                    <Users size={16} />
                                    <span>{role.users_count} pengguna</span>
                                </div>
                                <div className="flex items-center gap-2 text-sm text-muted">
                                    <Key size={16} />
                                    <span>{role.permissions_count} izin</span>
                                </div>
                            </div>

                            {/* Permissions Preview */}
                            <div className="mb-4">
                                <button
                                    onClick={() => setExpandedRole(expandedRole === role.id ? null : role.id)}
                                    className="text-sm text-primary-400 hover:text-primary-300"
                                >
                                    {expandedRole === role.id ? 'Sembunyikan izin' : 'Lihat izin'}
                                </button>
                                {expandedRole === role.id && (
                                    <div className="mt-2 flex flex-wrap gap-1">
                                        {role.permissions.slice(0, 10).map((perm) => (
                                            <Badge key={perm} variant="neutral" className="text-xs">
                                                {perm}
                                            </Badge>
                                        ))}
                                        {role.permissions.length > 10 && (
                                            <Badge variant="neutral" className="text-xs">
                                                +{role.permissions.length - 10} lainnya
                                            </Badge>
                                        )}
                                    </div>
                                )}
                            </div>

                            {/* Actions */}
                            <div className="flex gap-2">
                                <Link href={`/roles/${role.id}/edit`} className="flex-1">
                                    <Button variant="secondary" size="sm" className="w-full">
                                        <Edit size={16} />
                                        Edit
                                    </Button>
                                </Link>
                                {!isSystemRole(role.name) && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            setRoleToDelete(role);
                                            setIsDeleteModalOpen(true);
                                        }}
                                    >
                                        <Trash2 size={16} style={{ color: '#ef4444' }} />
                                    </Button>
                                )}
                            </div>
                        </CardBody>
                    </Card>
                ))}
            </div>

            {/* Permissions Overview */}
            <Card className="mt-6">
                <CardHeader>
                    <CardTitle>Daftar Izin</CardTitle>
                </CardHeader>
                <CardBody>
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                        {Object.entries(permissions).map(([group, perms]) => (
                            <div key={group} className="p-4 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <h4 className="font-semibold capitalize mb-2">{group}</h4>
                                <div className="space-y-1">
                                    {perms.map((perm) => (
                                        <p key={perm.id} className="text-sm text-muted">
                                            • {perm.name.split('.')[1] || perm.name}
                                        </p>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                </CardBody>
            </Card>

            {/* Delete Modal */}
            <Modal
                isOpen={isDeleteModalOpen}
                onClose={() => setIsDeleteModalOpen(false)}
                title="Hapus Peran"
            >
                <div className="space-y-4">
                    <p>
                        Apakah Anda yakin ingin menghapus peran{' '}
                        <strong className="capitalize">{roleToDelete?.name}</strong>?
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
