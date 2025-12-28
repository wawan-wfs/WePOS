import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Input, Textarea, Select, Checkbox, Card, CardHeader, CardTitle, CardBody } from '@/Components/ui';
import { ArrowLeft, Save } from 'lucide-react';
import type { Category } from '@/types';

interface CreateCategoryProps {
    parentCategories: Category[];
}

export default function CreateCategory({ parentCategories }: CreateCategoryProps) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        description: '',
        parent_id: '',
        is_active: true,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/categories');
    };

    return (
        <AuthenticatedLayout
            title="Tambah Kategori"
            header={
                <div className="flex items-center gap-4">
                    <Link href="/categories">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={18} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Tambah Kategori Baru</h1>
                        <p className="page-subtitle">Buat kategori baru untuk produk</p>
                    </div>
                </div>
            }
        >
            <Head title="Tambah Kategori" />

            <form onSubmit={handleSubmit}>
                <div className="max-w-2xl">
                    <Card>
                        <CardHeader>
                            <CardTitle>Informasi Kategori</CardTitle>
                        </CardHeader>
                        <CardBody className="space-y-4">
                            <Input
                                label="Nama Kategori *"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                error={errors.name}
                                placeholder="Contoh: Makanan"
                            />

                            <Textarea
                                label="Deskripsi"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                error={errors.description}
                                placeholder="Deskripsi kategori (opsional)"
                            />

                            <Select
                                label="Kategori Induk"
                                options={[
                                    { value: '', label: 'Tidak ada (kategori utama)' },
                                    ...(parentCategories || []).map(c => ({ value: c.id.toString(), label: c.name }))
                                ]}
                                value={data.parent_id}
                                onChange={(e) => setData('parent_id', e.target.value)}
                                error={errors.parent_id}
                            />

                            <Checkbox
                                label="Aktif"
                                checked={data.is_active}
                                onChange={(e) => setData('is_active', e.target.checked)}
                            />

                            <div className="flex gap-3 pt-4">
                                <Link href="/categories" className="flex-1">
                                    <Button type="button" variant="secondary" className="w-full">
                                        Batal
                                    </Button>
                                </Link>
                                <Button
                                    type="submit"
                                    className="flex-1"
                                    isLoading={processing}
                                    leftIcon={<Save size={18} />}
                                >
                                    Simpan
                                </Button>
                            </div>
                        </CardBody>
                    </Card>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
