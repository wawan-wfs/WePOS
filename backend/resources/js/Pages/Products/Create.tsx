import React, { useState, useRef } from 'react';
import { Head, Link, useForm, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Input, Textarea, Select, Checkbox, Card, CardHeader, CardTitle, CardBody } from '@/Components/ui';
import { ArrowLeft, Save, Settings, Upload, X } from 'lucide-react';
import type { Category } from '@/types';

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

interface CreateProductProps {
    categories: Category[];
    modifiers: Modifier[];
}

export default function CreateProduct({ categories, modifiers = [] }: CreateProductProps) {
    const [imagePreview, setImagePreview] = useState<string | null>(null);
    const [imageFile, setImageFile] = useState<File | null>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const { data, setData, processing, errors } = useForm({
        name: '',
        category_id: '',
        sku: '',
        barcode: '',
        description: '',
        price: '',
        cost_price: '',
        unit: 'pcs',
        track_stock: true,
        stock_quantity: '0',
        low_stock_threshold: '10',
        is_active: true,
        is_featured: false,
        modifier_ids: [] as number[],
    });

    const handleImageChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            if (file.size > 2 * 1024 * 1024) {
                alert('Ukuran file maksimal 2MB');
                return;
            }
            setImageFile(file);
            const reader = new FileReader();
            reader.onload = (e) => {
                setImagePreview(e.target?.result as string);
            };
            reader.readAsDataURL(file);
        }
    };

    const removeImage = () => {
        setImageFile(null);
        setImagePreview(null);
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        const formData = new FormData();
        Object.entries(data).forEach(([key, value]) => {
            if (key === 'modifier_ids') {
                (value as number[]).forEach(id => formData.append('modifier_ids[]', id.toString()));
            } else if (typeof value === 'boolean') {
                formData.append(key, value ? '1' : '0');
            } else {
                formData.append(key, value as string);
            }
        });

        if (imageFile) {
            formData.append('image', imageFile);
        }

        router.post('/products', formData, {
            forceFormData: true,
        });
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
            title="Tambah Produk"
            header={
                <div className="flex items-center gap-4">
                    <Link href="/products">
                        <Button variant="ghost" size="sm">
                            <ArrowLeft size={18} />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="page-title">Tambah Produk Baru</h1>
                        <p className="page-subtitle">Buat produk baru untuk dijual</p>
                    </div>
                </div>
            }
        >
            <Head title="Tambah Produk" />

            <form onSubmit={handleSubmit}>
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* Main Info */}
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
                                    placeholder="Contoh: Nasi Goreng Special"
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
                                    placeholder="Deskripsi produk (opsional)"
                                />

                                <div className="grid grid-cols-2 gap-4">
                                    <Input
                                        label="SKU"
                                        value={data.sku}
                                        onChange={(e) => setData('sku', e.target.value)}
                                        error={errors.sku}
                                        placeholder="Auto-generated jika kosong"
                                    />

                                    <Input
                                        label="Barcode"
                                        value={data.barcode}
                                        onChange={(e) => setData('barcode', e.target.value)}
                                        error={errors.barcode}
                                        placeholder="Scan atau input manual"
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
                                        placeholder="0"
                                        leftAddon={<span className="text-sm">Rp</span>}
                                    />

                                    <Input
                                        label="Harga Modal"
                                        type="number"
                                        value={data.cost_price}
                                        onChange={(e) => setData('cost_price', e.target.value)}
                                        error={errors.cost_price}
                                        placeholder="0"
                                        leftAddon={<span className="text-sm">Rp</span>}
                                    />
                                </div>

                                <Select
                                    label="Satuan *"
                                    options={unitOptions}
                                    value={data.unit}
                                    onChange={(e) => setData('unit', e.target.value)}
                                    error={errors.unit}
                                />

                                <div className="border-t border-primary pt-4">
                                    <Checkbox
                                        label="Lacak Stok"
                                        checked={data.track_stock}
                                        onChange={(e) => setData('track_stock', e.target.checked)}
                                    />
                                    <p className="text-xs text-muted mt-1 ml-7">
                                        Aktifkan untuk melacak jumlah stok produk
                                    </p>
                                </div>

                                {data.track_stock && (
                                    <div className="grid grid-cols-2 gap-4 mt-4">
                                        <Input
                                            label="Stok Awal"
                                            type="number"
                                            value={data.stock_quantity}
                                            onChange={(e) => setData('stock_quantity', e.target.value)}
                                            error={errors.stock_quantity}
                                            placeholder="0"
                                        />

                                        <Input
                                            label="Batas Stok Rendah"
                                            type="number"
                                            value={data.low_stock_threshold}
                                            onChange={(e) => setData('low_stock_threshold', e.target.value)}
                                            error={errors.low_stock_threshold}
                                            placeholder="10"
                                        />
                                    </div>
                                )}
                            </CardBody>
                        </Card>
                    </div>

                    {/* Sidebar */}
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
                                <p className="text-xs text-muted ml-7">
                                    Produk aktif akan muncul di POS
                                </p>

                                <Checkbox
                                    label="Produk Unggulan"
                                    checked={data.is_featured}
                                    onChange={(e) => setData('is_featured', e.target.checked)}
                                />
                                <p className="text-xs text-muted ml-7">
                                    Tampilkan di bagian unggulan
                                </p>
                            </CardBody>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Gambar Produk</CardTitle>
                            </CardHeader>
                            <CardBody>
                                <input
                                    type="file"
                                    ref={fileInputRef}
                                    accept="image/png,image/jpeg,image/jpg,image/webp"
                                    onChange={handleImageChange}
                                    className="hidden"
                                    id="image-upload"
                                />

                                {imagePreview ? (
                                    <div className="relative">
                                        <img
                                            src={imagePreview}
                                            alt="Preview"
                                            className="w-full aspect-square object-cover rounded-xl"
                                        />
                                        <button
                                            type="button"
                                            onClick={removeImage}
                                            className="absolute top-2 right-2 p-1 bg-red-500 text-white rounded-full hover:bg-red-600"
                                        >
                                            <X size={16} />
                                        </button>
                                    </div>
                                ) : (
                                    <label
                                        htmlFor="image-upload"
                                        className="border-2 border-dashed border-primary rounded-xl p-8 text-center cursor-pointer block hover:border-indigo-500 transition-colors"
                                    >
                                        <Upload size={32} className="mx-auto text-muted mb-2" />
                                        <p className="text-muted text-sm">
                                            Klik untuk upload gambar
                                        </p>
                                        <p className="text-xs text-muted mt-1">
                                            PNG, JPG, WebP max 2MB
                                        </p>
                                    </label>
                                )}
                                {(errors as any).image && (
                                    <p className="text-red-500 text-xs mt-2">{(errors as any).image}</p>
                                )}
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

                        {/* Actions */}
                        <div className="flex flex-col gap-2">
                            <Button
                                type="submit"
                                size="lg"
                                className="w-full"
                                isLoading={processing}
                                leftIcon={<Save size={18} />}
                            >
                                Simpan Produk
                            </Button>
                            <Link href="/products" className="w-full">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="lg"
                                    className="w-full"
                                >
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
