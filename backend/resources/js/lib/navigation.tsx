import React from 'react';
import {
    LayoutDashboard,
    ShoppingCart,
    ReceiptText,
    LayoutGrid,
    CalendarDays,
    ChefHat,
    Package,
    Layers,
    SlidersHorizontal,
    Percent,
    Boxes,
    ClipboardCheck,
    Truck,
    ClipboardList,
    UserRound,
    Clock,
    Wallet,
    FileBarChart,
    LineChart,
    Users,
    ShieldCheck,
    Bell,
    History,
    HardDrive,
    Settings,
} from 'lucide-react';

export interface NavItem {
    name: string;
    href: string;
    icon: React.ReactNode;
    /** Permission required to see this item (undefined = everyone) */
    permission?: string;
    /** Extra words matched by the command palette */
    keywords?: string;
    /** Key in the shared `counts` Inertia prop to render as a badge */
    badgeKey?: 'kitchen' | 'notifications';
}

export interface NavSection {
    title: string;
    items: NavItem[];
    permission?: string;
}

const s = 20;

export const navigation: NavSection[] = [
    {
        title: 'Utama',
        items: [
            { name: 'Workspace Operasional', href: '/operations', icon: <ClipboardList size={s} />, keywords: 'operasional monitor stok order shift refund pembelian' },
            { name: 'Dashboard', href: '/dashboard', icon: <LayoutDashboard size={s} />, keywords: 'beranda home ringkasan' },
            { name: 'POS / Kasir', href: '/pos', icon: <ShoppingCart size={s} />, permission: 'access_pos', keywords: 'kasir transaksi jual pos' },
            { name: 'Orders', href: '/orders', icon: <ReceiptText size={s} />, permission: 'view_orders', keywords: 'pesanan transaksi riwayat' },
            { name: 'Meja', href: '/tables', icon: <LayoutGrid size={s} />, permission: 'access_pos', keywords: 'tables denah' },
            { name: 'Reservasi', href: '/reservations', icon: <CalendarDays size={s} />, permission: 'access_pos', keywords: 'booking pesan meja' },
            { name: 'Dapur', href: '/kitchen', icon: <ChefHat size={s} />, permission: 'access_pos', keywords: 'kitchen kds antrian masak', badgeKey: 'kitchen' },
        ],
    },
    {
        title: 'Katalog',
        items: [
            { name: 'Produk', href: '/products', icon: <Package size={s} />, permission: 'view_products', keywords: 'products barang menu' },
            { name: 'Kategori', href: '/categories', icon: <Layers size={s} />, permission: 'manage_categories', keywords: 'categories' },
            { name: 'Modifier', href: '/modifiers', icon: <SlidersHorizontal size={s} />, permission: 'edit_products', keywords: 'opsi tambahan topping level' },
            { name: 'Diskon & Voucher', href: '/discounts', icon: <Percent size={s} />, permission: 'apply_discount', keywords: 'promo kode voucher discount' },
        ],
    },
    {
        title: 'Inventori',
        permission: 'view_inventory',
        items: [
            { name: 'Stok', href: '/inventory', icon: <Boxes size={s} />, permission: 'view_inventory', keywords: 'inventory persediaan' },
            { name: 'Kendali warehouse', href: '/warehouse-control', icon: <Truck size={s} />, permission: 'view_inventory', keywords: 'gudang inbound ledger lokasi rekonsiliasi' },
            { name: 'Stok varian', href: '/inventory/variants', icon: <Layers size={s} />, permission: 'view_inventory', keywords: 'alokasi rekonsiliasi varian' },
            { name: 'Stock Opname', href: '/stock-opname', icon: <ClipboardCheck size={s} />, permission: 'stock_opname', keywords: 'opname hitung stok' },
            { name: 'Supplier', href: '/suppliers', icon: <Truck size={s} />, permission: 'manage_inventory', keywords: 'pemasok vendor' },
            { name: 'Purchase Order', href: '/purchase-orders', icon: <ClipboardList size={s} />, permission: 'manage_inventory', keywords: 'po pembelian restock' },
        ],
    },
    {
        title: 'Keuangan',
        items: [
            { name: 'Pelanggan', href: '/customers', icon: <UserRound size={s} />, permission: 'view_customers', keywords: 'customers member loyalti' },
            { name: 'Shift', href: '/shifts', icon: <Clock size={s} />, permission: 'manage_shifts', keywords: 'kas laci buka tutup' },
            { name: 'Pengeluaran', href: '/expenses', icon: <Wallet size={s} />, permission: 'manage_expenses', keywords: 'expenses biaya' },
            { name: 'Laporan', href: '/reports', icon: <FileBarChart size={s} />, permission: 'view_reports', keywords: 'reports penjualan export csv' },
            { name: 'Rekonsiliasi', href: '/operations/reconciliation', icon: <ClipboardCheck size={s} />, permission: 'view_reports', keywords: 'ledger selisih refund pembayaran audit' },
            { name: 'Analitik', href: '/analytics', icon: <LineChart size={s} />, permission: 'view_reports', keywords: 'analytics grafik tren' },
        ],
    },
    {
        title: 'Tim',
        permission: 'manage_users',
        items: [
            { name: 'Karyawan', href: '/employees', icon: <Users size={s} />, permission: 'manage_users', keywords: 'employees staff user' },
            { name: 'Role & Izin', href: '/roles', icon: <ShieldCheck size={s} />, permission: 'manage_roles', keywords: 'roles permissions hak akses' },
        ],
    },
    {
        title: 'Pengaturan',
        items: [
            { name: 'Notifikasi', href: '/notifications', icon: <Bell size={s} />, keywords: 'notifications pemberitahuan', badgeKey: 'notifications' },
            { name: 'Log Aktivitas', href: '/activity-log', icon: <History size={s} />, permission: 'manage_settings', keywords: 'activity audit riwayat' },
            { name: 'Backup', href: '/backup', icon: <HardDrive size={s} />, permission: 'manage_settings', keywords: 'cadangan restore' },
            { name: 'Pengaturan', href: '/settings', icon: <Settings size={s} />, permission: 'manage_settings', keywords: 'settings toko store pajak service struk tampilan tema warna loyalitas' },
        ],
    },
];

export function can(userPermissions: string[], permission?: string): boolean {
    return !permission || userPermissions.includes(permission);
}

/** Navigation filtered to what the user may see; empty sections are dropped. */
export function visibleNavigation(userPermissions: string[]): NavSection[] {
    return navigation
        .map((section) => {
            if (!can(userPermissions, section.permission)) return null;
            const items = section.items.filter((item) => can(userPermissions, item.permission));
            return items.length > 0 ? { ...section, items } : null;
        })
        .filter(Boolean) as NavSection[];
}

/** Is `href` the active route for `url`? Dashboard matches exactly, others by prefix. */
export function isActiveRoute(url: string, href: string): boolean {
    const path = url.split('?')[0];
    if (href === '/dashboard') return path === '/dashboard' || path === '/';
    // the store profile lives at /storesetting but belongs to the Pengaturan section
    if (href === '/settings' && (path === '/storesetting' || path.startsWith('/storesetting/'))) return true;
    return path === href || path.startsWith(`${href}/`);
}
