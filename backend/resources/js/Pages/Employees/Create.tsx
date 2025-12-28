import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Input, Select, Checkbox } from '@/Components/ui';
import { ArrowLeft, Save } from 'lucide-react';

interface Role {
    id: number;
    name: string;
}

interface EmployeeCreateProps {
    roles: Role[];
}

export default function EmployeeCreate({ roles }: EmployeeCreateProps) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        role: 'cashier',
        phone: '',
        is_active: true,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/employees');
    };

    return (
        <AuthenticatedLayout
            title="Tambah Karyawan"
            header={
                <div className="flex items-center gap-4">
                    <Link href="/employees">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={20} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Tambah Karyawan</h1>
                        <p className="page-subtitle">Tambah karyawan baru ke tim Anda</p>
                    </div>
                </div>
            }
        >
            <Head title="Tambah Karyawan" />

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
                                <CardTitle>Keamanan</CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Input
                                    label="Password"
                                    type="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    error={errors.password}
                                    placeholder="Minimal 8 karakter"
                                    required
                                />
                                <Input
                                    label="Konfirmasi Password"
                                    type="password"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    placeholder="Ulangi password"
                                    required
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
                                    Simpan Karyawan
                                </Button>
                            </CardBody>
                        </Card>
                    </div>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
