import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, PageHeader } from '@/Components/ui';
import { ProductForm, type ProductFormModifier } from '@/Components/ProductForm';
import { ArrowLeft, PackagePlus } from 'lucide-react';
import type { Category } from '@/types';

interface CreateProductProps {
    categories: Category[];
    modifiers: ProductFormModifier[];
}

export default function CreateProduct({ categories, modifiers = [] }: CreateProductProps) {
    return (
        <AuthenticatedLayout
            title="Tambah produk"
            header={
                <PageHeader
                    icon={<PackagePlus size={24} />}
                    title="Tambah produk"
                    subtitle="Buat produk baru untuk dijual di POS"
                    actions={
                        <Link href="/products">
                            <Button variant="secondary" leftIcon={<ArrowLeft size={18} />}>
                                Kembali
                            </Button>
                        </Link>
                    }
                />
            }
        >
            <Head title="Tambah produk" />
            <ProductForm categories={categories} modifiers={modifiers} />
        </AuthenticatedLayout>
    );
}
