import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Input, Textarea, Select, Checkbox, Card, CardHeader, CardTitle, CardBody } from '@/Components/ui';
import { ArrowLeft, Save, Settings } from 'lucide-react';
import type { Product, Category } from '@/types';

interface ModifierOption {
    id: number;
    name: string;
    price: number;
}

interface Modifier {
    id: number;
    name: string;
    is_required: boolean;
    options: ModifierOption[];
}

interface EditProductProps {
    product: Product & { modifiers?: { id: number }[] };
    categories: Category[];
    modifiers: Modifier[];
}

export default function EditProduct({ product, categories, modifiers = [] }: EditProductProps) {
    const { data, setData, put, processing, errors } = useForm({
        name: product.name || '',
        category_id: product.category_id?.toString() || '',
        sku: product.sku || '',
        barcode: product.barcode || '',
        description: product.description || '',
        price: product.price?.toString() || '',
        cost_price: product.cost_price?.toString() || '',
        unit: product.unit || 'pcs',
        track_stock: product.track_stock ?? true,
        low_stock_threshold: product.low_stock_threshold?.toString() || '10',
        is_active: product.is_active ?? true,
        is_featured: product.is_featured ?? false,
        modifier_ids: (product.modifiers || []).map(m => m.id) as number[],
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/products/${product.id}`);
    };

    const unitOptions = [
        { value: 'pcs', label: 'Pieces (pcs)' },
        { value: 'kg', label: 'Kilogram (kg)' },
        { value: 'g', label: 'Gram (g)' },
        { value: 'l', label: 'Liter (l)' },
        { value: 'ml', label: 'Mililiter (ml)' },
        { value: 'pack', label: 'Pack' },
        { value: 'box', label: 'Box' },
        { value: 'porsi', label: 'Porsi' },
    ];

    return (
        <AuthenticatedLayout
            title="Edit Produk"
            header={
                <div className="flex items-center gap-4">
                    <Link href="/products">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={18} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Edit Produk</h1>
                        <p className="page-subtitle">Ubah informasi produk</p>
                    </div>
                </div>
            }
        >
            <Head title="Edit Produk" />

            <form onSubmit={handleSubmit}>
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div className="lg:col-span-2 space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Informasi Produk</CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Input
                                    label="Nama Produk *"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    error={errors.name}
                                />

                                <Select
                                    label="Kategori"
                                    options={[
                                        { value: '', label: 'Pilih Kategori' },
                                        ...categories.map(c => ({ value: c.id.toString(), label: c.name }))
                                    ]}
                                    value={data.category_id}
                                    onChange={(e) => setData('category_id', e.target.value)}
                                    error={errors.category_id}
                                />

                                <Textarea
                                    label="Deskripsi"
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                    error={errors.description}
                                />

                                <div className="grid grid-cols-2 gap-4">
                                    <Input
                                        label="SKU"
                                        value={data.sku}
                                        onChange={(e) => setData('sku', e.target.value)}
                                        error={errors.sku}
                                    />
                                    <Input
                                        label="Barcode"
                                        value={data.barcode}
                                        onChange={(e) => setData('barcode', e.target.value)}
                                        error={errors.barcode}
                                    />
                                </div>
                            </CardBody>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Harga & Stok</CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <div className="grid grid-cols-2 gap-4">
                                    <Input
                                        label="Harga Jual *"
                                        type="number"
                                        value={data.price}
                                        onChange={(e) => setData('price', e.target.value)}
                                        error={errors.price}
                                    />
                                    <Input
                                        label="Harga Modal"
                                        type="number"
                                        value={data.cost_price}
                                        onChange={(e) => setData('cost_price', e.target.value)}
                                        error={errors.cost_price}
                                    />
                                </div>

                                <Select
                                    label="Satuan *"
                                    options={unitOptions}
                                    value={data.unit}
                                    onChange={(e) => setData('unit', e.target.value)}
                                    error={errors.unit}
                                />

                                <Checkbox
                                    label="Lacak Stok"
                                    checked={data.track_stock}
                                    onChange={(e) => setData('track_stock', e.target.checked)}
                                />

                                {data.track_stock && (
                                    <Input
                                        label="Batas Stok Rendah"
                                        type="number"
                                        value={data.low_stock_threshold}
                                        onChange={(e) => setData('low_stock_threshold', e.target.value)}
                                        error={errors.low_stock_threshold}
                                    />
                                )}
                            </CardBody>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Status</CardTitle>
                            </CardHeader>
                            <CardBody className="space-y-4">
                                <Checkbox
                                    label="Aktif"
                                    checked={data.is_active}
                                    onChange={(e) => setData('is_active', e.target.checked)}
                                />
                                <Checkbox
                                    label="Produk Unggulan"
                                    checked={data.is_featured}
                                    onChange={(e) => setData('is_featured', e.target.checked)}
                                />
                            </CardBody>
                        </Card>

                        {/* Modifiers */}
                        {modifiers.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <div className="flex items-center gap-2">
                                        <Settings size={18} style={{ color: 'var(--color-primary-400)' }} />
                                        <CardTitle>Modifier / Add-on</CardTitle>
                                    </div>
                                </CardHeader>
                                <CardBody className="space-y-3">
                                    <p className="text-xs text-muted">
                                        Pilih modifier yang tersedia untuk produk ini
                                    </p>
                                    {modifiers.map((modifier) => (
                                        <div key={modifier.id} className="p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                            <Checkbox
                                                label={modifier.name}
                                                checked={data.modifier_ids.includes(modifier.id)}
                                                onChange={(e) => {
                                                    if (e.target.checked) {
                                                        setData('modifier_ids', [...data.modifier_ids, modifier.id]);
                                                    } else {
                                                        setData('modifier_ids', data.modifier_ids.filter(id => id !== modifier.id));
                                                    }
                                                }}
                                            />
                                            {modifier.is_required && (
                                                <span className="text-xs px-2 py-0.5 rounded-full ml-2" style={{ background: 'rgba(239, 68, 68, 0.15)', color: 'var(--color-danger-500)' }}>
                                                    Wajib
                                                </span>
                                            )}
                                            <div className="ml-7 mt-1 flex flex-wrap gap-1">
                                                {modifier.options.slice(0, 3).map((opt) => (
                                                    <span key={opt.id} className="text-xs px-2 py-0.5 rounded" style={{ background: 'var(--bg-secondary)' }}>
                                                        {opt.name} +Rp{opt.price.toLocaleString('id-ID')}
                                                    </span>
                                                ))}
                                                {modifier.options.length > 3 && (
                                                    <span className="text-xs" style={{ color: 'var(--text-muted)' }}>
                                                        +{modifier.options.length - 3} lainnya
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </CardBody>
                            </Card>
                        )}

                        <div className="flex flex-col gap-2">
                            <Button
                                type="submit"
                                size="lg"
                                className="w-full"
                                isLoading={processing}
                                leftIcon={<Save size={18} />}
                            >
                                Simpan Perubahan
                            </Button>
                            <Link href="/products" className="w-full">
                                <Button type="button" variant="secondary" size="lg" className="w-full">
                                    Batal
                                </Button>
                            </Link>
                        </div>
                    </div>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
