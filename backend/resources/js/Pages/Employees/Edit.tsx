import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Input, Select, Checkbox } from '@/Components/ui';
import { ArrowLeft, Save } from 'lucide-react';
import type { User } from '@/types';

interface Role {
    id: number;
    name: string;
}

interface EmployeeEditProps {
    employee: User;
    roles: Role[];
}

export default function EmployeeEdit({ employee, roles }: EmployeeEditProps) {
    const { data, setData, put, processing, errors } = useForm({
        name: employee.name,
        email: employee.email,
        password: '',
        role: employee.roles?.[0]?.name || 'cashier',
        phone: (employee as any).phone || '',
        is_active: (employee as any).is_active !== false,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/employees/${employee.id}`);
    };

    return (
        <AuthenticatedLayout
            title="Edit Karyawan"
            header={
                <div className="flex items-center gap-4">
                    <Link href="/employees">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={20} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Edit Karyawan</h1>
                        <p className="page-subtitle">{employee.name}</p>
                    </div>
                </div>
            }
        >
            <Head title={`Edit ${employee.name}`} />

            <form onSubmit={handleSubmit}>
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div className="lg:col-span-2 space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Informasi Dasar</CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Input
                                    label="Nama Lengkap"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    error={errors.name}
                                    placeholder="Masukkan nama lengkap"
                                    required
                                />
                                <Input
                                    label="Email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    error={errors.email}
                                    placeholder="email@example.com"
                                    required
                                />
                                <Input
                                    label="No. Telepon"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    error={errors.phone}
                                    placeholder="08xx xxxx xxxx"
                                />
                            </CardBody>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Ubah Password</CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <p className="text-sm text-muted mb-4">
                                    Kosongkan jika tidak ingin mengubah password
                                </p>
                                <Input
                                    label="Password Baru"
                                    type="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    error={errors.password}
                                    placeholder="Minimal 8 karakter"
                                />
                            </CardBody>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Peran & Status</CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Select
                                    label="Peran"
                                    options={roles.map(r => ({
                                        value: r.name,
                                        label: r.name.charAt(0).toUpperCase() + r.name.slice(1)
                                    }))}
                                    value={data.role}
                                    onChange={(e) => setData('role', e.target.value)}
                                />
                                <Checkbox
                                    label="Aktif"
                                    checked={data.is_active}
                                    onChange={(e) => setData('is_active', e.target.checked)}
                                />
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
