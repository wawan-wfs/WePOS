import React, { useRef, useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Button, Card, CardBody, CardHeader, CardTitle, Input, Select, Switch, Textarea, cn, toast } from '@/Components/ui';
import { ProductImage } from '@/Components/ProductImage';
import { ImagePlus, Layers, Percent, Plus, Save, Tags, Trash2, TrendingUp, X } from 'lucide-react';
import { formatCurrency } from '@/lib/format';
import type { Category, Product, ProductVariant } from '@/types';

interface ModifierOption {
    id: number;
    name: string;
    price: number;
}

export interface ProductFormModifier {
    id: number;
    name: string;
    is_required: boolean;
    options: ModifierOption[];
}

export interface ProductVariantRow {
    id?: number;
    name: string;
    price: string;
    cost_price: string;
    stock_quantity: string;
    sku: string;
    barcode: string;
    is_active: boolean;
}

interface ProductFormProps {
    product?: Product & { modifiers?: { id: number }[]; variants?: ProductVariant[] };
    categories: Category[];
    modifiers: ProductFormModifier[];
}

const units = [
    { value: 'pcs', label: 'Pieces (pcs)' },
    { value: 'porsi', label: 'Porsi' },
    { value: 'gelas', label: 'Gelas' },
    { value: 'kg', label: 'Kilogram (kg)' },
    { value: 'g', label: 'Gram (g)' },
    { value: 'l', label: 'Liter (l)' },
    { value: 'ml', label: 'Mililiter (ml)' },
    { value: 'pack', label: 'Pack' },
    { value: 'box', label: 'Box' },
];

const stations = [
    { value: 'kitchen', label: 'Dapur (Makanan)' },
    { value: 'bar', label: 'Bar (Minuman / Kopi)' },
    { value: 'pastry', label: 'Pastry / Dessert' },
    { value: 'all', label: 'Semua Stasiun' },
];

/** Shared create / edit form for products (image upload, margin preview, modifier chips). */
export function ProductForm({ product, categories, modifiers }: ProductFormProps) {
    const editing = !!product;
    const fileRef = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [dragging, setDragging] = useState(false);

    const form = useForm({
        name: product?.name ?? '',
        category_id: product?.category_id?.toString() ?? '',
        sku: product?.sku ?? '',
        barcode: product?.barcode ?? '',
        description: product?.description ?? '',
        price: product ? String(Math.round(Number(product.price))) : '',
        cost_price: product?.cost_price ? String(Math.round(Number(product.cost_price))) : '',
        unit: product?.unit ?? 'pcs',
        track_stock: product?.track_stock ?? true,
        stock_quantity: '0',
        low_stock_threshold: product?.low_stock_threshold?.toString() ?? '10',
        is_active: product?.is_active ?? true,
        is_featured: product?.is_featured ?? false,
        kitchen_station: product?.kitchen_station ?? 'kitchen',
        modifier_ids: (product?.modifiers ?? []).map((m) => m.id) as number[],
        variants: (product?.variants ?? []).map((v): ProductVariantRow => ({
            id: v.id,
            name: v.name ?? '',
            price: String(Math.round(Number(v.price) || 0)),
            cost_price: v.cost_price != null && Number(v.cost_price) > 0 ? String(Math.round(Number(v.cost_price))) : '',
            stock_quantity: String(Number(v.stock_quantity) || 0),
            sku: v.sku ?? '',
            barcode: v.barcode ?? '',
            is_active: v.is_active !== false,
        })),
        image: null as File | null,
        remove_image: false,
    });
    const { data, setData, errors } = form;

    const price = Number(data.price) || 0;
    const cost = Number(data.cost_price) || 0;
    const profit = price - cost;
    const margin = price > 0 && cost > 0 ? (profit / price) * 100 : null;

    const pickFile = (file?: File | null) => {
        if (!file) return;
        if (!file.type.startsWith('image/')) return toast.error('File harus berupa gambar (JPG, PNG, WEBP).');
        if (file.size > 2 * 1024 * 1024) return toast.error('Ukuran gambar maksimal 2 MB.');
        setData((d) => ({ ...d, image: file, remove_image: false }));
        const reader = new FileReader();
        reader.onload = (e) => setPreview(e.target?.result as string);
        reader.readAsDataURL(file);
    };

    const clearImage = () => {
        setPreview(null);
        setData((d) => ({ ...d, image: null, remove_image: !!product?.image }));
        if (fileRef.current) fileRef.current.value = '';
    };

    const toggleModifier = (id: number) =>
        setData(
            'modifier_ids',
            data.modifier_ids.includes(id) ? data.modifier_ids.filter((m) => m !== id) : [...data.modifier_ids, id]
        );

    const addVariant = () =>
        setData('variants', [
            ...data.variants,
            {
                name: '',
                price: data.price || '0',
                cost_price: data.cost_price || '',
                stock_quantity: '0',
                sku: '',
                barcode: '',
                is_active: true,
            },
        ]);

    const updateVariant = (idx: number, patch: Partial<ProductVariantRow>) =>
        setData(
            'variants',
            data.variants.map((v, i) => (i === idx ? { ...v, ...patch } : v))
        );

    const removeVariant = (idx: number) =>
        setData(
            'variants',
            data.variants.filter((_, i) => i !== idx)
        );

    const variantStockTotal = data.variants.filter((v) => v.is_active).reduce((s, v) => s + (Number(v.stock_quantity) || 0), 0);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((d) => {
            const payload: Record<string, unknown> = {
                ...d,
                track_stock: d.track_stock ? 1 : 0,
                is_active: d.is_active ? 1 : 0,
                is_featured: d.is_featured ? 1 : 0,
                remove_image: d.remove_image ? 1 : 0,
                variants_submitted: 1,
                variants: d.variants.map((v) => ({
                    ...(v.id ? { id: v.id } : {}),
                    name: v.name,
                    price: Number(v.price) || 0,
                    cost_price: v.cost_price !== '' ? Number(v.cost_price) : null,
                    stock_quantity: Math.max(0, Math.trunc(Number(v.stock_quantity) || 0)),
                    sku: v.sku || null,
                    barcode: v.barcode || null,
                    is_active: v.is_active ? 1 : 0,
                })),
            };
            if (!d.image) delete payload.image;
            if (editing) {
                payload._method = 'put';
                delete payload.stock_quantity;
            }
            return payload as typeof d;
        });
        form.post(editing ? `/products/${product!.id}` : '/products', { forceFormData: true, preserveScroll: true });
    };

    const currentImage = preview ?? (data.remove_image ? undefined : product?.image);

    return (
        <form onSubmit={submit}>
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div className="lg:col-span-2 space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Informasi produk</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <Input label="Nama produk" value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} placeholder="mis. Nasi Goreng Spesial" autoFocus={!editing} />
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <Select
                                    label="Kategori"
                                    value={data.category_id}
                                    onChange={(e) => setData('category_id', e.target.value)}
                                    error={errors.category_id}
                                    placeholder="Tanpa kategori"
                                    options={categories.map((c) => ({ value: c.id, label: c.name }))}
                                />
                                <Select label="Satuan" value={data.unit} onChange={(e) => setData('unit', e.target.value)} error={errors.unit} options={units} />
                                <Select label="Stasiun KDS" value={data.kitchen_station} onChange={(e) => setData('kitchen_station', e.target.value as 'kitchen' | 'bar' | 'pastry' | 'all')} error={(errors as Record<string, string>).kitchen_station} options={stations} />
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <Input label="SKU" value={data.sku} onChange={(e) => setData('sku', e.target.value)} error={errors.sku} placeholder="Kosongkan untuk otomatis" />
                                <Input label="Barcode" value={data.barcode} onChange={(e) => setData('barcode', e.target.value)} error={errors.barcode} />
                            </div>
                            <Textarea label="Deskripsi" rows={3} value={data.description} onChange={(e) => setData('description', e.target.value)} error={errors.description} placeholder="Tampil di kartu produk POS (opsional)" />
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Harga &amp; margin</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <Input label="Harga jual" type="number" inputMode="numeric" min={0} value={data.price} onChange={(e) => setData('price', e.target.value)} error={errors.price} leftAddon={<span className="text-sm">Rp</span>} />
                                <Input label="Harga modal (HPP)" type="number" inputMode="numeric" min={0} value={data.cost_price} onChange={(e) => setData('cost_price', e.target.value)} error={errors.cost_price} leftAddon={<span className="text-sm">Rp</span>} />
                            </div>
                            <div className={cn('margin-preview', margin !== null && (margin < 20 ? 'is-low' : margin < 40 ? 'is-mid' : 'is-high'))}>
                                <div>
                                    <small>
                                        <TrendingUp size={13} /> Laba per {data.unit}
                                    </small>
                                    <strong>{cost > 0 ? formatCurrency(profit) : '—'}</strong>
                                </div>
                                <div>
                                    <small>
                                        <Percent size={13} /> Margin
                                    </small>
                                    <strong>{margin !== null ? `${margin.toFixed(1)}%` : '—'}</strong>
                                </div>
                                <p>{margin === null ? 'Isi harga modal untuk melihat margin.' : margin < 20 ? 'Margin tipis — pertimbangkan menaikkan harga.' : margin < 40 ? 'Margin cukup sehat.' : 'Margin sangat baik.'}</p>
                            </div>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Stok</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <Switch checked={data.track_stock} onChange={(v) => setData('track_stock', v)} label="Lacak stok" description="Stok berkurang otomatis saat pesanan dibayar dan POS menolak penjualan melebihi stok." />
                            {data.track_stock && (
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
                                    {!editing && <Input label="Stok awal" type="number" min={0} value={data.stock_quantity} onChange={(e) => setData('stock_quantity', e.target.value)} error={errors.stock_quantity} />}
                                    <Input label="Batas stok rendah" type="number" min={0} value={data.low_stock_threshold} onChange={(e) => setData('low_stock_threshold', e.target.value)} error={errors.low_stock_threshold} />
                                    {editing && (
                                        <p className="text-sm text-muted" style={{ alignSelf: 'center' }}>
                                            Stok saat ini <strong style={{ color: 'var(--text-primary)' }}>{product!.stock_quantity}</strong>. Ubah lewat “Sesuaikan stok” di halaman detail atau Stock Opname.
                                        </p>
                                    )}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>
                                <Tags size={18} className="title-icon" /> Varian produk
                            </CardTitle>
                            <Button type="button" variant="secondary" size="sm" leftIcon={<Plus size={15} />} onClick={addVariant}>
                                Tambah varian
                            </Button>
                        </CardHeader>
                        <CardBody>
                            {data.variants.length === 0 ? (
                                <p className="text-sm text-muted">Belum ada varian. Gunakan varian bila produk punya ukuran/rasa dengan harga, stok, atau barcode berbeda (mis. Regular / Large).</p>
                            ) : (
                                <div className="space-y-4">
                                    {data.variants.map((v, idx) => (
                                        <div key={v.id ?? `new-${idx}`} className="rounded-lg border p-3 space-y-3" style={{ borderColor: 'var(--border-subtle)', background: 'var(--bg-subtle)' }}>
                                            <div className="flex items-center justify-between gap-3">
                                                <strong className="text-sm" style={{ color: 'var(--text-primary)' }}>Varian #{idx + 1}</strong>
                                                <div className="flex items-center gap-3">
                                                    <Switch checked={v.is_active} onChange={(val) => updateVariant(idx, { is_active: val })} label="Aktif" />
                                                    <Button type="button" variant="ghost" size="sm" onClick={() => removeVariant(idx)} aria-label="Hapus varian">
                                                        <Trash2 size={15} />
                                                    </Button>
                                                </div>
                                            </div>
                                            <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                                <Input label="Nama varian" placeholder="mis. Large / Pedas" value={v.name} onChange={(e) => updateVariant(idx, { name: e.target.value })} error={(errors as Record<string, string>)[`variants.${idx}.name`]} />
                                                <Input label="Harga jual" type="number" min={0} value={v.price} onChange={(e) => updateVariant(idx, { price: e.target.value })} error={(errors as Record<string, string>)[`variants.${idx}.price`]} leftAddon={<span className="text-xs">Rp</span>} />
                                                <Input label="Modal (HPP)" type="number" min={0} value={v.cost_price} onChange={(e) => updateVariant(idx, { cost_price: e.target.value })} leftAddon={<span className="text-xs">Rp</span>} />
                                                <Input label="Stok varian" type="number" min={0} value={v.stock_quantity} onChange={(e) => updateVariant(idx, { stock_quantity: e.target.value })} />
                                            </div>
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                                <Input label="SKU varian (opsional)" value={v.sku} onChange={(e) => updateVariant(idx, { sku: e.target.value })} />
                                                <Input label="Barcode varian (opsional)" value={v.barcode} onChange={(e) => updateVariant(idx, { barcode: e.target.value })} />
                                            </div>
                                        </div>
                                    ))}
                                    {data.track_stock && (
                                        <p className="text-xs text-muted">
                                            Total stok varian aktif: <strong style={{ color: 'var(--text-primary)' }}>{variantStockTotal}</strong> {data.unit} (otomatis disinkronkan ke stok produk saat disimpan).
                                        </p>
                                    )}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {modifiers.length > 0 && (
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    <Layers size={18} className="title-icon" /> Modifier
                                </CardTitle>
                                <span className="text-xs text-muted">{data.modifier_ids.length} dipilih</span>
                            </CardHeader>
                            <CardBody>
                                <div className="modifier-chips">
                                    {modifiers.map((m) => {
                                        const on = data.modifier_ids.includes(m.id);
                                        return (
                                            <button key={m.id} type="button" className={cn('modifier-chip', on && 'is-on')} onClick={() => toggleModifier(m.id)} aria-pressed={on}>
                                                <strong>{m.name}</strong>
                                                <small>
                                                    {m.options.length} opsi{m.is_required ? ' • wajib' : ''}
                                                </small>
                                            </button>
                                        );
                                    })}
                                </div>
                                {errors.modifier_ids && <p className="form-error">{errors.modifier_ids}</p>}
                            </CardBody>
                        </Card>
                    )}
                </div>

                <div className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Foto produk</CardTitle>
                        </CardHeader>
                        <CardBody>
                            <div
                                className={cn('image-drop', dragging && 'is-dragging')}
                                onDragOver={(e) => {
                                    e.preventDefault();
                                    setDragging(true);
                                }}
                                onDragLeave={() => setDragging(false)}
                                onDrop={(e) => {
                                    e.preventDefault();
                                    setDragging(false);
                                    pickFile(e.dataTransfer.files?.[0]);
                                }}
                            >
                                {currentImage ? (
                                    <div className="image-drop-preview">
                                        <ProductImage src={currentImage.startsWith('data:') ? currentImage : currentImage} name={data.name || 'Produk'} size="lg" />
                                        <button type="button" className="image-drop-remove" onClick={clearImage} aria-label="Hapus foto">
                                            <Trash2 size={16} />
                                        </button>
                                    </div>
                                ) : (
                                    <button type="button" className="image-drop-empty" onClick={() => fileRef.current?.click()}>
                                        <ImagePlus size={30} />
                                        <strong>Tarik foto ke sini</strong>
                                        <span>atau klik untuk memilih • JPG/PNG/WEBP, maks 2 MB</span>
                                    </button>
                                )}
                                <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(e) => pickFile(e.target.files?.[0])} />
                            </div>
                            {currentImage && (
                                <Button type="button" variant="secondary" size="sm" className="w-full mt-3" onClick={() => fileRef.current?.click()}>
                                    Ganti foto
                                </Button>
                            )}
                            {errors.image && <p className="form-error">{errors.image}</p>}
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Status</CardTitle>
                        </CardHeader>
                        <CardBody className="space-y-4">
                            <Switch checked={data.is_active} onChange={(v) => setData('is_active', v)} label="Aktif dijual" description="Produk nonaktif disembunyikan dari POS." />
                            <Switch checked={data.is_featured} onChange={(v) => setData('is_featured', v)} label="Produk unggulan" description="Ditampilkan di bagian atas POS." />
                        </CardBody>
                    </Card>

                    <div className="form-actions">
                        <Link href="/products" className="flex-1">
                            <Button type="button" variant="secondary" className="w-full" leftIcon={<X size={16} />}>
                                Batal
                            </Button>
                        </Link>
                        <Button type="submit" className="flex-1" isLoading={form.processing} leftIcon={<Save size={16} />}>
                            {editing ? 'Simpan perubahan' : 'Simpan produk'}
                        </Button>
                    </div>
                </div>
            </div>
        </form>
    );
}
