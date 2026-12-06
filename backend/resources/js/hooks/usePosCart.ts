import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { PosProduct, PosVariant } from '@/Components/pos/types';
import type { PricedModifier } from '@/lib/pricing';

export interface CartLine {
    key: string;
    product: PosProduct;
    variant?: PosVariant | null;
    quantity: number;
    unit_price: number;
    modifiers: PricedModifier[];
    notes?: string;
    /** Bumped on every change so the row can replay its "bump" animation */
    pulse: number;
}

export type AddResult = { ok: true } | { ok: false; reason: string };

const STORAGE_KEY = 'wepos-pos-cart-v1';
const LEAVE_MS = 220;

const modifierKey = (mods: PricedModifier[]) =>
    mods
        .map((m) => m.modifier_option_id)
        .sort((a, b) => a - b)
        .join('-');

const lineKey = (productId: number, variantId: number | undefined | null, mods: PricedModifier[]) =>
    `${productId}:${variantId ?? 0}:${modifierKey(mods)}`;

const availableProduct = (p: PosProduct) => (p.track_stock ? Number(p.stock_quantity) : Number.POSITIVE_INFINITY);
const availableVariant = (p: PosProduct, v?: PosVariant | null) =>
    p.track_stock && v ? Number(v.stock_quantity) : Number.POSITIVE_INFINITY;

/**
 * Cart state for the POS: stock-aware add/update, variant support, animated removal and localStorage persistence.
 */
export function usePosCart(products: PosProduct[]) {
    const [lines, setLines] = useState<CartLine[]>([]);
    const [leaving, setLeaving] = useState<string[]>([]);
    const hydrated = useRef(false);
    const productById = useMemo(() => new Map(products.map((p) => [p.id, p])), [products]);

    // Restore a saved cart once the catalogue is known
    useEffect(() => {
        if (hydrated.current) return;
        hydrated.current = true;
        try {
            const raw = window.localStorage.getItem(STORAGE_KEY);
            if (!raw) return;
            const saved = JSON.parse(raw) as Array<{ productId: number; variantId?: number | null; quantity: number; modifiers: PricedModifier[]; notes?: string }>;
            const restored: CartLine[] = [];
            for (const s of saved) {
                const product = productById.get(s.productId);
                if (!product || !product.is_active) continue;
                const variant = s.variantId ? (product.variants ?? []).find((v) => v.id === s.variantId && v.is_active) ?? null : null;
                if (s.variantId && !variant) continue;
                const max = Math.min(availableProduct(product), availableVariant(product, variant));
                const quantity = Math.min(s.quantity, max);
                if (quantity <= 0) continue;
                restored.push({
                    key: lineKey(product.id, variant?.id, s.modifiers),
                    product,
                    variant,
                    quantity,
                    unit_price: variant ? Number(variant.price) : Number(product.price),
                    modifiers: s.modifiers,
                    notes: s.notes,
                    pulse: 0,
                });
            }
            if (restored.length) setLines(restored);
        } catch {
            /* ignore corrupt storage */
        }
    }, [productById]);

    useEffect(() => {
        if (!hydrated.current) return;
        try {
            if (lines.length === 0) window.localStorage.removeItem(STORAGE_KEY);
            else
                window.localStorage.setItem(
                    STORAGE_KEY,
                    JSON.stringify(lines.map((l) => ({ productId: l.product.id, variantId: l.variant?.id ?? null, quantity: l.quantity, modifiers: l.modifiers, notes: l.notes })))
                );
        } catch {
            /* ignore quota */
        }
    }, [lines]);

    const quantityOf = useCallback((productId: number) => lines.filter((l) => l.product.id === productId).reduce((s, l) => s + l.quantity, 0), [lines]);

    const add = useCallback(
        (product: PosProduct, modifiers: PricedModifier[] = [], quantity = 1, notes?: string, variant?: PosVariant | null): AddResult => {
            const inCart = lines.filter((l) => l.product.id === product.id).reduce((s, l) => s + l.quantity, 0);
            if (inCart + quantity > availableProduct(product)) {
                return {
                    ok: false,
                    reason:
                        availableProduct(product) <= 0
                            ? `${product.name} sedang habis`
                            : `Stok ${product.name} tidak mencukupi (tersedia: ${product.stock_quantity})`,
                };
            }
            if (variant) {
                const variantInCart = lines
                    .filter((l) => l.product.id === product.id && l.variant?.id === variant.id)
                    .reduce((s, l) => s + l.quantity, 0);
                if (variantInCart + quantity > availableVariant(product, variant)) {
                    return {
                        ok: false,
                        reason:
                            availableVariant(product, variant) <= 0
                                ? `Varian ${variant.name} sedang habis`
                                : `Stok ${variant.name} tidak mencukupi (tersedia: ${variant.stock_quantity})`,
                    };
                }
            }

            const key = lineKey(product.id, variant?.id, modifiers);
            const unitPrice = variant ? Number(variant.price) : Number(product.price);
            setLines((prev) => {
                const existing = prev.find((l) => l.key === key);
                if (existing) {
                    return prev.map((l) => (l.key === key ? { ...l, quantity: l.quantity + quantity, notes: l.notes ?? notes, pulse: l.pulse + 1 } : l));
                }
                return [...prev, { key, product, variant: variant ?? null, quantity, unit_price: unitPrice, modifiers, notes, pulse: 0 }];
            });
            return { ok: true };
        },
        [lines]
    );

    const setQuantity = useCallback(
        (key: string, quantity: number): AddResult => {
            const line = lines.find((l) => l.key === key);
            if (!line) return { ok: true };
            if (quantity <= 0) {
                remove(key);
                return { ok: true };
            }
            const others = lines.filter((l) => l.product.id === line.product.id && l.key !== key).reduce((s, l) => s + l.quantity, 0);
            if (others + quantity > availableProduct(line.product)) {
                return { ok: false, reason: `Stok ${line.product.name} tidak mencukupi (tersedia: ${line.product.stock_quantity})` };
            }
            if (line.variant) {
                const otherVar = lines
                    .filter((l) => l.product.id === line.product.id && l.variant?.id === line.variant?.id && l.key !== key)
                    .reduce((s, l) => s + l.quantity, 0);
                if (otherVar + quantity > availableVariant(line.product, line.variant)) {
                    return { ok: false, reason: `Stok ${line.variant.name} tidak mencukupi (tersedia: ${line.variant.stock_quantity})` };
                }
            }
            setLines((prev) => prev.map((l) => (l.key === key ? { ...l, quantity, pulse: l.pulse + 1 } : l)));
            return { ok: true };
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [lines]
    );

    const remove = useCallback((key: string) => {
        setLeaving((prev) => (prev.includes(key) ? prev : [...prev, key]));
        window.setTimeout(() => {
            setLines((prev) => prev.filter((l) => l.key !== key));
            setLeaving((prev) => prev.filter((k) => k !== key));
        }, LEAVE_MS);
    }, []);

    const setNotes = useCallback((key: string, notes: string) => {
        setLines((prev) => prev.map((l) => (l.key === key ? { ...l, notes: notes || undefined } : l)));
    }, []);

    const clear = useCallback(() => {
        setLines([]);
        setLeaving([]);
    }, []);

    return { lines, leaving, add, setQuantity, remove, setNotes, clear, quantityOf };
}
