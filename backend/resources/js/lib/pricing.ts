/**
 * Cart pricing — MUST mirror App\Services\OrderService::price():
 *   subtotal = Σ (unit price + modifiers) × qty − item discounts
 *   discount = voucher (percentage with optional cap, or fixed), never more than the subtotal
 *   service charge and tax are taken on (subtotal − discount) and rounded to whole rupiah
 *   tax_inclusive: the tax is already inside the prices, so it is extracted instead of added
 * The server recomputes everything from the database; this is only the live preview.
 */

export interface PricedModifier {
    modifier_option_id: number;
    name: string;
    price: number;
}

export interface PricedLine {
    product_id?: number;
    category_id?: number;
    unit_price: number;
    quantity: number;
    discount?: number;
    modifiers: PricedModifier[];
}

export interface VoucherLike {
    id?: number;
    name?: string;
    code?: string;
    type: 'percentage' | 'fixed';
    rule_type?: 'voucher' | 'auto_time' | 'bogo' | 'bundle';
    auto_apply?: boolean;
    value: number | string;
    min_order_amount?: number | string | null;
    max_discount?: number | string | null;
    schedule_days?: number[] | null;
    start_time?: string | null;
    end_time?: string | null;
    buy_qty?: number | null;
    get_qty?: number | null;
    target_product_ids?: number[] | null;
    target_category_ids?: number[] | null;
}

export interface StoreLike {
    tax_rate?: number | string | null;
    service_charge?: number | string | null;
    settings?: {
        tax_enabled?: boolean;
        tax_inclusive?: boolean;
        tax_on_service_charge?: boolean;
        service_charge_enabled?: boolean;
        service_charge_percentage?: number | string;
        cash_rounding?: number | string;
        loyalty_point_value?: number | string;
    } | null;
}

export interface LoyaltyLike {
    points: number;
    pointValue: number;
}

export interface Totals {
    subtotal: number;
    discountAmount: number;
    appliedPromo?: VoucherLike | null;
    loyaltyDiscount: number;
    loyaltyPointsUsed: number;
    serviceCharge: number;
    tax: number;
    total: number;
    itemsCount: number;
    taxRate: number;
    serviceChargeRate: number;
    taxEnabled: boolean;
    taxInclusive: boolean;
    serviceChargeEnabled: boolean;
    voucherApplies: boolean;
}

const num = (v: unknown) => {
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
};

export function modifiersPerUnit(modifiers: PricedModifier[]): number {
    return modifiers.reduce((sum, m) => sum + num(m.price), 0);
}

export function lineTotal(line: PricedLine): number {
    return (num(line.unit_price) + modifiersPerUnit(line.modifiers)) * line.quantity - num(line.discount);
}

export function promoActiveNow(voucher: VoucherLike | null | undefined, now = new Date()): boolean {
    if (!voucher) return false;
    const days = voucher.schedule_days ?? [];
    if (days.length > 0 && !days.includes(now.getDay())) {
        return false;
    }
    if (voucher.start_time && voucher.end_time) {
        const hhmm = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
        const inWin = voucher.start_time <= voucher.end_time
            ? (hhmm >= voucher.start_time && hhmm <= voucher.end_time)
            : (hhmm >= voucher.start_time || hhmm <= voucher.end_time);
        if (!inWin) return false;
    }
    return true;
}

export function computeVoucher(voucher: VoucherLike | null | undefined, subtotal: number, lines: PricedLine[] = []): number {
    if (!voucher) return 0;
    if (!promoActiveNow(voucher)) return 0;
    if (voucher.min_order_amount && subtotal < num(voucher.min_order_amount)) return 0;

    const pids = voucher.target_product_ids ?? [];
    const cids = voucher.target_category_ids ?? [];
    const hasTargets = pids.length > 0 || cids.length > 0;

    const matching = lines.length > 0
        ? lines.filter((l) => {
              if (!hasTargets) return true;
              return (pids.length > 0 && l.product_id != null && pids.includes(l.product_id))
                  || (cids.length > 0 && l.category_id != null && cids.includes(l.category_id));
          })
        : [];

    if (lines.length > 0 && hasTargets && matching.length === 0) {
        return 0;
    }

    if (voucher.rule_type === 'bogo' && (voucher.buy_qty ?? 0) > 0 && (voucher.get_qty ?? 0) > 0 && matching.length > 0) {
        const unitPrices: number[] = [];
        for (const l of matching) {
            const unit = num(l.unit_price) + modifiersPerUnit(l.modifiers);
            for (let i = 0; i < l.quantity; i += 1) {
                unitPrices.push(Math.max(0, unit));
            }
        }
        const groupSize = (voucher.buy_qty ?? 0) + (voucher.get_qty ?? 0);
        const freeUnits = Math.floor(unitPrices.length / groupSize) * (voucher.get_qty ?? 0);
        if (freeUnits <= 0) return 0;
        unitPrices.sort((a, b) => a - b);
        let bogoAmt = unitPrices.slice(0, freeUnits).reduce((s, p) => s + p, 0);
        if (voucher.max_discount && num(voucher.max_discount) > 0) {
            bogoAmt = Math.min(bogoAmt, num(voucher.max_discount));
        }
        return Math.round(Math.min(bogoAmt, subtotal));
    }

    const baseSubtotal = lines.length > 0 && hasTargets
        ? Math.round(matching.reduce((s, l) => s + lineTotal(l), 0))
        : subtotal;

    let amount = voucher.type === 'percentage' ? baseSubtotal * (num(voucher.value) / 100) : num(voucher.value);
    if (voucher.type === 'percentage' && voucher.max_discount && num(voucher.max_discount) > 0) {
        amount = Math.min(amount, num(voucher.max_discount));
    }
    return Math.round(Math.min(amount, subtotal));
}

export function computeTotals(
    lines: PricedLine[],
    voucher: VoucherLike | null | undefined,
    store: StoreLike | null | undefined,
    loyalty?: LoyaltyLike | null,
    autoPromos: VoucherLike[] = [],
): Totals {
    const subtotal = Math.round(lines.reduce((sum, l) => sum + lineTotal(l), 0));
    const itemsCount = lines.reduce((sum, l) => sum + l.quantity, 0);

    let appliedPromo: VoucherLike | null = voucher ?? null;
    let discountAmount = computeVoucher(voucher, subtotal, lines);
    const voucherApplies = !!voucher && discountAmount > 0;

    if (!voucher && autoPromos.length > 0 && subtotal > 0) {
        let bestAmt = 0;
        let bestPromo: VoucherLike | null = null;
        for (const promo of autoPromos) {
            if (!promo.auto_apply) continue;
            const amt = computeVoucher(promo, subtotal, lines);
            if (amt > bestAmt) {
                bestAmt = amt;
                bestPromo = promo;
            }
        }
        if (bestPromo && bestAmt > 0) {
            appliedPromo = bestPromo;
            discountAmount = bestAmt;
        }
    }

    let afterDiscount = subtotal - discountAmount;

    // Points buy money off, exactly like the server: only the points that cover the bill are spent.
    let loyaltyPointsUsed = 0;
    let loyaltyDiscount = 0;
    const pointValue = num(loyalty?.pointValue ?? store?.settings?.loyalty_point_value);
    if (loyalty && loyalty.points > 0 && pointValue > 0) {
        loyaltyPointsUsed = Math.min(Math.trunc(loyalty.points), Math.floor(afterDiscount / pointValue));
        loyaltyDiscount = loyaltyPointsUsed * pointValue;
        afterDiscount = Math.max(0, afterDiscount - loyaltyDiscount);
    }

    const settings = store?.settings ?? {};
    const taxEnabled = !!settings.tax_enabled;
    const taxRate = num(store?.tax_rate);
    const serviceChargeEnabled = !!settings.service_charge_enabled;
    const serviceChargeRate = num(settings.service_charge_percentage ?? store?.service_charge);

    const taxInclusive = !!settings.tax_inclusive;
    const serviceCharge = serviceChargeEnabled && serviceChargeRate > 0 ? Math.round(afterDiscount * (serviceChargeRate / 100)) : 0;
    const taxBase = settings.tax_on_service_charge ? afterDiscount + serviceCharge : afterDiscount;
    const tax =
        taxEnabled && taxRate > 0 ? Math.round(taxInclusive ? taxBase - taxBase / (1 + taxRate / 100) : taxBase * (taxRate / 100)) : 0;

    const rawTotal = Math.round(afterDiscount + (taxInclusive ? 0 : tax) + serviceCharge);
    const rounding = num(settings.cash_rounding);
    const total = rounding === 100 || rounding === 500 ? Math.round(rawTotal / rounding) * rounding : rawTotal;

    return {
        subtotal,
        discountAmount,
        appliedPromo,
        loyaltyDiscount,
        loyaltyPointsUsed,
        serviceCharge,
        tax,
        total,
        itemsCount,
        taxRate,
        serviceChargeRate,
        taxEnabled,
        taxInclusive,
        serviceChargeEnabled,
        voucherApplies,
    };
}

/** Handy "uang pas / next bill" suggestions for a cash payment of `total`. */
export function cashSuggestions(total: number): number[] {
    if (total <= 0) return [];
    const bills = [5000, 10000, 20000, 50000, 100000, 200000];
    const out = new Set<number>([total]);
    for (const step of [5000, 10000, 50000, 100000]) {
        const up = Math.ceil(total / step) * step;
        if (up >= total) out.add(up);
    }
    bills.forEach((b) => {
        if (b >= total) out.add(b);
    });
    return [...out].sort((a, b) => a - b).slice(0, 5);
}
