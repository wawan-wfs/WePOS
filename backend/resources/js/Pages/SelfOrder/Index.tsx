import React, { useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { CheckCircle2, ChefHat, Minus, Plus, ShoppingBag } from 'lucide-react';

interface SelfProduct {
    id: number;
    name: string;
    price: number;
    category_id: number | null;
    description: string | null;
    sold_out: boolean;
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
    const [cart, setCart] = useState<Map<number, number>>(new Map());
    const [customerName, setCustomerName] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');
    const [placed, setPlaced] = useState<{ order_number: string; total: number } | null>(null);

    const visible = useMemo(
        () => products.filter((p) => category === 'all' || p.category_id === category),
        [products, category],
    );

    const lines = useMemo(
        () =>
            [...cart.entries()]
                .map(([id, quantity]) => ({ product: products.find((p) => p.id === id)!, quantity }))
                .filter((l) => l.product),
        [cart, products],
    );

    const total = lines.reduce((sum, l) => sum + l.product.price * l.quantity, 0);

    const change = (product: SelfProduct, delta: number) => {
        setCart((prev) => {
            const next = new Map(prev);
            const quantity = (next.get(product.id) ?? 0) + delta;
            if (quantity <= 0) next.delete(product.id);
            else next.set(product.id, Math.min(quantity, 20));
            return next;
        });
        setError('');
    };

    const submit = () => {
        if (lines.length === 0 || sending) return;
        setSending(true);
        setError('');
        router.post(
            window.location.pathname,
            {
                customer_name: customerName || null,
                idempotency_key: `self-${table.name}-${Date.now()}`,
                items: lines.map((l) => ({ product_id: l.product.id, quantity: l.quantity })),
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
                    const quantity = cart.get(p.id) ?? 0;
                    return (
                        <li key={p.id} className={p.sold_out ? 'is-sold-out' : ''}>
                            <div className="self-order-info">
                                <strong>{p.name}</strong>
                                {p.description && <span className="self-order-desc">{p.description}</span>}
                                <span className="self-order-price">{formatRupiah(p.price)}</span>
                            </div>
                            {p.sold_out ? (
                                <span className="self-order-soldout">Habis</span>
                            ) : quantity > 0 ? (
                                <div className="self-order-stepper" aria-label={`Jumlah ${p.name}`}>
                                    <button type="button" onClick={() => change(p, -1)} aria-label={`Kurangi ${p.name}`}>
                                        <Minus size={14} />
                                    </button>
                                    <span aria-live="polite">{quantity}</span>
                                    <button type="button" onClick={() => change(p, 1)} aria-label={`Tambah ${p.name}`}>
                                        <Plus size={14} />
                                    </button>
                                </div>
                            ) : (
                                <button type="button" className="self-order-add" onClick={() => change(p, 1)} aria-label={`Tambah ${p.name}`}>
                                    <Plus size={16} /> Tambah
                                </button>
                            )}
                        </li>
                    );
                })}
                {visible.length === 0 && <li className="self-order-empty">Belum ada menu di kategori ini.</li>}
            </ul>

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
