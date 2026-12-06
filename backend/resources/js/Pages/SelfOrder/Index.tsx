import React, { useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { CheckCircle2, ChefHat, Minus, Plus, ShoppingBag, X } from 'lucide-react';

interface SelfVariant {
    id: number;
    name: string;
    price: number;
    sold_out: boolean;
}

interface SelfModifierOption {
    id: number;
    name: string;
    price: number;
    is_default: boolean;
}

interface SelfModifier {
    id: number;
    name: string;
    is_required: boolean;
    min_selections: number;
    max_selections: number;
    options: SelfModifierOption[];
}

interface SelfProduct {
    id: number;
    name: string;
    price: number;
    category_id: number | null;
    description: string | null;
    sold_out: boolean;
    variants?: SelfVariant[];
    modifiers?: SelfModifier[];
}

interface SelfCartLine {
    key: string;
    product: SelfProduct;
    variant: SelfVariant | null;
    modifiers: SelfModifierOption[];
    quantity: number;
}

interface Props {
    table: { name: string; zone: string | null };
    store: { name: string };
    categories: Array<{ id: number; name: string }>;
    products: SelfProduct[];
}

const formatRupiah = (value: number) =>
    new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);

export default function SelfOrder({ table, store, categories, products }: Props) {
    const [category, setCategory] = useState<number | 'all'>('all');
    const [cart, setCart] = useState<Map<string, SelfCartLine>>(new Map());
    const [customizing, setCustomizing] = useState<SelfProduct | null>(null);
    const [pickedVariant, setPickedVariant] = useState<SelfVariant | null>(null);
    const [pickedOpts, setPickedOpts] = useState<Record<number, number[]>>({});
    const [customerName, setCustomerName] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');
    const [placed, setPlaced] = useState<{ order_number: string; total: number } | null>(null);

    const visible = useMemo(
        () => products.filter((p) => category === 'all' || p.category_id === category),
        [products, category],
    );

    const lines = useMemo(() => [...cart.values()], [cart]);

    const lineUnit = (l: SelfCartLine) =>
        (l.variant?.price ?? l.product.price) + l.modifiers.reduce((s, m) => s + m.price, 0);

    const total = lines.reduce((sum, l) => sum + lineUnit(l) * l.quantity, 0);

    const makeKey = (productId: number, variantId: number | null, optIds: number[]) =>
        `${productId}:${variantId ?? 0}:${[...optIds].sort((a, b) => a - b).join(',')}`;

    const addLine = (product: SelfProduct, variant: SelfVariant | null, modifiers: SelfModifierOption[], delta = 1) => {
        const key = makeKey(product.id, variant?.id ?? null, modifiers.map((m) => m.id));
        setCart((prev) => {
            const next = new Map(prev);
            const cur = next.get(key);
            const qty = (cur?.quantity ?? 0) + delta;
            if (qty <= 0) next.delete(key);
            else next.set(key, { key, product, variant, modifiers, quantity: Math.min(qty, 20) });
            return next;
        });
        setError('');
    };

    const handleProductAdd = (p: SelfProduct) => {
        const hasVars = (p.variants?.length ?? 0) > 0;
        const hasMods = (p.modifiers?.length ?? 0) > 0;
        if (!hasVars && !hasMods) {
            addLine(p, null, [], 1);
            return;
        }
        const firstVar = p.variants?.find((v) => !v.sold_out) ?? p.variants?.[0] ?? null;
        const defaults: Record<number, number[]> = {};
        p.modifiers?.forEach((m) => {
            const defs = m.options.filter((o) => o.is_default).map((o) => o.id);
            defaults[m.id] = m.max_selections > 0 ? defs.slice(0, m.max_selections) : defs;
        });
        setPickedVariant(firstVar);
        setPickedOpts(defaults);
        setCustomizing(p);
    };

    const toggleOpt = (m: SelfModifier, optId: number) => {
        setPickedOpts((prev) => {
            const cur = prev[m.id] ?? [];
            if (cur.includes(optId)) {
                return { ...prev, [m.id]: cur.filter((id) => id !== optId) };
            }
            if (m.max_selections === 1) {
                return { ...prev, [m.id]: [optId] };
            }
            if (m.max_selections > 0 && cur.length >= m.max_selections) {
                return prev;
            }
            return { ...prev, [m.id]: [...cur, optId] };
        });
    };

    const canConfirmCustom = useMemo(() => {
        if (!customizing) return false;
        if ((customizing.variants?.length ?? 0) > 0 && (!pickedVariant || pickedVariant.sold_out)) return false;
        return (customizing.modifiers ?? []).every((m) => {
            const min = Math.max(m.min_selections, m.is_required ? 1 : 0);
            return (pickedOpts[m.id]?.length ?? 0) >= min;
        });
    }, [customizing, pickedVariant, pickedOpts]);

    const confirmCustom = () => {
        if (!customizing || !canConfirmCustom) return;
        const selectedMods: SelfModifierOption[] = [];
        (customizing.modifiers ?? []).forEach((m) => {
            const ids = pickedOpts[m.id] ?? [];
            m.options.forEach((o) => {
                if (ids.includes(o.id)) selectedMods.push(o);
            });
        });
        addLine(customizing, pickedVariant, selectedMods, 1);
        setCustomizing(null);
    };

    const productQty = (productId: number) =>
        lines.filter((l) => l.product.id === productId).reduce((s, l) => s + l.quantity, 0);

    const submit = () => {
        if (lines.length === 0 || sending) return;
        setSending(true);
        setError('');
        router.post(
            window.location.pathname,
            {
                customer_name: customerName || null,
                idempotency_key: `self-${table.name}-${Date.now()}`,
                items: lines.map((l) => ({
                    product_id: l.product.id,
                    variant_id: l.variant?.id ?? null,
                    quantity: l.quantity,
                    modifiers: l.modifiers.map((m) => ({ modifier_option_id: m.id })),
                })),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const props = page.props as unknown as { flash?: { selfOrder?: { order_number: string; total: number } } };
                    if (props.flash?.selfOrder) setPlaced(props.flash.selfOrder);
                    setCart(new Map());
                },
                onError: () => setError('Gagal mengirim pesanan. Coba lagi.'),
                onFinish: () => setSending(false),
            },
        );
    };

    if (placed) {
        return (
            <div className="self-order-done" role="status">
                <CheckCircle2 size={56} aria-hidden />
                <h1>Pesanan diterima</h1>
                <p>
                    Nomor <strong>{placed.order_number}</strong> — {formatRupiah(placed.total)}
                </p>
                <p className="self-order-hint">Pesanan dikirim ke dapur. Pembayaran dilakukan di kasir.</p>
            </div>
        );
    }

    return (
        <div className="self-order">
            <Head title={`Pesan — ${table.name}`} />
            <header className="self-order-header">
                <p className="self-order-store">{store.name}</p>
                <h1>
                    <ChefHat size={20} aria-hidden /> {table.name}
                </h1>
                <p className="self-order-hint">Pilih menu, lalu kirim. Pesanan diterus ke dapur dan dibayar di kasir.</p>
            </header>

            <div className="self-order-cats" role="tablist" aria-label="Kategori">
                <button type="button" role="tab" aria-selected={category === 'all'} className={category === 'all' ? 'is-active' : ''} onClick={() => setCategory('all')}>
                    Semua
                </button>
                {categories.map((c) => (
                    <button key={c.id} type="button" role="tab" aria-selected={category === c.id} className={category === c.id ? 'is-active' : ''} onClick={() => setCategory(c.id)}>
                        {c.name}
                    </button>
                ))}
            </div>

            <ul className="self-order-list">
                {visible.map((p) => {
                    const quantity = productQty(p.id);
                    const hasOptions = (p.variants?.length ?? 0) > 0 || (p.modifiers?.length ?? 0) > 0;
                    const simpleKey = makeKey(p.id, null, []);
                    return (
                        <li key={p.id} className={p.sold_out ? 'is-sold-out' : ''}>
                            <div className="self-order-info">
                                <strong>{p.name}</strong>
                                {p.description && <span className="self-order-desc">{p.description}</span>}
                                <span className="self-order-price">
                                    {formatRupiah(p.price)}
                                    {hasOptions ? ' • ada pilihan' : ''}
                                </span>
                            </div>
                            {p.sold_out ? (
                                <span className="self-order-soldout">Habis</span>
                            ) : !hasOptions && quantity > 0 ? (
                                <div className="self-order-stepper" aria-label={`Jumlah ${p.name}`}>
                                    <button type="button" onClick={() => addLine(p, null, [], -1)} aria-label={`Kurangi ${p.name}`}>
                                        <Minus size={14} />
                                    </button>
                                    <span aria-live="polite">{cart.get(simpleKey)?.quantity ?? quantity}</span>
                                    <button type="button" onClick={() => addLine(p, null, [], 1)} aria-label={`Tambah ${p.name}`}>
                                        <Plus size={14} />
                                    </button>
                                </div>
                            ) : (
                                <button type="button" className="self-order-add" onClick={() => handleProductAdd(p)} aria-label={`Tambah ${p.name}`}>
                                    <Plus size={16} /> {quantity > 0 ? `Tambah (${quantity})` : 'Tambah'}
                                </button>
                            )}
                        </li>
                    );
                })}
                {visible.length === 0 && <li className="self-order-empty">Belum ada menu di kategori ini.</li>}
            </ul>

            {customizing && (
                <div className="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-label={customizing.name}>
                    <div className="w-full max-w-md rounded-2xl p-5 space-y-4" style={{ background: 'var(--bg-surface)', color: 'var(--text-primary)' }}>
                        <div className="flex items-center justify-between gap-3">
                            <strong className="text-base">{customizing.name}</strong>
                            <button type="button" onClick={() => setCustomizing(null)} aria-label="Tutup">
                                <X size={18} />
                            </button>
                        </div>

                        {(customizing.variants?.length ?? 0) > 0 && (
                            <div className="space-y-2">
                                <p className="text-xs font-semibold text-muted">Pilih varian</p>
                                <div className="flex flex-wrap gap-2">
                                    {customizing.variants!.map((v) => (
                                        <button
                                            key={v.id}
                                            type="button"
                                            disabled={v.sold_out}
                                            onClick={() => setPickedVariant(v)}
                                            className="px-3 py-2 rounded-lg border text-sm"
                                            style={{
                                                borderColor: pickedVariant?.id === v.id ? 'var(--color-primary-500)' : 'var(--border-color)',
                                                opacity: v.sold_out ? 0.5 : 1,
                                            }}
                                        >
                                            {v.name} ({formatRupiah(v.price)})
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}

                        {(customizing.modifiers ?? []).map((m) => (
                            <div key={m.id} className="space-y-2">
                                <p className="text-xs font-semibold text-muted">
                                    {m.name} {m.is_required ? '(wajib)' : ''}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {m.options.map((o) => {
                                        const active = (pickedOpts[m.id] ?? []).includes(o.id);
                                        return (
                                            <button
                                                key={o.id}
                                                type="button"
                                                onClick={() => toggleOpt(m, o.id)}
                                                className="px-3 py-2 rounded-lg border text-sm"
                                                style={{
                                                    borderColor: active ? 'var(--color-primary-500)' : 'var(--border-color)',
                                                    fontWeight: active ? 600 : 400,
                                                }}
                                            >
                                                {o.name} {o.price > 0 ? `+${formatRupiah(o.price)}` : ''}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        ))}

                        <button type="button" className="self-order-submit w-full" onClick={confirmCustom} disabled={!canConfirmCustom}>
                            Tambahkan ke pesanan
                        </button>
                    </div>
                </div>
            )}

            {lines.length > 0 && (
                <footer className="self-order-bar">
                    <label className="sr-only" htmlFor="self-order-name">
                        Nama panggilan
                    </label>
                    <input id="self-order-name" type="text" placeholder="Nama panggilan (opsional)" maxLength={60} value={customerName} onChange={(e) => setCustomerName(e.target.value)} />
                    <button type="button" className="self-order-submit" onClick={submit} disabled={sending}>
                        <ShoppingBag size={16} aria-hidden />
                        {sending ? 'Mengirim…' : `Kirim · ${formatRupiah(total)}`}
                    </button>
                    {error && (
                        <p role="alert" className="self-order-error">
                            {error}
                        </p>
                    )}
                </footer>
            )}
        </div>
    );
}
