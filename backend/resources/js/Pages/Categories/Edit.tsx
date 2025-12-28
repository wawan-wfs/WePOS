import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Input, Textarea, Select, Checkbox, Card, CardHeader, CardTitle, CardBody } from '@/Components/ui';
import { ArrowLeft, Save } from 'lucide-react';
import type { Category } from '@/types';

interface EditCategoryProps {
    category: Category;
    parentCategories: Category[];
}

export default function EditCategory({ category, parentCategories }: EditCategoryProps) {
    const { data, setData, put, processing, errors } = useForm({
        name: category.name || '',
        description: category.description || '',
        parent_id: category.parent_id?.toString() || '',
        is_active: category.is_active ?? true,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/categories/${category.id}`);
    };

    return (
        <AuthenticatedLayout
            title="Edit Kategori"
            header={
                <div className="flex items-center gap-4">
                    <Link href="/categories">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={18} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Edit Kategori</h1>
                        <p className="page-subtitle">Ubah informasi kategori</p>
                    </div>
                </div>
            }
        >
            <Head title="Edit Kategori" />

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
                            />

                            <Textarea
                                label="Deskripsi"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                error={errors.description}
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
                                    Simpan Perubahan
                                </Button>
                            </div>
                        </CardBody>
                    </Card>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
