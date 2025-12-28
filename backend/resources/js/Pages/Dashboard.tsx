import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    StatCard,
    Card,
    CardHeader,
    CardTitle,
    CardBody,
    Badge,
    Button,
    Progress
} from '@/Components/ui';
import {
    DollarSign,
    ShoppingCart,
    Users,
    TrendingUp,
    Package,
    AlertTriangle,
    ArrowRight,
    Clock,
    CheckCircle2
} from 'lucide-react';

interface DashboardProps {
    stats?: {
        revenue_today: number;
        transactions_today: number;
        avg_order_value: number;
        customers_today: number;
    };
    recent_orders?: Array<{
        id: number;
        order_number: string;
        customer_name: string;
        total: number;
        status: string;
        created_at: string;
    }>;
    top_products?: Array<{
        id: number;
        name: string;
        sold: number;
        revenue: number;
    }>;
    low_stock_alerts?: Array<{
        id: number;
        name: string;
        stock: number;
        threshold: number;
    }>;
}

// Helper function to format currency
const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(amount);
};

// Helper function to format time
const formatTime = (dateString: string) => {
    const date = new Date(dateString);
    return date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};

export default function Dashboard({
    stats = {
        revenue_today: 2450000,
        transactions_today: 47,
        avg_order_value: 52128,
        customers_today: 35
    },
    recent_orders = [
        { id: 1, order_number: 'ORD-001', customer_name: 'John Doe', total: 125000, status: 'completed', created_at: new Date().toISOString() },
        { id: 2, order_number: 'ORD-002', customer_name: 'Jane Smith', total: 85000, status: 'processing', created_at: new Date().toISOString() },
        { id: 3, order_number: 'ORD-003', customer_name: 'Bob Wilson', total: 210000, status: 'pending', created_at: new Date().toISOString() },
        { id: 4, order_number: 'ORD-004', customer_name: 'Alice Brown', total: 55000, status: 'completed', created_at: new Date().toISOString() },
        { id: 5, order_number: 'ORD-005', customer_name: 'Charlie Davis', total: 175000, status: 'ready', created_at: new Date().toISOString() },
    ],
    top_products = [
        { id: 1, name: 'Nasi Goreng Special', sold: 45, revenue: 675000 },
        { id: 2, name: 'Es Teh Manis', sold: 82, revenue: 410000 },
        { id: 3, name: 'Ayam Geprek', sold: 38, revenue: 570000 },
        { id: 4, name: 'Mie Goreng', sold: 29, revenue: 377000 },
        { id: 5, name: 'Kopi Susu', sold: 56, revenue: 336000 },
    ],
    low_stock_alerts = [
        { id: 1, name: 'Beras Premium', stock: 5, threshold: 10 },
        { id: 2, name: 'Minyak Goreng', stock: 3, threshold: 5 },
        { id: 3, name: 'Gula Pasir', stock: 2, threshold: 5 },
    ]
}: DashboardProps) {
    const statusColors: Record<string, 'success' | 'warning' | 'info' | 'danger' | 'neutral'> = {
        completed: 'success',
        processing: 'info',
        ready: 'success',
        pending: 'warning',
        cancelled: 'danger',
    };

    const statusLabels: Record<string, string> = {
        completed: 'Selesai',
        processing: 'Diproses',
        ready: 'Siap',
        pending: 'Pending',
        cancelled: 'Batal',
    };

    return (
        <AuthenticatedLayout
            title="Dashboard"
            header={
                <div className="flex justify-between items-start">
                    <div>
                        <h1 className="page-title">Dashboard</h1>
                        <p className="page-subtitle">
                            Overview bisnis Anda hari ini, {new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                        </p>
                    </div>
                    <Link href="/pos">
                        <Button leftIcon={<ShoppingCart size={18} />}>
                            Buka POS
                        </Button>
                    </Link>
                </div>
            }
        >
            <Head title="Dashboard" />

            {/* Stats Grid */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <StatCard
                    label="Pendapatan Hari Ini"
                    value={formatCurrency(stats.revenue_today)}
                    change={{ value: 12.5, type: 'up' }}
                    icon={<DollarSign size={24} />}
                    iconColor="success"
                />
                <StatCard
                    label="Total Transaksi"
                    value={stats.transactions_today.toString()}
                    change={{ value: 8.2, type: 'up' }}
                    icon={<ShoppingCart size={24} />}
                    iconColor="primary"
                />
                <StatCard
                    label="Rata-rata Pesanan"
                    value={formatCurrency(stats.avg_order_value)}
                    change={{ value: 3.1, type: 'up' }}
                    icon={<TrendingUp size={24} />}
                    iconColor="warning"
                />
                <StatCard
                    label="Pelanggan Hari Ini"
                    value={stats.customers_today.toString()}
                    change={{ value: 5.4, type: 'down' }}
                    icon={<Users size={24} />}
                    iconColor="danger"
                />
            </div>

            {/* Main Content Grid */}
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Recent Orders */}
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>Pesanan Terbaru</CardTitle>
                        <Link href="/orders">
                            <Button variant="ghost" size="sm" rightIcon={<ArrowRight size={16} />}>
                                Lihat Semua
                            </Button>
                        </Link>
                    </CardHeader>
                    <CardBody>
                        <div className="space-y-3">
                            {recent_orders.map((order) => (
                                <Link
                                    key={order.id}
                                    href={`/orders/${order.id}`}
                                    className="flex items-center justify-between p-4 bg-secondary rounded-xl hover:bg-tertiary transition cursor-pointer block"
                                >
                                    <div className="flex items-center gap-4">
                                        <div className="w-10 h-10 bg-primary-500/20 rounded-lg flex items-center justify-center">
                                            <ShoppingCart size={18} className="text-primary-400" />
                                        </div>
                                        <div>
                                            <p className="font-medium">{order.order_number}</p>
                                            <p className="text-sm text-muted">{order.customer_name}</p>
                                        </div>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-semibold">{formatCurrency(order.total)}</p>
                                        <div className="flex items-center gap-2 mt-1">
                                            <Clock size={12} className="text-muted" />
                                            <span className="text-xs text-muted">{formatTime(order.created_at)}</span>
                                            <Badge variant={statusColors[order.status]}>
                                                {statusLabels[order.status]}
                                            </Badge>
                                        </div>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    </CardBody>
                </Card>

                {/* Right Column */}
                <div className="space-y-6">
                    {/* Low Stock Alerts */}
                    {low_stock_alerts.length > 0 && (
                        <Card>
                            <CardHeader>
                                <div className="flex items-center gap-2">
                                    <AlertTriangle size={18} className="text-warning-500" />
                                    <CardTitle>Stok Menipis</CardTitle>
                                </div>
                                <Badge variant="warning">{low_stock_alerts.length}</Badge>
                            </CardHeader>
                            <CardBody>
                                <div className="space-y-4">
                                    {low_stock_alerts.map((item) => (
                                        <div key={item.id}>
                                            <div className="flex justify-between mb-2">
                                                <span className="text-sm font-medium">{item.name}</span>
                                                <span className="text-sm text-danger-500 font-semibold">
                                                    {item.stock} tersisa
                                                </span>
                                            </div>
                                            <Progress
                                                value={item.stock}
                                                max={item.threshold * 2}
                                            />
                                        </div>
                                    ))}
                                </div>
                                <Link href="/inventory">
                                    <Button variant="secondary" className="w-full mt-4" size="sm">
                                        Kelola Stok
                                    </Button>
                                </Link>
                            </CardBody>
                        </Card>
                    )}

                    {/* Top Products */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Produk Terlaris</CardTitle>
                            <Link href="/products">
                                <Button variant="ghost" size="sm">
                                    <ArrowRight size={16} />
                                </Button>
                            </Link>
                        </CardHeader>
                        <CardBody>
                            <div className="space-y-4">
                                {top_products.slice(0, 5).map((product, index) => (
                                    <div key={product.id} className="flex items-center gap-3">
                                        <div className="w-8 h-8 rounded-lg bg-gradient-to-br from-primary-500/20 to-secondary-500/20 flex items-center justify-center text-sm font-bold text-primary-400">
                                            {index + 1}
                                        </div>
                                        <div className="flex-1 min-w-0">
                                            <p className="text-sm font-medium truncate">{product.name}</p>
                                            <p className="text-xs text-muted">{product.sold} terjual</p>
                                        </div>
                                        <p className="text-sm font-semibold text-success-500">
                                            {formatCurrency(product.revenue)}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </CardBody>
                    </Card>
                </div>
            </div>

            {/* Quick Actions */}
            <div className="mt-8">
                <h3 className="text-lg font-semibold mb-4">Aksi Cepat</h3>
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <QuickActionCard
                        icon={<ShoppingCart size={24} />}
                        title="Buka POS"
                        description="Mulai transaksi baru"
                        color="primary"
                        href="/pos"
                    />
                    <QuickActionCard
                        icon={<Package size={24} />}
                        title="Tambah Produk"
                        description="Buat produk baru"
                        color="success"
                        href="/products/create"
                    />
                    <QuickActionCard
                        icon={<Users size={24} />}
                        title="Laporan"
                        description="Lihat laporan penjualan"
                        color="warning"
                        href="/reports"
                    />
                    <QuickActionCard
                        icon={<CheckCircle2 size={24} />}
                        title="Stock Opname"
                        description="Cek stok barang"
                        color="danger"
                        href="/stock-opname"
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

interface QuickActionCardProps {
    icon: React.ReactNode;
    title: string;
    description: string;
    color: 'primary' | 'success' | 'warning' | 'danger';
    href: string;
}

function QuickActionCard({ icon, title, description, color, href }: QuickActionCardProps) {
    const colorStyles: Record<string, { bg: string; iconColor: string; hoverBg: string; titleColor: string; descColor: string }> = {
        primary: {
            bg: 'rgba(99, 102, 241, 0.12)',
            iconColor: '#6366f1',
            hoverBg: 'rgba(99, 102, 241, 0.2)',
            titleColor: '#4338ca',
            descColor: '#6366f1'
        },
        success: {
            bg: 'rgba(16, 185, 129, 0.12)',
            iconColor: '#10b981',
            hoverBg: 'rgba(16, 185, 129, 0.2)',
            titleColor: '#047857',
            descColor: '#10b981'
        },
        warning: {
            bg: 'rgba(245, 158, 11, 0.12)',
            iconColor: '#f59e0b',
            hoverBg: 'rgba(245, 158, 11, 0.2)',
            titleColor: '#b45309',
            descColor: '#d97706'
        },
        danger: {
            bg: 'rgba(239, 68, 68, 0.12)',
            iconColor: '#ef4444',
            hoverBg: 'rgba(239, 68, 68, 0.2)',
            titleColor: '#b91c1c',
            descColor: '#ef4444'
        },
    };

    const style = colorStyles[color];

    return (
        <Link
            href={href}
            style={{
                display: 'block',
                padding: '1.25rem',
                borderRadius: '12px',
                background: style.bg,
                border: `1px solid ${style.iconColor}30`,
                cursor: 'pointer',
                transition: 'all 0.2s ease',
            }}
            className="hover:scale-[1.02] hover:shadow-lg quick-action-card"
            onMouseEnter={(e) => {
                e.currentTarget.style.background = style.hoverBg;
            }}
            onMouseLeave={(e) => {
                e.currentTarget.style.background = style.bg;
            }}
        >
            <div style={{ marginBottom: '0.75rem', color: style.iconColor }}>{icon}</div>
            <h4 style={{ fontWeight: '600', marginBottom: '0.25rem', color: style.titleColor }}>{title}</h4>
            <p style={{ fontSize: '0.75rem', color: style.descColor, opacity: 0.8 }}>{description}</p>
        </Link>
    );
}

