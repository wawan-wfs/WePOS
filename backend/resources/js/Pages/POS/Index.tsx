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
import { Modal, Button, Drawer, Dropdown, Kbd, AnimatedNumber, Tooltip, cn, toast, useConfirm } from '@/Components/ui';
import { ProductCard } from '@/Components/pos/ProductCard';
import { CartPanel } from '@/Components/pos/CartPanel';
import { ModifierModal } from '@/Components/pos/ModifierModal';
import { PaymentModal, type DynamicQrisData, type PaymentSubmit } from '@/Components/pos/PaymentModal';
import { CustomerModal } from '@/Components/pos/CustomerModal';
import { TableModal } from '@/Components/pos/TableModal';
import { OpenShiftModal, CloseShiftModal, ShiftClosedModal, CashLogModal, type ClosedSummary } from '@/Components/pos/ShiftModals';
import { HeldOrdersDrawer } from '@/Components/pos/HeldOrdersDrawer';
import { PaidModal } from '@/Components/pos/PaidModal';
import type { DiscountOption, HeldOrder, OrderType, PaidSummary, PosCustomer, PosProduct, PosVariant, SalesChannel, TableOption } from '@/Components/pos/types';
import { usePosCart } from '@/hooks/usePosCart';
import { useTheme } from '@/hooks/useTheme';
import { useNow, usePrefersReducedMotion } from '@/hooks/useMotion';
import { useHotkeys, useLocalStorage, useOnlineStatus } from '@/hooks/useUtility';
import { apiRequest } from '@/lib/api';
import { computeTotals, type PricedModifier } from '@/lib/pricing';
import { formatCurrency } from '@/lib/format';
import type { Category, Shift, Store } from '@/types';

interface POSProps {
    categories: Category[];
    products: PosProduct[];
    customers: PosCustomer[];
    openOrders: HeldOrder[];
    currentShift: Shift | null;
    store: Store;
    tables: TableOption[];
    discounts: DiscountOption[];
    blindShiftClose?: boolean;
    qrisProvider?: string;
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

export default function POSIndex({ categories = [], products = [], customers = [], openOrders = [], currentShift, store, tables = [], discounts = [], blindShiftClose = false, qrisProvider = 'manual' }: POSProps) {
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
    const [orderType, setOrderType] = useState<OrderType>('dine_in');
    const [salesChannel, setSalesChannel] = useState<SalesChannel | null>(null);
    const [tableName, setTableName] = useState(presetTable);
    const [customer, setCustomer] = useState<PosCustomer | null>(null);
    const [loyaltyPoints, setLoyaltyPoints] = useState(0);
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
    const [appendTarget, setAppendTarget] = useState<HeldOrder | null>(null);
    const [moveTarget, setMoveTarget] = useState<HeldOrder | null>(null);
    const [moveBusy, setMoveBusy] = useState(false);
    const [splitTarget, setSplitTarget] = useState<HeldOrder | null>(null);
    const [splitQty, setSplitQty] = useState<Record<number, number>>({});
    const [splitBusy, setSplitBusy] = useState(false);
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

    const loyaltyPointValue = Number(store?.settings?.loyalty_point_value ?? 0);

    // Points belong to the selected customer; switching customers must not carry them over
    useEffect(() => {
        setLoyaltyPoints(0);
    }, [customer?.id]);

    const effectiveLines = useMemo(() => {
        if (orderType !== 'delivery' || !salesChannel) return cart.lines;
        const markupPct = Number(store?.settings?.delivery_channels?.[salesChannel]?.markup_pct ?? 0);
        return cart.lines.map((l) => {
            const base = Number(l.unit_price);
            const override = !l.variant ? l.product.channel_prices?.find((cp) => cp.channel === salesChannel) : undefined;
            const next = override ? Number(override.price) : markupPct > 0 ? Math.round(base * (1 + markupPct / 100)) : base;
            return next === base ? l : { ...l, unit_price: next };
        });
    }, [cart.lines, orderType, salesChannel, store?.settings?.delivery_channels]);

    const totals = useMemo(
        () =>
            computeTotals(
                effectiveLines.map((l) => ({
                    product_id: l.product.id,
                    category_id: l.product.category_id,
                    unit_price: l.unit_price,
                    quantity: l.quantity,
                    modifiers: l.modifiers,
                })),
                voucher,
                store,
                customer && loyaltyPoints > 0 ? { points: loyaltyPoints, pointValue: loyaltyPointValue } : null,
                discounts.filter((d) => d.auto_apply)
            ),
        [effectiveLines, voucher, store, customer, loyaltyPoints, loyaltyPointValue, discounts]
    );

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
            const variantMatch = (p.variants ?? []).some(
                (v) => v.is_active !== false && ((v.name ?? '').toLowerCase().includes(q) || (v.sku ?? '').toLowerCase().includes(q) || (v.barcode ?? '').toLowerCase().includes(q))
            );
            return p.name.toLowerCase().includes(q) || (p.sku ?? '').toLowerCase().includes(q) || (p.barcode ?? '').toLowerCase().includes(q) || variantMatch;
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
        (product: PosProduct, origin: HTMLElement | null, modifiers: PricedModifier[] = [], quantity = 1, notes?: string, variant?: PosVariant | null) => {
            const result = cart.add(product, modifiers, quantity, notes, variant);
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

    const hasOptionsOrVariants = (p: PosProduct) =>
        (p.modifiers?.length ?? 0) > 0 || (p.variants?.filter((v) => v.is_active !== false).length ?? 0) > 0;

    const handleSelect = useCallback(
        (product: PosProduct, origin: HTMLElement) => {
            if (hasOptionsOrVariants(product)) {
                setModifierProduct(product);
                return;
            }
            addProduct(product, origin);
        },
        [addProduct]
    );

    const matchBarcodeOrSku = useCallback(
        (rawCode: string): { product: PosProduct; variant?: PosVariant } | null => {
            const q = rawCode.trim().toLowerCase();
            if (!q) return null;
            for (const p of products) {
                if (!p.is_active) continue;
                for (const v of p.variants ?? []) {
                    if (v.is_active !== false && ((v.barcode ?? '').toLowerCase() === q || (v.sku ?? '').toLowerCase() === q)) {
                        return { product: p, variant: v };
                    }
                }
                if ((p.barcode ?? '').toLowerCase() === q || (p.sku ?? '').toLowerCase() === q) {
                    return { product: p };
                }
            }
            return null;
        },
        [products]
    );

    const onSearchEnter = () => {
        const q = query.trim().toLowerCase();
        if (!q) return;
        const exact = matchBarcodeOrSku(q);
        if (exact) {
            if (exact.variant || !hasOptionsOrVariants(exact.product)) {
                addProduct(exact.product, searchRef.current, [], 1, undefined, exact.variant ?? null);
            } else {
                setModifierProduct(exact.product);
            }
            setQuery('');
            return;
        }
        const target = filtered.length === 1 ? filtered[0] : undefined;
        if (!target) return;
        if (hasOptionsOrVariants(target)) setModifierProduct(target);
        else addProduct(target, searchRef.current);
        setQuery('');
    };

    // Global HID barcode wedge scanner listener (fast consecutive keystrokes ending with Enter outside text inputs)
    useEffect(() => {
        let buffer = '';
        let lastKeyAt = 0;

        const onKeyDown = (e: KeyboardEvent) => {
            const tag = (e.target as HTMLElement | null)?.tagName ?? '';
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (e.target as HTMLElement | null)?.isContentEditable) {
                return;
            }
            if (modifierProduct || payOpen || openShiftModal || closeShiftModal || !!moveTarget || !!splitTarget) {
                return;
            }

            const nowMs = Date.now();
            if (nowMs - lastKeyAt > 75) {
                buffer = '';
            }
            lastKeyAt = nowMs;

            if (e.key === 'Enter') {
                if (buffer.length >= 4) {
                    const matched = matchBarcodeOrSku(buffer);
                    buffer = '';
                    if (matched) {
                        e.preventDefault();
                        if (matched.variant || !hasOptionsOrVariants(matched.product)) {
                            addProduct(matched.product, null, [], 1, undefined, matched.variant ?? null);
                        } else {
                            setModifierProduct(matched.product);
                        }
                    } else {
                        toast.warning('Barcode tidak ditemukan di katalog aktif');
                        tick(220);
                    }
                } else {
                    buffer = '';
                }
                return;
            }

            if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                buffer += e.key;
            }
        };

        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [addProduct, closeShiftModal, matchBarcodeOrSku, modifierProduct, moveTarget, openShiftModal, payOpen, splitTarget, tick]);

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
        setLoyaltyPoints(0);
        setTableName('');
        setSalesChannel(null);
        checkoutKey.current = uuid();
    }, [cart]);

    const clearCart = async () => {
        const ok = await confirm({ title: 'Kosongkan keranjang?', message: 'Semua item dalam keranjang akan dihapus.', confirmText: 'Ya, kosongkan' });
        if (ok) resetOrder();
    };

    const refreshServerData = () => router.reload({ only: ['products', 'openOrders', 'tables', 'customers', 'currentShift'] });

    /* ---------- order + payment ---------- */
    const orderPayload = () => ({
        items: cart.lines.map((l) => ({
            product_id: l.product.id,
            variant_id: l.variant?.id ?? null,
            quantity: l.quantity,
            notes: l.notes ?? null,
            modifiers: l.modifiers.map((m) => ({ modifier_option_id: m.modifier_option_id })),
        })),
        customer_id: customer?.id ?? null,
        order_type: orderType,
        sales_channel: orderType === 'delivery' ? salesChannel : null,
        table_number: orderType === 'dine_in' && tableName ? tableName : null,
        discount_id: voucher && totals.voucherApplies ? voucher.id : null,
        loyalty_points: customer && totals.loyaltyPointsUsed > 0 ? totals.loyaltyPointsUsed : 0,
        notes: orderNotes.trim() || null,
        idempotency_key: checkoutKey.current,
    });

    const startAppendToHeld = (order: HeldOrder) => {
        setHeldOpen(false);
        cart.clear();
        setAppendTarget(order);
        toast.success(`Pilih item tambahan untuk ${order.order_number}`);
    };

    const submitAppendToHeld = async () => {
        if (!appendTarget || cart.lines.length === 0 || !shiftOpen || busy) return;
        setBusy(true);
        const res = await apiRequest(`/pos/orders/${appendTarget.id}`, 'PATCH', {
            items: cart.lines.map((l) => ({
                product_id: l.product.id,
                variant_id: l.variant?.id ?? null,
                quantity: l.quantity,
                notes: l.notes ?? null,
                modifiers: l.modifiers.map((m) => ({ modifier_option_id: m.modifier_option_id })),
            })),
        });
        setBusy(false);
        if (!res.ok) {
            toast.error(res.error ?? 'Gagal menambahkan item ke bill');
            return;
        }
        toast.success(`Item ditambahkan ke ${appendTarget.order_number}`);
        setAppendTarget(null);
        resetOrder();
        setCartSheet(false);
        refreshServerData();
    };

    const openMoveTable = (order: HeldOrder) => {
        setHeldOpen(false);
        setMoveTarget(order);
    };

    const submitMoveTable = async (targetTableName: string) => {
        if (!moveTarget || moveBusy) return;
        setMoveBusy(true);
        const res = await apiRequest(`/pos/orders/${moveTarget.id}/move-table`, 'POST', { table_number: targetTableName });
        setMoveBusy(false);
        if (!res.ok) {
            toast.error(res.error ?? 'Gagal memindahkan meja');
            return;
        }
        toast.success(`${moveTarget.order_number} dipindah ke ${targetTableName}`);
        setMoveTarget(null);
        refreshServerData();
    };

    const openSplitBill = (order: HeldOrder) => {
        setHeldOpen(false);
        const init: Record<number, number> = {};
        order.items.forEach((it) => {
            init[it.id] = 0;
        });
        setSplitQty(init);
        setSplitTarget(order);
    };

    const submitSplitBill = async () => {
        if (!splitTarget || splitBusy) return;
        const selections = Object.entries(splitQty)
            .filter(([, q]) => q > 0)
            .map(([order_item_id, quantity]) => ({ order_item_id: Number(order_item_id), quantity }));

        if (selections.length === 0) {
            toast.warning('Pilih minimal 1 item untuk di-split');
            return;
        }

        setSplitBusy(true);
        const res = await apiRequest<{ split_order: { order_number: string } }>(`/pos/orders/${splitTarget.id}/split`, 'POST', {
            items: selections,
        });
        setSplitBusy(false);
        if (!res.ok) {
            toast.error(res.error ?? 'Gagal split bill');
            return;
        }
        toast.success(`Bill dipisah → ${res.data.split_order.order_number}`);
        setSplitTarget(null);
        refreshServerData();
    };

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
        const snapshotItems = wasHeld
            ? payTarget!.items.map((it) => ({ name: it.name, quantity: Number(it.quantity), subtotal: Number(it.subtotal) }))
            : cart.lines.map((l) => ({
                  name: l.variant ? `${l.product.name} (${l.variant.name})` : l.product.name,
                  quantity: l.quantity,
                  subtotal: (Number(l.unit_price) + l.modifiers.reduce((s, m) => s + m.price, 0)) * l.quantity,
              }));
        const snapshotPhone = wasHeld ? payTarget!.customer?.phone : customer?.phone;
        const snapshotTable = wasHeld ? payTarget!.table_number : orderType === 'dine_in' ? tableName || null : null;

        setPayOpen(false);
        setPayTarget(null);
        setPaid({
            orderId,
            orderNumber,
            total,
            change: payload.change,
            tendered: payload.tendered,
            methods: [...new Set(payload.payments.map((p) => p.payment_method))],
            customerPhone: snapshotPhone,
            tableNumber: snapshotTable,
            items: snapshotItems,
        });
        if (!wasHeld) resetOrder();
        setCartSheet(false);
        refreshServerData();

        if (store.settings?.auto_print_receipt !== false) openReceipt(orderId);
    };

    const generateDynamicQris = async (amount: number): Promise<DynamicQrisData | null> => {
        let targetId = payTarget?.id ?? null;
        if (!targetId) {
            const created = await createOrder();
            if (!created.ok) {
                setPayError(created.error ?? 'Gagal membuat order untuk QRIS');
                return null;
            }
            targetId = created.data.order.id;
        }
        const res = await apiRequest<{ transaction: DynamicQrisData }>(`/pos/orders/${targetId}/qris`, 'POST', { amount });
        if (!res.ok) {
            setPayError(res.error ?? 'Gagal membuat QRIS');
            return null;
        }
        return res.data.transaction ?? null;
    };

    const checkDynamicQrisStatus = async (orderId: number) => {
        const res = await apiRequest<{ payment_status: string; transaction?: { status: string } | null; order?: Record<string, unknown> | null }>(`/pos/orders/${orderId}/qris/status`);
        if (!res.ok) return null;
        return {
            status: res.data.payment_status === 'paid' ? 'paid' : (res.data.transaction?.status ?? 'pending'),
            order: res.data.order ?? null,
        };
    };

    const handleQrisSettled = (orderId: number, orderData: Record<string, unknown>) => {
        const wasHeld = !!payTarget;
        setPayOpen(false);
        setPayTarget(null);
        setPaid({
            orderId,
            orderNumber: String(orderData.order_number ?? `#${orderId}`),
            total: Number(orderData.total ?? totals.total),
            change: 0,
            tendered: Number(orderData.total ?? totals.total),
            methods: ['qris'],
            customerPhone: wasHeld ? payTarget?.customer?.phone : customer?.phone,
            tableNumber: wasHeld ? payTarget?.table_number : orderType === 'dine_in' ? tableName || null : null,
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
            lines={effectiveLines}
            leaving={cart.leaving}
            totals={totals}
            appendOrder={appendTarget}
            onCancelAppend={() => {
                setAppendTarget(null);
                cart.clear();
            }}
            onAppendSubmit={submitAppendToHeld}
            orderType={orderType}
            onOrderType={(t) => {
                setOrderType(t);
                if (t !== 'dine_in') setTableName('');
                if (t !== 'delivery') setSalesChannel(null);
            }}
            salesChannel={salesChannel}
            onSalesChannel={setSalesChannel}
            deliveryChannels={store?.settings?.delivery_channels}
            customer={customer}
            onPickCustomer={() => setCustomerOpen(true)}
            loyaltyPoints={loyaltyPoints}
            onLoyaltyPoints={setLoyaltyPoints}
            loyaltyPointValue={loyaltyPointValue}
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
                            <span>{store?.name}</span>
                        </div>
                    </div>

                    <div className="pos-search">
                        <Search size={17} />
                        <input
                            id="pos-search-input"
                            name="pos_search"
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
                                    <div>
                                        <PackageSearch size={48} />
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
                                <div className="pos-grid">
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
                onConfirm={(product, mods, qty, notes, variant) => {
                    if (addProduct(product, null, mods, qty, notes, variant)) {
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
                qrisProvider={qrisProvider}
                onGenerateQris={generateDynamicQris}
                onCheckQrisStatus={checkDynamicQrisStatus}
                onQrisSettled={handleQrisSettled}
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

            <HeldOrdersDrawer
                isOpen={heldOpen}
                onClose={() => setHeldOpen(false)}
                orders={openOrders}
                shiftOpen={shiftOpen}
                busyId={heldBusy}
                onPay={startPayHeld}
                onCancel={cancelHeld}
                onAddItems={startAppendToHeld}
                onMoveTable={openMoveTable}
                onSplitBill={openSplitBill}
            />

            <Modal isOpen={!!moveTarget} onClose={() => !moveBusy && setMoveTarget(null)} title={`Pindah meja · ${moveTarget?.order_number ?? ''}`} size="sm">
                <div className="grid grid-cols-2 gap-2">
                    {tables.map((t) => {
                        const isSame = moveTarget?.table_number === t.name;
                        return (
                            <Button
                                key={t.id}
                                variant={isSame ? 'secondary' : t.occupied ? 'ghost' : 'primary'}
                                disabled={isSame || moveBusy}
                                onClick={() => submitMoveTable(t.name)}
                            >
                                {t.name} {t.occupied ? '(Terisi)' : ''}
                            </Button>
                        );
                    })}
                </div>
            </Modal>

            <Modal
                isOpen={!!splitTarget}
                onClose={() => !splitBusy && setSplitTarget(null)}
                title={`Split bill · ${splitTarget?.order_number ?? ''}`}
                size="md"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setSplitTarget(null)} disabled={splitBusy}>
                            Batal
                        </Button>
                        <Button onClick={submitSplitBill} isLoading={splitBusy}>
                            Buat tagihan terpisah
                        </Button>
                    </>
                }
            >
                {splitTarget && (
                    <div className="space-y-3">
                        <p className="text-xs text-muted">Pilih jumlah item yang ingin dipindahkan ke tagihan baru (minimal 1 item tetap di tagihan utama).</p>
                        {splitTarget.items.map((item) => {
                            const selected = splitQty[item.id] ?? 0;
                            return (
                                <div key={item.id} className="flex items-center justify-between gap-3 rounded-lg border p-2.5" style={{ borderColor: 'var(--border-subtle)' }}>
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium truncate" style={{ color: 'var(--text-primary)' }}>{item.name}</p>
                                        <p className="text-xs text-muted">
                                            Tersedia: {item.quantity} × {formatCurrency(item.unit_price)}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            disabled={selected <= 0}
                                            onClick={() => setSplitQty((prev) => ({ ...prev, [item.id]: Math.max(0, (prev[item.id] ?? 0) - 1) }))}
                                        >
                                            −
                                        </Button>
                                        <span className="w-6 text-center text-sm font-semibold tabular-nums">{selected}</span>
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            disabled={selected >= Number(item.quantity)}
                                            onClick={() => setSplitQty((prev) => ({ ...prev, [item.id]: Math.min(Number(item.quantity), (prev[item.id] ?? 0) + 1) }))}
                                        >
                                            +
                                        </Button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </Modal>

            <OpenShiftModal
                isOpen={openShiftModal && !shiftOpen}
                onBack={() => router.visit('/dashboard')}
                onOpened={() => {
                    setOpenShiftModal(false);
                    toast.success('Shift dibuka. Selamat bekerja!');
                    router.reload();
                }}
            />
            <CloseShiftModal
                isOpen={closeShiftModal}
                blindClose={blindShiftClose}
                onClose={() => setCloseShiftModal(false)}
                onClosed={(s) => {
                    setCloseShiftModal(false);
                    setClosedSummary(s);
                }}
            />
            <CashLogModal isOpen={cashLogModal} onClose={() => setCashLogModal(false)} onSaved={() => toast.success('Kas tercatat')} />
            <ShiftClosedModal summary={closedSummary} onDone={() => { setClosedSummary(null); router.visit('/dashboard'); }} />

            <PaidModal
                summary={paid}
                storeName={store?.name ?? 'WePOS'}
                onNew={() => {
                    setPaid(null);
                    searchRef.current?.focus();
                }}
                onPrint={openReceipt}
            />
        </>
    );
}
