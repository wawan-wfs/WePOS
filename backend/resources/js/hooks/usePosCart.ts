import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { Product } from '@/types';
import type { PricedModifier } from '@/lib/pricing';

export interface CartLine {
    key: string;
    product: Product;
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

const available = (p: Product) => (p.track_stock ? Number(p.stock_quantity) : Number.POSITIVE_INFINITY);

/**
 * Cart state for the POS: stock-aware add/update, animated removal and localStorage persistence
 * (a page refresh no longer wipes the cashier's work).
 */
export function usePosCart(products: Product[]) {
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
            const saved = JSON.parse(raw) as Array<{ productId: number; quantity: number; modifiers: PricedModifier[]; notes?: string }>;
            const restored: CartLine[] = [];
            for (const s of saved) {
                const product = productById.get(s.productId);
                if (!product || !product.is_active) continue;
                const max = available(product);
                const quantity = Math.min(s.quantity, max);
                if (quantity <= 0) continue;
                restored.push({
                    key: `${product.id}:${modifierKey(s.modifiers)}`,
                    product,
                    quantity,
                    unit_price: Number(product.price),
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
                    JSON.stringify(lines.map((l) => ({ productId: l.product.id, quantity: l.quantity, modifiers: l.modifiers, notes: l.notes })))
                );
        } catch {
            /* ignore quota */
        }
    }, [lines]);

    const quantityOf = useCallback((productId: number) => lines.filter((l) => l.product.id === productId).reduce((s, l) => s + l.quantity, 0), [lines]);

    const add = useCallback(
        (product: Product, modifiers: PricedModifier[] = [], quantity = 1, notes?: string): AddResult => {
            const inCart = lines.filter((l) => l.product.id === product.id).reduce((s, l) => s + l.quantity, 0);
            if (inCart + quantity > available(product)) {
                return {
                    ok: false,
                    reason:
                        available(product) <= 0
                            ? `${product.name} sedang habis`
                            : `Stok ${product.name} tidak mencukupi (tersedia: ${product.stock_quantity})`,
                };
            }

            const key = `${product.id}:${modifierKey(modifiers)}`;
            setLines((prev) => {
                const existing = prev.find((l) => l.key === key);
                if (existing) {
                    return prev.map((l) => (l.key === key ? { ...l, quantity: l.quantity + quantity, notes: l.notes ?? notes, pulse: l.pulse + 1 } : l));
                }
                return [...prev, { key, product, quantity, unit_price: Number(product.price), modifiers, notes, pulse: 0 }];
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
            if (others + quantity > available(line.product)) {
                return { ok: false, reason: `Stok ${line.product.name} tidak mencukupi (tersedia: ${line.product.stock_quantity})` };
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
