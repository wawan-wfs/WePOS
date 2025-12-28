import React, { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
    LayoutDashboard,
    ShoppingCart,
    Package,
    Users,
    Settings,
    BarChart3,
    Wallet,
    Tag,
    ClipboardList,
    UserCog,
    CalendarDays,
    Bell,
    Menu,
    X,
    LogOut,
    ChevronDown,
    Store,
    Layers,
    Sun,
    Moon
} from 'lucide-react';
import { cn, Avatar, Dropdown, Button } from '@/Components/ui';
import { useTheme } from '@/hooks/useTheme';
import type { PageProps } from '@/types';

interface NavItem {
    name: string;
    href: string;
    icon: React.ReactNode;
    badge?: number;
    permission?: string; // Required permission to see this item
    children?: NavItem[];
}

interface NavSection {
    title: string;
    items: NavItem[];
    permission?: string; // Required permission to see this section
}

const navigation: NavSection[] = [
    {
        title: 'Main',
        items: [
            { name: 'Dashboard', href: '/dashboard', icon: <LayoutDashboard size={20} /> },
            { name: 'POS / Kasir', href: '/pos', icon: <ShoppingCart size={20} />, permission: 'access_pos' },
            { name: 'Orders', href: '/orders', icon: <ClipboardList size={20} />, permission: 'view_orders' },
            { name: 'Tables', href: '/tables', icon: <Layers size={20} />, permission: 'access_pos' },
            { name: 'Reservations', href: '/reservations', icon: <CalendarDays size={20} />, permission: 'access_pos' },
            { name: 'Kitchen', href: '/kitchen', icon: <Package size={20} />, permission: 'access_pos' },
        ],
    },
    {
        title: 'Catalog',
        items: [
            { name: 'Products', href: '/products', icon: <Package size={20} />, permission: 'view_products' },
            { name: 'Categories', href: '/categories', icon: <Layers size={20} />, permission: 'manage_categories' },
            { name: 'Modifiers', href: '/modifiers', icon: <Tag size={20} />, permission: 'edit_products' },
            { name: 'Discounts', href: '/discounts', icon: <Tag size={20} />, permission: 'apply_discount' },
        ],
    },
    {
        title: 'Inventory',
        permission: 'view_inventory',
        items: [
            { name: 'Stock', href: '/inventory', icon: <Package size={20} />, permission: 'view_inventory' },
            { name: 'Stock Opname', href: '/stock-opname', icon: <ClipboardList size={20} />, permission: 'stock_opname' },
            { name: 'Suppliers', href: '/suppliers', icon: <Users size={20} />, permission: 'manage_inventory' },
            { name: 'Purchase Orders', href: '/purchase-orders', icon: <ClipboardList size={20} />, permission: 'manage_inventory' },
        ],
    },
    {
        title: 'Finance',
        items: [
            { name: 'Customers', href: '/customers', icon: <Users size={20} />, permission: 'view_customers' },
            { name: 'Shifts', href: '/shifts', icon: <CalendarDays size={20} />, permission: 'manage_shifts' },
            { name: 'Expenses', href: '/expenses', icon: <Wallet size={20} />, permission: 'manage_expenses' },
            { name: 'Reports', href: '/reports', icon: <BarChart3 size={20} />, permission: 'view_reports' },
            { name: 'Analytics', href: '/analytics', icon: <BarChart3 size={20} />, permission: 'view_reports' },
        ],
    },
    {
        title: 'Team',
        permission: 'manage_users',
        items: [
            { name: 'Employees', href: '/employees', icon: <Users size={20} />, permission: 'manage_users' },
            { name: 'Roles & Permissions', href: '/roles', icon: <UserCog size={20} />, permission: 'manage_roles' },
        ],
    },
    {
        title: 'Settings',
        items: [
            { name: 'Notifications', href: '/notifications', icon: <Bell size={20} /> },
            { name: 'Activity Log', href: '/activity-log', icon: <ClipboardList size={20} />, permission: 'manage_settings' },
            { name: 'Backup', href: '/backup', icon: <Package size={20} />, permission: 'manage_settings' },
            { name: 'Store Settings', href: '/storesetting', icon: <Store size={20} />, permission: 'manage_store' },
            { name: 'System', href: '/settings', icon: <Settings size={20} />, permission: 'manage_settings' },
        ],
    },
];

// Helper function to check permission
const hasPermission = (userPermissions: string[], requiredPermission?: string): boolean => {
    if (!requiredPermission) return true;
    return userPermissions.includes(requiredPermission);
};

interface SidebarProps {
    isOpen: boolean;
    onClose: () => void;
}

const Sidebar: React.FC<SidebarProps> = ({ isOpen, onClose }) => {
    const { url, props } = usePage<PageProps>();
    const userPermissions = (props as any).auth?.user?.permissions || [];

    const isActive = (href: string) => {
        if (href === '/dashboard') return url === '/dashboard' || url === '/';
        return url.startsWith(href);
    };

    // Filter navigation based on permissions
    const filteredNavigation = navigation
        .map((section) => {
            // Check section-level permission
            if (section.permission && !hasPermission(userPermissions, section.permission)) {
                return null;
            }

            // Filter items based on item-level permission
            const filteredItems = section.items.filter((item) =>
                hasPermission(userPermissions, item.permission)
            );

            // Only return section if it has visible items
            if (filteredItems.length === 0) return null;

            return { ...section, items: filteredItems };
        })
        .filter(Boolean) as NavSection[];

    return (
        <>
            {/* Mobile overlay */}
            {isOpen && (
                <div
                    className="fixed inset-0 bg-overlay z-40 lg:hidden"
                    onClick={onClose}
                />
            )}

            <aside className={cn(
                'sidebar',
                !isOpen && 'translate-x-[-100%] lg:translate-x-0'
            )}>
                {/* Logo */}
                <div className="sidebar-header">
                    <div className="sidebar-logo">W</div>
                    <span className="sidebar-brand">WePOS</span>
                    <button
                        className="lg:hidden ml-auto text-muted hover:text-primary"
                        onClick={onClose}
                    >
                        <X size={24} />
                    </button>
                </div>

                {/* Navigation */}
                <nav className="sidebar-nav">
                    {filteredNavigation.map((section) => (
                        <div key={section.title} className="nav-section">
                            <p className="nav-section-title">{section.title}</p>
                            {section.items.map((item) => (
                                <Link
                                    key={item.name}
                                    href={item.href}
                                    className={cn('nav-item', isActive(item.href) && 'active')}
                                >
                                    <span className="nav-item-icon">{item.icon}</span>
                                    <span>{item.name}</span>
                                    {item.badge && item.badge > 0 && (
                                        <span className="nav-item-badge">{item.badge}</span>
                                    )}
                                </Link>
                            ))}
                        </div>
                    ))}
                </nav>

                {/* Footer */}
                <div className="sidebar-footer">
                    <div className="flex items-center gap-3 p-2 rounded-lg bg-secondary">
                        <div className="w-2 h-2 rounded-full bg-success-500" />
                        <span className="text-sm text-secondary">System Online</span>
                    </div>
                </div>
            </aside>
        </>
    );
};


interface HeaderProps {
    title: string;
    onMenuClick: () => void;
}

const Header: React.FC<HeaderProps> = ({ title, onMenuClick }) => {
    const { auth } = usePage<PageProps>().props;
    const user = auth?.user;
    const { theme, toggleTheme, isDark } = useTheme();

    return (
        <header className="header">
            <div className="flex items-center gap-4">
                <button
                    className="lg:hidden text-secondary hover:text-primary"
                    onClick={onMenuClick}
                >
                    <Menu size={24} />
                </button>
                <h1 className="header-title">{title}</h1>
            </div>

            <div className="header-actions">
                {/* Theme Toggle */}
                <Button
                    variant="ghost"
                    className="btn-icon"
                    onClick={toggleTheme}
                    title={isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode'}
                >
                    {isDark ? <Sun size={20} /> : <Moon size={20} />}
                </Button>

                {/* Notifications */}
                <Link href="/notifications">
                    <Button variant="ghost" className="btn-icon relative">
                        <Bell size={20} />
                        {(usePage<PageProps>().props as any).notifications?.unreadCount > 0 && (
                            <span className="absolute top-1 right-1 w-2 h-2 bg-danger-500 rounded-full" />
                        )}
                    </Button>
                </Link>

                {/* User Menu */}
                <Dropdown
                    trigger={
                        <div className="flex items-center gap-3 cursor-pointer p-2 rounded-lg hover:bg-tertiary transition">
                            <Avatar
                                src={user?.avatar}
                                fallback={user?.name || 'User'}
                                size="sm"
                            />
                            <div className="hidden sm:block">
                                <p className="text-sm font-medium">{user?.name || 'User'}</p>
                                <p className="text-xs text-muted">{user?.roles?.[0]?.name || 'Staff'}</p>
                            </div>
                            <ChevronDown size={16} className="text-muted hidden sm:block" />
                        </div>
                    }
                    items={[
                        {
                            label: 'Profile',
                            onClick: () => { window.location.href = '/settings'; },
                            icon: <Users size={16} />
                        },
                        {
                            label: 'Settings',
                            onClick: () => { window.location.href = '/settings'; },
                            icon: <Settings size={16} />
                        },
                        {
                            label: 'Logout',
                            onClick: () => {
                                // Handle logout
                                window.location.href = '/logout';
                            },
                            icon: <LogOut size={16} />,
                            variant: 'danger',
                            divider: true
                        },
                    ]}
                />
            </div>
        </header>
    );
};

interface AuthenticatedLayoutProps {
    title: string;
    children: React.ReactNode;
    header?: React.ReactNode;
}

export default function AuthenticatedLayout({
    title,
    children,
    header
}: AuthenticatedLayoutProps) {
    const [sidebarOpen, setSidebarOpen] = useState(false);

    return (
        <div className="min-h-screen">
            <Sidebar isOpen={sidebarOpen} onClose={() => setSidebarOpen(false)} />

            <div className="main-content">
                <Header title={title} onMenuClick={() => setSidebarOpen(true)} />

                <main className="page-content">
                    {header && <div className="page-header">{header}</div>}
                    {children}
                </main>
            </div>
        </div>
    );
}
