import type { Product, Modifier, Customer } from '@/types';

export interface PosProduct extends Product {
    modifiers?: Array<Modifier & { options: Modifier['options'] }>;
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
    value: number;
    min_order_amount: number | null;
    max_discount?: number | null;
}

export interface HeldOrder {
    id: number;
    order_number: string;
    order_type: 'dine_in' | 'takeaway' | 'delivery';
    table_number?: string | null;
    warehouse_id?: number | null;
    total: number | string;
    created_at: string;
    notes?: string | null;
    customer?: { id: number; name: string } | null;
    items: Array<{ id: number; name: string; quantity: number }>;
}

export type PosCustomer = Pick<Customer, 'id' | 'name' | 'phone'> & { loyalty_points?: number };

export type OrderType = 'dine_in' | 'takeaway' | 'delivery';
export type PayMethod = 'cash' | 'card' | 'transfer' | 'qris';

export interface PaidSummary {
    orderId: number;
    orderNumber: string;
    total: number;
    change: number;
    tendered: number;
    methods: string[];
}
