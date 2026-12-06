// TypeScript declarations for WePOS Solo

// User & Auth Types
export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
    avatar?: string;
    is_active?: boolean;
    has_pin?: boolean;
    commission_rate?: number;
    roles: Role[];
    permissions: string[];
    created_at: string;
    updated_at: string;
}

export interface Role {
    id: number;
    name: string;
    guard_name: string;
    permissions: Permission[];
}

export interface Permission {
    id: number;
    name: string;
    guard_name: string;
}

// Store Types
export interface Store {
    id: number;
    name: string;
    address?: string;
    phone?: string;
    email?: string;
    logo?: string;
    tax_number?: string;
    currency: string;
    timezone: string;
    tax_rate?: number;
    service_charge?: number;
    receipt_header?: string;
    receipt_footer?: string;
    /** Receipt: show the logo (stored in settings.show_logo, exposed on the receipt settings page) */
    show_logo?: boolean;
    settings: StoreSettings;
    created_at: string;
    updated_at: string;
}

export interface StoreSettings {
    tax_enabled: boolean;
    /** Tax is already part of the shelf prices (extracted from, not added to, the total) */
    tax_inclusive?: boolean;
    service_charge_enabled: boolean;
    service_charge_percentage: number;
    receipt_header?: string;
    receipt_footer?: string;
    currency_symbol: string;
    currency_position: 'before' | 'after';
    decimal_places: number;
    kitchen_display_enabled?: boolean;
    blind_shift_close?: boolean;
    kds_sla_minutes?: number;
    qris_provider?: 'manual' | 'midtrans' | 'xendit' | 'duitku';
    qris_webhook_secret?: string | null;
    delivery_channels?: Record<string, { enabled?: boolean; markup_pct?: number; commission_pct?: number }>;
    /** Rupiah spent per loyalty point (0 disables earning) */
    loyalty_idr_per_point?: number;
    /** Rupiah value of one point when redeemed at checkout (0 disables redemption) */
    loyalty_point_value?: number;
    order_prefix?: string;
    show_logo?: boolean;
    auto_print_receipt?: boolean;
    notifications?: {
        email_notifications?: boolean;
        low_stock_alert?: boolean;
        daily_report?: boolean;
        shift_report?: boolean;
    };
    /** Store-wide look: theme and compact sidebar are defaults, users can still override locally */
    appearance?: {
        theme?: 'dark' | 'light' | 'auto';
        primary_color?: string;
        sidebar_compact?: boolean;
    };
}

// Catalog Types
export interface Category {
    id: number;
    name: string;
    slug: string;
    description?: string;
    image?: string;
    parent_id?: number;
    position: number;
    is_active: boolean;
    products_count?: number;
    children?: Category[];
    created_at: string;
    updated_at: string;
}

export interface Product {
    id: number;
    category_id: number;
    name: string;
    slug: string;
    sku?: string;
    barcode?: string;
    description?: string;
    image?: string;
    price: number;
    cost_price?: number;
    unit: string;
    track_stock: boolean;
    stock_quantity: number;
    low_stock_threshold: number;
    is_active: boolean;
    is_featured: boolean;
    has_variants: boolean;
    has_modifiers: boolean;
    kitchen_station?: 'kitchen' | 'bar' | 'pastry' | 'all';
    category?: Category;
    variants?: ProductVariant[];
    modifiers?: Modifier[];
    taxes?: Tax[];
    created_at: string;
    updated_at: string;
}

export interface ProductVariant {
    id: number;
    product_id: number;
    name: string;
    sku?: string;
    barcode?: string;
    price: number;
    cost_price?: number;
    stock_quantity: number;
    is_active: boolean;
    attributes: VariantAttribute[];
    created_at: string;
    updated_at: string;
}

export interface VariantAttribute {
    name: string;
    value: string;
}

export interface Modifier {
    id: number;
    name: string;
    is_required: boolean;
    min_selections: number;
    max_selections: number;
    options: ModifierOption[];
    created_at: string;
    updated_at: string;
}

export interface ModifierOption {
    id: number;
    modifier_id: number;
    name: string;
    price: number;
    is_default: boolean;
    is_active: boolean;
}

export interface Tax {
    id: number;
    name: string;
    rate: number;
    type: 'inclusive' | 'exclusive';
    is_default?: boolean;
    is_active: boolean;
    created_at: string;
    updated_at: string;
}

// Sales Types
export interface Order {
    id: number;
    order_number: string;
    shift_id: number;
    user_id: number;
    customer_id?: number;
    order_type: 'dine_in' | 'takeaway' | 'delivery';
    sales_channel?: 'gofood' | 'grabfood' | 'shopeefood' | null;
    channel_commission?: number;
    table_number?: string;
    status: 'pending' | 'processing' | 'ready' | 'completed' | 'cancelled';
    payment_status: 'unpaid' | 'partial' | 'paid' | 'refunded';
    subtotal: number;
    discount_amount: number;
    tax_amount: number;
    service_charge: number;
    total: number;
    paid_amount: number;
    change_amount: number;
    notes?: string;
    cancelled_at?: string | null;
    cancel_reason?: string | null;
    completed_at?: string | null;
    items: OrderItem[];
    payments: Payment[];
    user?: User;
    customer?: Customer;
    created_at: string;
    updated_at: string;
}

export interface OrderItem {
    id: number;
    order_id: number;
    product_id: number;
    variant_id?: number;
    name: string;
    quantity: number;
    unit_price: number;
    discount_amount: number;
    tax_amount: number;
    subtotal: number;
    notes?: string;
    kitchen_status?: 'pending' | 'preparing' | 'done';
    modifiers: OrderItemModifier[];
    product?: Product;
    variant?: ProductVariant;
}

export interface OrderItemModifier {
    id: number;
    order_item_id: number;
    modifier_option_id: number;
    name: string;
    price: number;
}

export interface Payment {
    id: number;
    order_id: number;
    payment_method: 'cash' | 'card' | 'transfer' | 'qris' | 'other';
    /** Amount applied to the bill (net of change) */
    amount: number;
    /** Cash handed over by the customer */
    tendered_amount?: number | null;
    reference?: string;
    notes?: string;
    created_at: string;
}

// Shift Types
export interface Shift {
    id: number;
    user_id: number;
    device_id?: number;
    opened_at: string;
    closed_at?: string;
    opening_cash: number;
    closing_cash?: number;
    expected_cash?: number;
    cash_difference?: number;
    total_sales: number;
    total_transactions: number;
    notes?: string;
    status: 'open' | 'closed';
    user?: User;
    cash_logs?: CashDrawerLog[];
    created_at: string;
    updated_at: string;
}

export interface CashDrawerLog {
    id: number;
    shift_id: number;
    type: 'cash_in' | 'cash_out';
    amount: number;
    reason: string;
    notes?: string;
    user_id: number;
    user?: User;
    created_at: string;
}

// Inventory Types
export interface StockLedger {
    id: number;
    product_id: number;
    variant_id?: number;
    type: 'in' | 'out' | 'adjustment' | 'sale' | 'refund';
    quantity: number;
    unit_cost?: number;
    reference_type?: string;
    reference_id?: number;
    notes?: string;
    user_id: number;
    product?: Product;
    user?: User;
    created_at: string;
}

// CRM Types
export interface Customer {
    id: number;
    name: string;
    phone?: string;
    email?: string;
    address?: string;
    notes?: string;
    total_transactions: number;
    total_spent: number;
    loyalty_points: number;
    birthday?: string | null;
    tier?: 'bronze' | 'silver' | 'gold' | 'platinum';
    created_at: string;
    updated_at: string;
}

// Inertia Page Props
export interface PageProps {
    [key: string]: unknown;
    auth: {
        user: User | null;
    };
    store?: Store;
    stores?: Array<{ id: number; name: string }>;
    notifications?: {
        unreadCount: number;
    };
    flash?: {
        success?: string;
        error?: string;
        warning?: string;
        info?: string;
    };
    ziggy?: {
        url: string;
        port: number | null;
        defaults: Record<string, unknown>;
        routes: Record<string, unknown>;
    };
}

// Pagination Types
export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    first_page_url: string;
    from: number;
    last_page: number;
    last_page_url: string;
    links: PaginationLink[];
    next_page_url: string | null;
    path: string;
    per_page: number;
    prev_page_url: string | null;
    to: number;
    total: number;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

// Form Types
export interface SelectOption {
    value: string | number;
    label: string;
}

// Cart Types (POS)
export interface CartItem {
    id: string;
    product: Product;
    variant?: ProductVariant;
    quantity: number;
    unit_price: number;
    discount: number;
    modifiers: CartItemModifier[];
    notes?: string;
}

export interface CartItemModifier {
    option: ModifierOption;
    quantity: number;
}

export interface CartSummary {
    subtotal: number;
    discount: number;
    tax: number;
    service_charge: number;
    total: number;
    items_count: number;
}
