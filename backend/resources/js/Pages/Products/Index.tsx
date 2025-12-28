import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    Button,
    SearchInput,
    Badge,
    Table,
    Modal,
    Select,
    useToast
} from '@/Components/ui';
import { ProductImage } from '@/Components/ProductImage';
import { Plus, Edit, Trash2, Eye, Filter } from 'lucide-react';
import type { Product, Category, PaginatedData } from '@/types';

interface ProductsIndexProps {
    products: PaginatedData<Product>;
    categories: Category[];
    filters: {
        search: string;
        category: string;
        active: string;
        low_stock: boolean;
    };
}

// Format currency helper
const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(amount);
};

export default function ProductsIndex({ products, categories, filters }: ProductsIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [productToDelete, setProductToDelete] = useState<Product | null>(null);

    const handleSearch = (value: string) => {
        setSearch(value);
        router.get('/products', { ...filters, search: value }, { preserveState: true, replace: true });
    };

    const handleFilterChange = (key: string, value: string) => {
        router.get('/products', { ...filters, [key]: value }, { preserveState: true });
    };

    const toast = useToast();

    const handleDelete = () => {
        if (!productToDelete) return;
        router.delete(`/products/${productToDelete.id}`, {
            onSuccess: () => {
                setIsDeleteModalOpen(false);
                setProductToDelete(null);
                toast.success('Produk berhasil dihapus');
            },
            onError: () => toast.error('Gagal menghapus produk'),
        });
    };

    const columns = [
        {
            key: 'name',
            header: 'Produk',
            render: (product: Product) => (
                <div className="flex items-center gap-3">
                    <div className="w-12 h-12 rounded-lg overflow-hidden flex-shrink-0">
                        <ProductImage src={product.image} name={product.name} size="sm" />
                    </div>
                    <div>
                        <p className="font-medium">{product.name}</p>
                        <p className="text-xs text-muted">SKU: {product.sku}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'category',
            header: 'Kategori',
            render: (product: Product) => (
                <span className="text-sm">
                    {product.category?.name || '-'}
                </span>
            ),
        },
        {
            key: 'price',
            header: 'Harga',
            render: (product: Product) => (
                <span className="font-semibold text-primary-400">
                    {formatCurrency(product.price)}
                </span>
            ),
        },
        {
            key: 'stock',
            header: 'Stok',
            render: (product: Product) => {
                if (!product.track_stock) {
                    return <span className="text-muted">-</span>;
                }
                const isLow = product.stock_quantity <= product.low_stock_threshold;
                return (
                    <div className="flex items-center gap-2">
                        <span className={isLow ? 'text-danger-500 font-semibold' : ''}>
                            {product.stock_quantity}
                        </span>
                        {isLow && <Badge variant="danger">Low</Badge>}
                    </div>
                );
            },
        },
        {
            key: 'status',
            header: 'Status',
            render: (product: Product) => (
                <Badge variant={product.is_active ? 'success' : 'neutral'}>
                    {product.is_active ? 'Aktif' : 'Nonaktif'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (product: Product) => (
                <div className="flex items-center justify-end gap-2">
                    <Link href={`/products/${product.id}`}>
                        <Button variant="ghost" size="sm" className="btn-icon">
                            <Eye size={16} />
                        </Button>
                    </Link>
                    <Link href={`/products/${product.id}/edit`}>
                        <Button variant="ghost" size="sm" className="btn-icon">
                            <Edit size={16} />
                        </Button>
                    </Link>
                    <Button
                        variant="ghost"
                        size="sm"
                        className="btn-icon text-danger-500"
                        onClick={() => {
                            setProductToDelete(product);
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
            title="Produk"
            header={
                <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                    <div>
                        <h1 className="page-title">Produk</h1>
                        <p className="page-subtitle">Kelola produk dan inventori</p>
                    </div>
                    <Link href="/products/create">
                        <Button leftIcon={<Plus size={18} />}>
                            Tambah Produk
                        </Button>
                    </Link>
                </div>
            }
        >
            <Head title="Produk" />

            {/* Filters */}
            <div className="card mb-6">
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <SearchInput
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onSearch={handleSearch}
                        placeholder="Cari produk..."
                    />

                    <Select
                        options={[
                            { value: '', label: 'Semua Kategori' },
                            ...categories.map(c => ({ value: c.id.toString(), label: c.name }))
                        ]}
                        value={filters.category}
                        onChange={(e) => handleFilterChange('category', e.target.value)}
                    />

                    <Select
                        options={[
                            { value: '', label: 'Semua Status' },
                            { value: 'true', label: 'Aktif' },
                            { value: 'false', label: 'Nonaktif' },
                        ]}
                        value={filters.active}
                        onChange={(e) => handleFilterChange('active', e.target.value)}
                    />

                    <Button
                        variant={filters.low_stock ? 'danger' : 'secondary'}
                        onClick={() => handleFilterChange('low_stock', filters.low_stock ? '' : 'true')}
                        leftIcon={<Filter size={16} />}
                    >
                        {filters.low_stock ? 'Stok Rendah (Aktif)' : 'Filter Stok Rendah'}
                    </Button>
                </div>
            </div>

            {/* Products Table */}
            <Table
                columns={columns}
                data={products.data}
                keyExtractor={(product) => product.id}
                emptyMessage="Tidak ada produk ditemukan"
                onRowClick={(product) => router.visit(`/products/${product.id}`)}
            />

            {/* Pagination */}
            {products.last_page > 1 && (
                <div className="flex items-center justify-between mt-6">
                    <p className="text-sm text-muted">
                        Menampilkan {products.from} - {products.to} dari {products.total} produk
                    </p>
                    <div className="flex gap-2">
                        {products.links.map((link, index) => (
                            <button
                                key={index}
                                onClick={() => link.url && router.visit(link.url)}
                                disabled={!link.url}
                                className={`px-3 py-1 rounded-lg text-sm ${link.active
                                    ? 'bg-primary-500 text-white'
                                    : 'bg-tertiary text-secondary hover:bg-secondary disabled:opacity-50'
                                    }`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                </div>
            )}

            {/* Delete Modal */}
            <Modal
                isOpen={isDeleteModalOpen}
                onClose={() => setIsDeleteModalOpen(false)}
                title="Hapus Produk"
            >
                <div className="space-y-4">
                    <p>
                        Apakah Anda yakin ingin menghapus produk{' '}
                        <strong>{productToDelete?.name}</strong>?
                    </p>
                    <p className="text-sm text-muted">
                        Tindakan ini tidak dapat dibatalkan.
                    </p>
                    <div className="modal-footer">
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
