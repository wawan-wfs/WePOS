import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Card, CardBody, CardHeader, CardTitle, Checkbox, Input, PageHeader, Select } from '@/Components/ui';
import { ProductForm, type ProductFormModifier } from '@/Components/ProductForm';
import { ArrowLeft, Eye, FlaskConical, PackageCheck, Plus, Save, Trash2 } from 'lucide-react';
import { formatCurrency } from '@/lib/format';
import type { Category, Product, ProductVariant } from '@/types';

interface IngredientOption {
    id: number;
    name: string;
    unit: string;
    cost_per_unit: number | string;
    stock_quantity: number | string;
}

interface RecipeLine {
    ingredient_id: number | '';
    quantity: string;
}

interface EditProductProps {
    product: Product & { modifiers?: { id: number }[]; variants?: ProductVariant[] };
    categories: Category[];
    modifiers: ProductFormModifier[];
    ingredients?: IngredientOption[];
    recipes?: Array<{ id: number; ingredient_id: number; quantity: number }>;
}

export default function EditProduct({ product, categories, modifiers = [], ingredients = [], recipes = [] }: EditProductProps) {
    const [lines, setLines] = useState<RecipeLine[]>(() =>
        recipes.map((r) => ({ ingredient_id: r.ingredient_id, quantity: String(r.quantity) }))
    );
    const [applyCost, setApplyCost] = useState(true);
    const [savingRecipe, setSavingRecipe] = useState(false);

    const bomCost = useMemo(() => {
        return lines.reduce((sum, line) => {
            if (!line.ingredient_id) return sum;
            const ing = ingredients.find((i) => i.id === Number(line.ingredient_id));
            if (!ing) return sum;
            return sum + (Number(line.quantity) || 0) * Number(ing.cost_per_unit || 0);
        }, 0);
    }, [lines, ingredients]);

    const addLine = () => setLines((prev) => [...prev, { ingredient_id: '', quantity: '1' }]);
    const removeLine = (index: number) => setLines((prev) => prev.filter((_, i) => i !== index));
    const updateLine = (index: number, patch: Partial<RecipeLine>) =>
        setLines((prev) => prev.map((line, i) => (i === index ? { ...line, ...patch } : line)));

    const saveRecipes = () => {
        const valid = lines
            .filter((l) => l.ingredient_id !== '' && Number(l.quantity) > 0)
            .map((l) => ({ ingredient_id: Number(l.ingredient_id), quantity: Number(l.quantity) }));
        setSavingRecipe(true);
        router.put(
            `/products/${product.id}/recipes`,
            { recipes: valid, apply_bom_cost: applyCost },
            { preserveScroll: true, onFinish: () => setSavingRecipe(false) }
        );
    };

    return (
        <AuthenticatedLayout
            title={`Ubah ${product.name}`}
            header={
                <PageHeader
                    breadcrumbs={[
                        { label: 'Produk', href: '/products' },
                        { label: product.name, href: `/products/${product.id}` },
                        { label: 'Ubah' },
                    ]}
                    icon={<PackageCheck size={24} />}
                    title={`Ubah ${product.name}`}
                    subtitle="Perbarui informasi, harga, stok, dan komposisi resep produk"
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

            <Card className="mt-6">
                <CardHeader>
                    <CardTitle>
                        <FlaskConical size={18} style={{ display: 'inline', verticalAlign: '-3px', marginRight: 8 }} />
                        Resep / Bill of Materials (BOM)
                    </CardTitle>
                    <span className="text-sm font-semibold tabular-nums" style={{ color: 'var(--text-primary)' }}>
                        HPP Resep: {formatCurrency(bomCost)}
                    </span>
                </CardHeader>
                <CardBody>
                    {ingredients.length === 0 ? (
                        <p className="text-sm text-muted">
                            Belum ada bahan baku aktif. Tambahkan terlebih dahulu di menu{' '}
                            <Link href="/ingredients" className="underline">
                                Bahan Baku
                            </Link>
                            .
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {lines.length === 0 ? (
                                <p className="text-sm text-muted">Produk ini belum memakai resep bahan baku.</p>
                            ) : (
                                lines.map((line, idx) => {
                                    const ing = ingredients.find((i) => i.id === Number(line.ingredient_id));
                                    const subCost = ing ? (Number(line.quantity) || 0) * Number(ing.cost_per_unit || 0) : 0;
                                    return (
                                        <div key={idx} className="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center">
                                            <div className="sm:col-span-6">
                                                <Select
                                                    aria-label="Pilih bahan baku"
                                                    value={line.ingredient_id === '' ? '' : String(line.ingredient_id)}
                                                    onChange={(e) => updateLine(idx, { ingredient_id: e.target.value ? Number(e.target.value) : '' })}
                                                    placeholder="Pilih bahan baku"
                                                    options={ingredients.map((i) => ({ value: i.id, label: `${i.name} (${i.unit})` }))}
                                                />
                                            </div>
                                            <div className="sm:col-span-3">
                                                <Input
                                                    aria-label="Takaran"
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    value={line.quantity}
                                                    onChange={(e) => updateLine(idx, { quantity: e.target.value })}
                                                    rightAddon={<span className="text-xs">{ing?.unit ?? 'unit'}</span>}
                                                />
                                            </div>
                                            <div className="sm:col-span-2 text-sm text-right tabular-nums text-muted">
                                                {formatCurrency(subCost)}
                                            </div>
                                            <div className="sm:col-span-1 flex justify-end">
                                                <button type="button" className="icon-btn" aria-label="Hapus bahan" onClick={() => removeLine(idx)}>
                                                    <Trash2 size={15} />
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })
                            )}

                            <div className="flex flex-wrap items-center justify-between gap-4 pt-2">
                                <Button type="button" variant="secondary" size="sm" leftIcon={<Plus size={15} />} onClick={addLine}>
                                    Tambah bahan resep
                                </Button>
                                <div className="flex flex-wrap items-center gap-4">
                                    <Checkbox
                                        checked={applyCost}
                                        onChange={(e) => setApplyCost(e.target.checked)}
                                        label="Perbarui harga modal produk sesuai HPP resep"
                                    />
                                    <Button type="button" leftIcon={<Save size={15} />} onClick={saveRecipes} isLoading={savingRecipe}>
                                        Simpan resep
                                    </Button>
                                </div>
                            </div>
                        </div>
                    )}
                </CardBody>
            </Card>
        </AuthenticatedLayout>
    );
}
