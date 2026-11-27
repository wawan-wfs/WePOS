import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import {
    Search,
    ArrowLeft,
    Clock,
    Moon,
    Sun,
    PauseCircle,
    ShoppingCart,
    ChevronDown,
    Power,
    Wallet,
    Volume2,
    VolumeX,
    WifiOff,
    X,
    PackageSearch,
    ScanBarcode,
} from 'lucide-react';
import { Button, Drawer, Dropdown, Kbd, AnimatedNumber, Tooltip, cn, toast, useConfirm } from '@/Components/ui';
import { ProductCard } from '@/Components/pos/ProductCard';
import { CartPanel } from '@/Components/pos/CartPanel';
import { ModifierModal } from '@/Components/pos/ModifierModal';
import { PaymentModal, type PaymentSubmit } from '@/Components/pos/PaymentModal';
import { CustomerModal } from '@/Components/pos/CustomerModal';
import { TableModal } from '@/Components/pos/TableModal';
import { OpenShiftModal, CloseShiftModal, ShiftClosedModal, CashLogModal, type ClosedSummary } from '@/Components/pos/ShiftModals';
import { HeldOrdersDrawer } from '@/Components/pos/HeldOrdersDrawer';
import { PaidModal } from '@/Components/pos/PaidModal';
import type { DiscountOption, HeldOrder, OrderType, PaidSummary, PosCustomer, PosProduct, TableOption } from '@/Components/pos/types';
import { usePosCart } from '@/hooks/usePosCart';
import { useTheme } from '@/hooks/useTheme';
import { useNow, usePrefersReducedMotion } from '@/hooks/useMotion';
import { useHotkeys, useLocalStorage, useOnlineStatus } from '@/hooks/useUtility';
import { apiRequest } from '@/lib/api';
import { computeTotals, type PricedModifier } from '@/lib/pricing';
import { formatCurrency } from '@/lib/format';
import type { Category, Shift, Store,ProductVariant } from '@/types';

interface POSProps {
    categories: Category[];
    products: PosProduct[];
    customers: PosCustomer[];
    openOrders: HeldOrder[];
    currentShift: Shift | null;
    store: Store;
    tables: TableOption[];
    discounts: DiscountOption[];
    warehouseOptions?: Array<{id:number;name:string}>;
}

const uuid = () => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `k-${Date.now()}-${Math.random().toString(36).slice(2)}`);

/** Small tick/beep so cashiers get audible feedback (toggle persisted; off by default on first use = on). */
function beep(freq = 880, ms = 70) {
    try {
        const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
        const ctx = new Ctx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.frequency.value = freq;
        osc.type = 'sine';
        gain.gain.setValueAtTime(0.06, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + ms / 1000);
        osc.connect(gain).connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + ms / 1000);
        osc.onended = () => ctx.close();
    } catch {
        /* audio unavailable */
    }
}

export default function POSIndex({ categories = [], products = [], customers = [], openOrders = [], currentShift, store, tables = [], discounts = [], warehouseOptions = [] }: POSProps) {
    const cart = usePosCart(products);
    const confirm = useConfirm();
    const { toggleTheme, isDark } = useTheme();
    const online = useOnlineStatus();
    const reduced = usePrefersReducedMotion();
    const now = useNow(30_000);
    const [sound, setSound] = useLocalStorage<boolean>('wepos-pos-sound', true);

    // Order meta
    // /pos?table=Meja%203 (from the Tables page) pre-selects a dine-in table
    const presetTable = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('table') ?? '' : '';
    const [warehouseId,setWarehouseId]=useState<number|null>(null);
    const [orderType, setOrderType] = useState<OrderType>('dine_in');
    const [tableName, setTableName] = useState(presetTable);
    const [customer, setCustomer] = useState<PosCustomer | null>(null);
    const [voucher, setVoucher] = useState<DiscountOption | null>(null);
    const [orderNotes, setOrderNotes] = useState('');
    const [customerList, setCustomerList] = useState<PosCustomer[]>(customers);

    // Catalogue filters
    const [category, setCategory] = useState<number | null>(null);
    const [query, setQuery] = useState('');
    const searchRef = useRef<HTMLInputElement>(null);

    // UI state
    const [modifierProduct, setModifierProduct] = useState<PosProduct | null>(null);
    const [payOpen, setPayOpen] = useState(false);
    const [payTarget, setPayTarget] = useState<HeldOrder | null>(null);
    const [payError, setPayError] = useState('');
    const [customerOpen, setCustomerOpen] = useState(false);
    const [tableOpen, setTableOpen] = useState(false);
    const [heldOpen, setHeldOpen] = useState(false);
    const [heldBusy, setHeldBusy] = useState<number | null>(null);
    const [cartSheet, setCartSheet] = useState(false);
    const [openShiftModal, setOpenShiftModal] = useState(!currentShift);
    const [closeShiftModal, setCloseShiftModal] = useState(false);
    const [cashLogModal, setCashLogModal] = useState(false);
    const [closedSummary, setClosedSummary] = useState<ClosedSummary | null>(null);
    const [paid, setPaid] = useState<PaidSummary | null>(null);
    const [busy, setBusy] = useState(false);

    const cartIconRef = useRef<HTMLSpanElement>(null);
    const fabRef = useRef<HTMLButtonElement>(null);
    const checkoutKey = useRef<string>(uuid());
    const shiftOpen = !!currentShift;

    useEffect(() => setCustomerList(customers), [customers]);

    // Keep the voucher list fresh if the server sends a new one after a reload
    useEffect(() => {
        if (voucher && !discounts.some((d) => d.id === voucher.id)) setVoucher(null);
    }, [discounts, voucher]);

    const totals = useMemo(() => computeTotals(cart.lines, voucher, store), [cart.lines, voucher, store]);

    /* ---------- catalogue ---------- */
    const counts = useMemo(() => {
        const map = new Map<number, number>();
        products.forEach((p) => p.category_id && map.set(p.category_id, (map.get(p.category_id) ?? 0) + 1));
        return map;
    }, [products]);

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        return products.filter((p) => {
            if (!p.is_active) return false;
            if (category && p.category_id !== category) return false;
            if (!q) return true;
            return p.name.toLowerCase().includes(q) || (p.sku ?? '').toLowerCase().includes(q) || (p.barcode ?? '').toLowerCase().includes(q);
        });
    }, [products, category, query]);

    /* ---------- feedback helpers ---------- */
    const flyToCart = useCallback(
        (origin: HTMLElement | null) => {
            if (!origin || reduced) return;
            const target = [cartIconRef.current, fabRef.current].find((el) => el && el.offsetParent !== null);
            if (!target) return;
            const a = origin.getBoundingClientRect();
            const b = target.getBoundingClientRect();
            const dot = document.createElement('div');
            dot.className = 'fly-dot';
            dot.style.left = `${a.left + a.width / 2 - 15}px`;
            dot.style.top = `${a.top + a.height / 3 - 15}px`;
            document.body.appendChild(dot);
            const dx = b.left + b.width / 2 - (a.left + a.width / 2);
            const dy = b.top + b.height / 2 - (a.top + a.height / 3);
            const anim = dot.animate(
                [
                    { transform: 'translate(0,0) scale(1)', opacity: 1 },
                    { transform: `translate(${dx * 0.55}px, ${dy * 0.35 - 40}px) scale(0.8)`, opacity: 0.95, offset: 0.5 },
                    { transform: `translate(${dx}px, ${dy}px) scale(0.25)`, opacity: 0.2 },
                ],
                { duration: 620, easing: 'cubic-bezier(0.4, 0, 0.2, 1)' }
            );
            anim.onfinish = () => dot.remove();
        },
        [reduced]
    );

    const tick = useCallback(
        (freq?: number, ms?: number) => {
            if (sound) beep(freq, ms);
        },
        [sound]
    );

    /* ---------- cart actions ---------- */
    const addProduct = useCallback(
        (product: PosProduct, origin: HTMLElement | null, modifiers: PricedModifier[] = [], quantity = 1, notes?: string,variant?:ProductVariant) => {
            const result = cart.add(product, modifiers, quantity, notes,variant);
            if (!result.ok) {
                toast.warning(result.reason);
                tick(220);
                return false;
            }
            flyToCart(origin);
            tick();
            return true;
        },
        [cart, flyToCart, tick]
    );

    const handleSelect = useCallback(
        (product: PosProduct, origin: HTMLElement) => {
            if ((product.modifiers?.length ?? 0) > 0||(product.variants?.length??0)>0) {
                setModifierProduct(product);
                return;
            }
            addProduct(product, origin);
        },
        [addProduct]
    );

    const onSearchEnter = () => {
        const q = query.trim().toLowerCase();
        if (!q) return;
        const exact = products.find((p) => p.is_active && ((p.barcode ?? '').toLowerCase() === q || (p.sku ?? '').toLowerCase() === q));
        const target = exact ?? (filtered.length === 1 ? filtered[0] : undefined);
        if (!target) return;
        if ((target.modifiers?.length ?? 0) > 0||(target.variants?.length??0)>0) setModifierProduct(target);
        else addProduct(target, searchRef.current);
        setQuery('');
    };

    const stepLine = (key: string, delta: number) => {
        const line = cart.lines.find((l) => l.key === key);
        if (!line) return;
        const res = cart.setQuantity(key, line.quantity + delta);
        if (!res.ok) {
            toast.warning(res.reason);
            tick(220);
        } else tick(delta > 0 ? 880 : 660, 45);
    };

    const applyVoucher = (code: string): string | null => {
        const found = discounts.find((d) => d.code.toLowerCase() === code.trim().toLowerCase());
        if (!found) return 'Kode voucher tidak valid atau sudah tidak berlaku';
        if (found.min_order_amount && totals.subtotal < Number(found.min_order_amount)) {
            return `Minimal belanja ${formatCurrency(found.min_order_amount)} untuk voucher ini`;
        }
        setVoucher(found);
        toast.success(`Voucher ${found.code} dipakai`);
        return null;
    };

    const resetOrder = useCallback(() => {
        cart.clear();
        setVoucher(null);
        setOrderNotes('');
        setCustomer(null);
        setTableName('');
        setWarehouseId(null);
        checkoutKey.current = uuid();
    }, [cart]);

    const clearCart = async () => {
        const ok = await confirm({ title: 'Kosongkan keranjang?', message: 'Semua item dalam keranjang akan dihapus.', confirmText: 'Ya, kosongkan' });
        if (ok) resetOrder();
    };

    const refreshServerData = () => router.reload({ only: ['products', 'openOrders', 'tables', 'customers', 'currentShift', 'warehouseOptions'] });

    /* ---------- order + payment ---------- */
    const orderPayload = () => ({
        items: cart.lines.map((l) => ({
            product_id: l.product.id,
            ...(l.variant_id?{variant_id:l.variant_id}:{}),
            quantity: l.quantity,
            notes: l.notes ?? null,
            modifiers: l.modifiers.map((m) => ({ modifier_option_id: m.modifier_option_id })),
        })),
        customer_id: customer?.id ?? null,
        order_type: orderType,
        ...(warehouseId===null?{}:{warehouse_id:warehouseId}),
        table_number: orderType === 'dine_in' && tableName ? tableName : null,
        discount_id: voucher && totals.voucherApplies ? voucher.id : null,
        notes: orderNotes.trim() || null,
        idempotency_key: checkoutKey.current,
    });

    const createOrder = async () => {
        const res = await apiRequest<{ order: { id: number; order_number: string; total: number | string } }>('/pos/orders', 'POST', orderPayload());
        return res;
    };

    const holdOrder = async () => {
        if (cart.lines.length === 0 || busy || !shiftOpen) return;
        if (orderType === 'dine_in' && !tableName) {
            const ok = await confirm({ title: 'Belum memilih meja', message: 'Simpan order dine-in tanpa nomor meja?', confirmText: 'Ya, simpan', variant: 'primary' });
            if (!ok) return;
        }
        setBusy(true);
        const res = await createOrder();
        setBusy(false);
        if (!res.ok) {
            toast.error(res.error ?? 'Gagal menyimpan order');
            return;
        }
        toast.success(`Order ${res.data.order.order_number} disimpan — bayar nanti dari “Tertunda”`);
        resetOrder();
        setCartSheet(false);
        refreshServerData();
    };

    const startPay = () => {
        if (cart.lines.length === 0 || !shiftOpen || busy) return;
        if (!online) return toast.error('Anda sedang offline. Pembayaran memerlukan koneksi.');
        setPayTarget(null);
        setPayError('');
        setPayOpen(true);
    };

    const startPayHeld = (order: HeldOrder) => {
        setPayTarget(order);
        setPayError('');
        setHeldOpen(false);
        setPayOpen(true);
    };

    const cancelHeld = async (order: HeldOrder) => {
        const ok = await confirm({ title: `Batalkan ${order.order_number}?`, message: 'Order tertunda ini akan dibatalkan.', confirmText: 'Ya, batalkan' });
        if (!ok) return;
        setHeldBusy(order.id);
        const res = await apiRequest(`/pos/orders/${order.id}/cancel`, 'POST', {});
        setHeldBusy(null);
        if (!res.ok) return toast.error(res.error ?? 'Gagal membatalkan order');
        toast.success(`${order.order_number} dibatalkan`);
        refreshServerData();
    };

    const submitPayment = async (payload: PaymentSubmit) => {
        setBusy(true);
        setPayError('');

        let orderId: number;
        let orderNumber: string;
        let total: number;

        if (payTarget) {
            orderId = payTarget.id;
            orderNumber = payTarget.order_number;
            total = Number(payTarget.total);
        } else {
            const created = await createOrder();
            if (!created.ok) {
                setBusy(false);
                setPayError(created.error ?? 'Gagal membuat order');
                return;
            }
            orderId = created.data.order.id;
            orderNumber = created.data.order.order_number;
            total = Number(created.data.order.total);
        }

        const res = await apiRequest<{ order: { id: number } }>(`/pos/orders/${orderId}/pay`, 'POST', { payments: payload.payments });
        setBusy(false);

        if (!res.ok) {
            // The order exists (unpaid). Retrying re-uses it through the idempotency key.
            setPayError(res.error ?? 'Pembayaran gagal');
            return;
        }

        const wasHeld = !!payTarget;
        setPayOpen(false);
        setPayTarget(null);
        setPaid({
            orderId,
            orderNumber,
            total,
            change: payload.change,
            tendered: payload.tendered,
            methods: [...new Set(payload.payments.map((p) => p.payment_method))],
        });
        if (!wasHeld) resetOrder();
        setCartSheet(false);
        refreshServerData();

        if (store.settings?.auto_print_receipt !== false) openReceipt(orderId);
    };

    const openReceipt = (orderId: number) => {
        const w = window.open(`/receipt/${orderId}?print=1`, '_blank', 'width=420,height=680');
        if (w) w.onload = () => setTimeout(() => w.print(), 400);
    };

    /* ---------- shortcuts ---------- */
    useHotkeys({
        F2: (e) => {
            e.preventDefault();
            searchRef.current?.focus();
            searchRef.current?.select();
        },
        '/': (e) => {
            e.preventDefault();
            searchRef.current?.focus();
        },
        F4: (e) => {
            e.preventDefault();
            setCustomerOpen(true);
        },
        F8: (e) => {
            e.preventDefault();
            holdOrder();
        },
        F9: (e) => {
            e.preventDefault();
            startPay();
        },
    });

    const shiftMenu = [
        { label: 'Kas masuk / keluar', icon: <Wallet size={16} />, onClick: () => setCashLogModal(true) },
        { label: 'Tutup shift', icon: <Power size={16} />, onClick: () => setCloseShiftModal(true), variant: 'danger' as const, divider: true },
    ];

    const cartPanel = (
        <CartPanel
            lines={cart.lines}
            leaving={cart.leaving}
            totals={totals}
            orderType={orderType}
            onOrderType={(t) => {
                setOrderType(t);
                if (t !== 'dine_in') setTableName('');
            }}
            customer={customer}
            onPickCustomer={() => setCustomerOpen(true)}
            tableName={tableName}
            onPickTable={() => setTableOpen(true)}
            voucher={voucher}
            vouchers={discounts}
            onApplyVoucher={applyVoucher}
            onRemoveVoucher={() => setVoucher(null)}
            orderNotes={orderNotes}
            onOrderNotes={setOrderNotes}
            onInc={(k) => stepLine(k, 1)}
            onDec={(k) => stepLine(k, -1)}
            onRemove={cart.remove}
            onLineNotes={cart.setNotes}
            onClear={clearCart}
            onHold={holdOrder}
            onPay={startPay}
            shiftOpen={shiftOpen}
            busy={busy}
            cartIconRef={cartIconRef}
        />
    );

    return (
        <>
            <Head title="POS - Kasir" />

            <div className="pos-app">
                {/* ---------- Header ---------- */}
                <header className="pos-header">
                    <Tooltip content="Kembali ke dashboard" side="bottom">
                        <button type="button" className="icon-btn" onClick={() => router.visit('/dashboard')} aria-label="Kembali ke dashboard">
                            <ArrowLeft size={20} />
                        </button>
                    </Tooltip>
                    <div className="pos-brand">
                        <div className="sidebar-logo" style={{ width: 34, height: 34, fontSize: 15 }}>W</div>
                        <div className="pos-brand-text">
                            <strong>WePOS Kasir</strong>
                            <small className="text-muted">by WFS Project</small>
                            <span>{store?.name}</span>
                        </div>
                    </div>

                    <div className="pos-search">
                        <Search size={17} />
                        <input
                            ref={searchRef}
                            value={query}
                            placeholder="Cari produk / scan barcode…"
                            aria-label="Cari produk"
                            onChange={(e) => setQuery(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') onSearchEnter();
                                if (e.key === 'Escape') {
                                    setQuery('');
                                    searchRef.current?.blur();
                                }
                            }}
                        />
                        {query ? (
                            <button type="button" className="input-clear" onClick={() => setQuery('')} aria-label="Hapus pencarian">
                                <X size={15} />
                            </button>
                        ) : (
                            <span className="pos-search-hint">
                                <ScanBarcode size={15} />
                                <Kbd>F2</Kbd>
                            </span>
                        )}
                    </div>

                    <div className="pos-header-actions">
                        {(warehouseOptions.length>0||warehouseId!==null)&&<label className="flex items-center gap-2 text-xs"><span>Gudang</span><select aria-label="Gudang penjualan" className="border rounded-lg bg-transparent p-2 max-w-40" disabled={busy||payOpen} value={warehouseId??0} onChange={e=>setWarehouseId(Number(e.target.value)||null)}><option value={0}>Default produk</option>{warehouseId!==null&&!warehouseOptions.some(w=>w.id===warehouseId)&&<option value={warehouseId}>Lokasi tidak tersedia #{warehouseId}</option>}{warehouseOptions.map(w=><option key={w.id} value={w.id}>{w.name}</option>)}</select></label>}
                        <button type="button" className="pos-held-btn" onClick={() => setHeldOpen(true)} aria-label={`Order tertunda: ${openOrders.length}`}>
                            <PauseCircle size={18} />
                            <span>Tertunda</span>
                            {openOrders.length > 0 && <b key={openOrders.length} className="anim-bump">{openOrders.length}</b>}
                        </button>

                        {shiftOpen ? (
                            <Dropdown
                                trigger={
                                    <div className="pos-shift-pill is-open" role="button" title="Menu shift">
                                        <span className="status-dot live" />
                                        <span>Shift aktif</span>
                                        <ChevronDown size={14} />
                                    </div>
                                }
                                items={shiftMenu}
                            />
                        ) : (
                            <button type="button" className="pos-shift-pill is-closed" onClick={() => setOpenShiftModal(true)}>
                                <span className="status-dot" />
                                <span>Buka shift</span>
                            </button>
                        )}

                        <Tooltip content={sound ? 'Suara aktif' : 'Suara mati'} side="bottom">
                            <button type="button" className="icon-btn" onClick={() => setSound((s) => !s)} aria-label="Ubah suara">
                                {sound ? <Volume2 size={19} /> : <VolumeX size={19} />}
                            </button>
                        </Tooltip>
                        <Tooltip content={isDark ? 'Mode terang' : 'Mode gelap'} side="bottom">
                            <button type="button" className="icon-btn theme-toggle" onClick={toggleTheme} aria-label="Ganti tema">
                                {isDark ? <Sun size={19} /> : <Moon size={19} />}
                            </button>
                        </Tooltip>
                        <div className="pos-clock">
                            <Clock size={14} />
                            {now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}
                        </div>
                    </div>
                </header>

                {!online && (
                    <div className="pos-offline" role="alert">
                        <WifiOff size={16} /> Anda offline — keranjang tetap tersimpan, tetapi pembayaran perlu koneksi.
                    </div>
                )}

                {/* ---------- Body ---------- */}
                <div className="pos-body">
                    <section className="pos-main">
                        <div className="pos-cats hide-scrollbar" role="tablist" aria-label="Kategori">
                            <button type="button" role="tab" aria-selected={category === null} className={cn('pos-cat', category === null && 'is-active')} onClick={() => setCategory(null)}>
                                Semua <span>{products.filter((p) => p.is_active).length}</span>
                            </button>
                            {categories.map((c) => (
                                <button key={c.id} type="button" role="tab" aria-selected={category === c.id} className={cn('pos-cat', category === c.id && 'is-active')} onClick={() => setCategory(c.id)}>
                                    {c.name} <span>{counts.get(c.id) ?? 0}</span>
                                </button>
                            ))}
                        </div>

                        <div className="pos-grid-wrap">
                            {filtered.length === 0 ? (
                                <div className="pos-no-results">
                                    <div className="anim-float">
                                        <PackageSearch size={52} />
                                    </div>
                                    <p>Produk tidak ditemukan</p>
                                    {(query || category) && (
                                        <Button
                                            variant="secondary"
                                            size="sm"
                                            onClick={() => {
                                                setQuery('');
                                                setCategory(null);
                                            }}
                                        >
                                            Reset filter
                                        </Button>
                                    )}
                                </div>
                            ) : (
                                <div className="pos-grid" key={`${category ?? 'all'}-${query ? 'q' : ''}`}>
                                    {filtered.map((product, i) => (
                                        <ProductCard key={product.id} product={product} qty={cart.quantityOf(product.id)} index={i} onSelect={handleSelect} />
                                    ))}
                                </div>
                            )}
                        </div>
                    </section>

                    <aside className="pos-side" aria-label="Keranjang">
                        {cartPanel}
                    </aside>
                </div>

                {/* Mobile cart button */}
                <button type="button" ref={fabRef} className={cn('pos-fab', cart.lines.length === 0 && 'is-empty')} onClick={() => setCartSheet(true)} aria-label="Buka keranjang">
                    <ShoppingCart size={20} />
                    <span className="pos-fab-count" key={totals.itemsCount}>{totals.itemsCount}</span>
                    <strong>
                        <AnimatedNumber value={totals.total} format={formatCurrency} duration={350} />
                    </strong>
                </button>
            </div>

            {/* ---------- Overlays ---------- */}
            <Drawer isOpen={cartSheet} onClose={() => setCartSheet(false)} side="bottom" title="Keranjang">
                <div className="pos-sheet">{cartPanel}</div>
            </Drawer>

            <ModifierModal
                product={modifierProduct}
                onClose={() => setModifierProduct(null)}
                onConfirm={(product, mods, qty, notes,variant) => {
                    if (addProduct(product, null, mods, qty, notes,variant)) {
                        setModifierProduct(null);
                        // no origin element → pulse the cart icon instead
                        cartIconRef.current?.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.4)' }, { transform: 'scale(1)' }], { duration: 350 });
                    }
                }}
            />

            <PaymentModal
                isOpen={payOpen}
                onClose={() => {
                    setPayOpen(false);
                    setPayTarget(null);
                }}
                total={payTarget ? Number(payTarget.total) : totals.total}
                title={payTarget ? `Bayar ${payTarget.order_number}` : 'Pembayaran'}
                busy={busy}
                error={payError}
                onSubmit={submitPayment}
            />

            <CustomerModal
                isOpen={customerOpen}
                onClose={() => setCustomerOpen(false)}
                customers={customerList}
                selected={customer}
                onSelect={setCustomer}
                onCreated={(c) => setCustomerList((prev) => [c, ...prev])}
            />

            <TableModal isOpen={tableOpen} onClose={() => setTableOpen(false)} tables={tables} selected={tableName} onSelect={setTableName} />

            <HeldOrdersDrawer isOpen={heldOpen} onClose={() => setHeldOpen(false)} orders={openOrders} shiftOpen={shiftOpen} busyId={heldBusy} onPay={startPayHeld} onCancel={cancelHeld} />

            <OpenShiftModal
                isOpen={openShiftModal && !shiftOpen}
                onBack={() => router.visit('/dashboard')}
                onOpened={() => {
                    setOpenShiftModal(false);
                    toast.success('Shift dibuka. Selamat bekerja!');
                    router.reload();
                }}
            />
            <CloseShiftModal isOpen={closeShiftModal} onClose={() => setCloseShiftModal(false)} onClosed={(s) => { setCloseShiftModal(false); setClosedSummary(s); }} />
            <CashLogModal isOpen={cashLogModal} onClose={() => setCashLogModal(false)} onSaved={() => toast.success('Kas tercatat')} />
            <ShiftClosedModal summary={closedSummary} onDone={() => { setClosedSummary(null); router.visit('/dashboard'); }} />

            <PaidModal summary={paid} onNew={() => { setPaid(null); searchRef.current?.focus(); }} onPrint={openReceipt} />
        </>
    );
}
