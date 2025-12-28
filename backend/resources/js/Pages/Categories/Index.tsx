import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Badge, Table, Modal, useToast } from '@/Components/ui';
import { Plus, Edit, Trash2, Layers } from 'lucide-react';
import type { Category } from '@/types';

interface CategoriesIndexProps {
    categories: Category[];
}

export default function CategoriesIndex({ categories }: CategoriesIndexProps) {
    const [isDeleteModalOpen, setIsDeleteModalOpen] = React.useState(false);
    const [categoryToDelete, setCategoryToDelete] = React.useState<Category | null>(null);

    const toast = useToast();

    const handleDelete = () => {
        if (!categoryToDelete) return;
        router.delete(`/categories/${categoryToDelete.id}`, {
            onSuccess: () => {
                setIsDeleteModalOpen(false);
                setCategoryToDelete(null);
                toast.success('Kategori berhasil dihapus');
            },
            onError: () => toast.error('Gagal menghapus kategori'),
        });
    };

    const columns = [
        {
            key: 'name',
            header: 'Kategori',
            render: (category: Category) => (
                <div className="flex items-center gap-3">
                    <div className="w-10 h-10 bg-primary-500/20 rounded-lg flex items-center justify-center">
                        <Layers size={18} className="text-primary-400" />
                    </div>
                    <div>
                        <p className="font-medium">{category.name}</p>
                        {category.description && (
                            <p className="text-xs text-muted">{category.description}</p>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'products_count',
            header: 'Produk',
            render: (category: Category) => (
                <span>{category.products_count || 0} produk</span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (category: Category) => (
                <Badge variant={category.is_active ? 'success' : 'neutral'}>
                    {category.is_active ? 'Aktif' : 'Nonaktif'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (category: Category) => (
                <div className="flex items-center justify-end gap-2">
                    <Link href={`/categories/${category.id}/edit`}>
                        <Button variant="ghost" size="sm" className="btn-icon">
                            <Edit size={16} />
                        </Button>
                    </Link>
                    <Button
                        variant="ghost"
                        size="sm"
                        className="btn-icon text-danger-500"
                        onClick={() => {
                            setCategoryToDelete(category);
                            setIsDeleteModalOpen(true);
                        }}
                    >
                        <Trash2 size={16} />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Kategori"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Kategori</h1>
                        <p className="page-subtitle">Kelola kategori produk</p>
                    </div>
                    <Link href="/categories/create">
                        <Button leftIcon={<Plus size={18} />}>
                            Tambah Kategori
                        </Button>
                    </Link>
                </div>
            }
        >
            <Head title="Kategori" />

            <Table
                columns={columns}
                data={categories || []}
                keyExtractor={(category) => category.id}
                emptyMessage="Belum ada kategori"
            />

            <Modal
                isOpen={isDeleteModalOpen}
                onClose={() => setIsDeleteModalOpen(false)}
                title="Hapus Kategori"
            >
                <div className="space-y-4">
                    <p>
                        Apakah Anda yakin ingin menghapus kategori{' '}
                        <strong>{categoryToDelete?.name}</strong>?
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
