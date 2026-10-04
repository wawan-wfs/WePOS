import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, PageHeader } from '@/Components/ui';
import { ProductForm, type ProductFormModifier } from '@/Components/ProductForm';
import { ArrowLeft, Eye, PackageCheck } from 'lucide-react';
import type { Category, Product } from '@/types';

interface EditProductProps {
    product: Product & { modifiers?: { id: number }[] };
    categories: Category[];
    modifiers: ProductFormModifier[];
}

export default function EditProduct({ product, categories, modifiers = [] }: EditProductProps) {
    return (
        <AuthenticatedLayout
            title={`Ubah ${product.name}`}
            header={
                <PageHeader
                    icon={<PackageCheck size={24} />}
                    title={`Ubah ${product.name}`}
                    subtitle="Perbarui informasi, harga, dan stok produk"
                    actions={
                        <>
                            <Link href={`/products/${product.id}`}>
                                <Button variant="ghost" leftIcon={<Eye size={18} />}>
                                    Lihat detail
                                </Button>
                            </Link>
                            <Link href="/products">
                                <Button variant="secondary" leftIcon={<ArrowLeft size={18} />}>
                                    Kembali
                                </Button>
                            </Link>
                        </>
                    }
                />
            }
        >
            <Head title={`Ubah ${product.name}`} />
            <ProductForm product={product} categories={categories} modifiers={modifiers} />
        </AuthenticatedLayout>
    );
}
