import type { Product, ProductVariant, Modifier, Customer } from '@/types';

export type PosVariant = Pick<ProductVariant, 'id' | 'product_id' | 'name' | 'sku' | 'barcode' | 'price' | 'stock_quantity' | 'is_active'>;

export interface ProductChannelPriceOption {
    id?: number;
    product_id: number;
    channel: SalesChannel;
    price: number;
}

export interface PosProduct extends Omit<Product, 'variants'> {
    variants?: PosVariant[];
    modifiers?: Array<Modifier & { options: Modifier['options'] }>;
    channel_prices?: ProductChannelPriceOption[];
}

export interface TableOption {
    id: number;
    name: string;
    capacity: number;
    zone: string | null;
    occupied: boolean;
}

export interface DiscountOption {
    id: number;
    name: string;
    code: string;
    type: 'percentage' | 'fixed';
    rule_type?: 'voucher' | 'auto_time' | 'bogo' | 'bundle';
    auto_apply?: boolean;
    value: number;
    min_order_amount: number | null;
    max_discount?: number | null;
    schedule_days?: number[] | null;
    start_time?: string | null;
    end_time?: string | null;
    buy_qty?: number | null;
    get_qty?: number | null;
    target_product_ids?: number[] | null;
    target_category_ids?: number[] | null;
}

export interface HeldOrderItem {
    id: number;
    product_id: number;
    variant_id?: number | null;
    name: string;
    quantity: number;
    unit_price: number | string;
    subtotal: number | string;
}

export interface HeldOrder {
    id: number;
    order_number: string;
    order_type: 'dine_in' | 'takeaway' | 'delivery';
    table_number?: string | null;
    total: number | string;
    created_at: string;
    notes?: string | null;
    customer?: { id: number; name: string; phone?: string | null } | null;
    items: HeldOrderItem[];
}

export type PosCustomer = Pick<Customer, 'id' | 'name' | 'phone'> & { loyalty_points?: number };

export type OrderType = 'dine_in' | 'takeaway' | 'delivery';
export type SalesChannel = 'gofood' | 'grabfood' | 'shopeefood';
export type PayMethod = 'cash' | 'card' | 'transfer' | 'qris';

export interface PaidSummary {
    orderId: number;
    orderNumber: string;
    total: number;
    change: number;
    tendered: number;
    methods: string[];
    customerPhone?: string | null;
    tableNumber?: string | null;
    items?: Array<{ name: string; quantity: number; subtotal: number }>;
}
