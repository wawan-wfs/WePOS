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
    unit_price: number;
    quantity: number;
    discount?: number;
    modifiers: PricedModifier[];
}

export interface VoucherLike {
    type: 'percentage' | 'fixed';
    value: number | string;
    min_order_amount?: number | string | null;
    max_discount?: number | string | null;
}

export interface StoreLike {
    tax_rate?: number | string | null;
    service_charge?: number | string | null;
    settings?: {
        tax_enabled?: boolean;
        tax_inclusive?: boolean;
        service_charge_enabled?: boolean;
        service_charge_percentage?: number | string;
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

export function computeVoucher(voucher: VoucherLike | null | undefined, subtotal: number): number {
    if (!voucher) return 0;
    if (voucher.min_order_amount && subtotal < num(voucher.min_order_amount)) return 0;

    let amount = voucher.type === 'percentage' ? subtotal * (num(voucher.value) / 100) : num(voucher.value);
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
): Totals {
    const subtotal = Math.round(lines.reduce((sum, l) => sum + lineTotal(l), 0));
    const itemsCount = lines.reduce((sum, l) => sum + l.quantity, 0);

    const discountAmount = computeVoucher(voucher, subtotal);
    const voucherApplies = !!voucher && discountAmount > 0;
    let afterDiscount = subtotal - discountAmount;

    // Points buy money off, exactly like the server: only the points that cover the bill are spent.
    let loyaltyPointsUsed = 0;
    let loyaltyDiscount = 0;
    const pointValue = num(loyalty?.pointValue ?? store?.settings?.loyalty_point_value);
    if (loyalty && loyalty.points > 0 && pointValue > 0) {
        loyaltyPointsUsed = Math.min(Math.trunc(loyalty.points), Math.ceil(afterDiscount / pointValue));
        loyaltyDiscount = loyaltyPointsUsed * pointValue;
        afterDiscount -= loyaltyDiscount;
    }

    const settings = store?.settings ?? {};
    const taxEnabled = !!settings.tax_enabled;
    const taxRate = num(store?.tax_rate);
    const serviceChargeEnabled = !!settings.service_charge_enabled;
    const serviceChargeRate = num(settings.service_charge_percentage ?? store?.service_charge);

    const taxInclusive = !!settings.tax_inclusive;
    const tax =
        taxEnabled && taxRate > 0 ? Math.round(taxInclusive ? afterDiscount - afterDiscount / (1 + taxRate / 100) : afterDiscount * (taxRate / 100)) : 0;
    const serviceCharge = serviceChargeEnabled && serviceChargeRate > 0 ? Math.round(afterDiscount * (serviceChargeRate / 100)) : 0;

    return {
        subtotal,
        discountAmount,
        loyaltyDiscount,
        loyaltyPointsUsed,
        serviceCharge,
        tax,
        total: Math.round(afterDiscount + (taxInclusive ? 0 : tax) + serviceCharge),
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
