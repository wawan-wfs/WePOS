import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Input, Checkbox } from '@/Components/ui';
import { ArrowLeft, Save, Shield } from 'lucide-react';

interface Permission {
    id: number;
    name: string;
}

interface Role {
    id: number;
    name: string;
    permissions: string[];
}

interface RoleEditProps {
    role: Role;
    permissions: Record<string, Permission[]>;
}

export default function RoleEdit({ role, permissions }: RoleEditProps) {
    const { data, setData, put, processing, errors } = useForm({
        name: role.name,
        permissions: role.permissions as string[],
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/roles/${role.id}`);
    };

    const togglePermission = (permName: string) => {
        if (data.permissions.includes(permName)) {
            setData('permissions', data.permissions.filter(p => p !== permName));
        } else {
            setData('permissions', [...data.permissions, permName]);
        }
    };

    const toggleGroup = (group: string, perms: Permission[]) => {
        const groupNames = perms.map(p => p.name);
        const allSelected = groupNames.every(n => data.permissions.includes(n));

        if (allSelected) {
            setData('permissions', data.permissions.filter(p => !groupNames.includes(p)));
        } else {
            const newPerms = [...new Set([...data.permissions, ...groupNames])];
            setData('permissions', newPerms);
        }
    };

    const isSystemRole = ['owner', 'manager', 'cashier'].includes(role.name);

    return (
        <AuthenticatedLayout
            title={`Edit ${role.name}`}
            header={
                <div className="flex items-center gap-4">
                    <Link href="/roles">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={20} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Edit Peran</h1>
                        <p className="page-subtitle capitalize">{role.name}</p>
                    </div>
                </div>
            }
        >
            <Head title={`Edit ${role.name}`} />

            <form onSubmit={handleSubmit}>
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div className="lg:col-span-2 space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Izin Akses</CardTitle>
                            </CardHeader>
                            <CardBody>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {Object.entries(permissions).map(([group, perms]) => (
                                        <div
                                            key={group}
                                            className="p-4 rounded-lg"
                                            style={{ background: 'var(--bg-tertiary)' }}
                                        >
                                            <div className="flex items-center justify-between mb-3">
                                                <h4 className="font-semibold capitalize">{group}</h4>
                                                <button
                                                    type="button"
                                                    onClick={() => toggleGroup(group, perms)}
                                                    className="text-xs text-primary-400 hover:underline"
                                                >
                                                    {perms.every(p => data.permissions.includes(p.name)) ? 'Hapus Semua' : 'Pilih Semua'}
                                                </button>
                                            </div>
                                            <div className="space-y-2">
                                                {perms.map((perm) => (
                                                    <Checkbox
                                                        key={perm.id}
                                                        label={perm.name.split('.')[1] || perm.name}
                                                        checked={data.permissions.includes(perm.name)}
                                                        onChange={() => togglePermission(perm.name)}
                                                    />
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </CardBody>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Shield size={20} />
                                    Informasi Peran
                                </CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Input
                                    label="Nama Peran"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    error={errors.name}
                                    placeholder="Contoh: supervisor"
                                    disabled={isSystemRole}
                                    required
                                />
                                {isSystemRole && (
                                    <p className="text-xs text-muted">
                                        Nama peran sistem tidak dapat diubah
                                    </p>
                                )}
                                <p className="text-sm text-muted">
                                    {data.permissions.length} izin dipilih
                                </p>
                            </CardBody>
                        </Card>

                        <Card>
                            <CardBody>
                                <Button
                                    type="submit"
                                    className="w-full"
                                    size="lg"
                                    isLoading={processing}
                                    leftIcon={<Save size={18} />}
                                >
                                    Simpan Perubahan
                                </Button>
                            </CardBody>
                        </Card>
                    </div>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
