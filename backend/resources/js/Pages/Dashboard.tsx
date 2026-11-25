import React, { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    StatCard,
    Card,
    CardHeader,
    CardTitle,
    CardBody,
    Badge,
    Button,
    Progress,
    PageHeader,
    Tabs,
    AreaChart,
    BarChart,
    BarRow,
    EmptyState,
    AnimatedNumber,
    Stagger,
    cn,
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
    ChefHat,
    BellRing,
    Hourglass,
    FileBarChart,
    ClipboardCheck,
    Plus,
    Receipt,
} from 'lucide-react';
import { formatCurrency, formatCurrencyCompact, formatTime, greeting, orderStatusMeta, paymentMethodLabel, percentChange, timeAgo } from '@/lib/format';
import { can } from '@/lib/navigation';
import type { PageProps } from '@/types';

interface DashboardProps {
    stats: { revenue_today: number; transactions_today: number; avg_order_value: number; customers_today: number };
    previous: { revenue: number; transactions: number; avg_order_value: number; customers: number };
    weekly: Array<{ date: string; label: string; revenue: number; orders: number }>;
    hourly: Array<{ hour: string; revenue: number; orders: number }>;
    live: {
        kitchen_queue: number;
        ready_orders: number;
        unpaid_orders: number;
        unread_notifications: number;
        low_stock: number;
        shift: { id: number; opened_at: string; opening_cash: number; sales: number; orders: number } | null;
    };
    recent_orders: Array<{
        id: number;
        order_number: string;
        customer_name: string;
        total: number;
        status: string;
        payment_status: string;
        order_type: string;
        created_at: string;
    }>;
    payments_today: Array<{ method: string; total: number; count: number }>;
    top_products: Array<{ id: number; name: string; sold: number; revenue: number }>;
    low_stock_alerts: Array<{ id: number; name: string; stock: number; threshold: number; unit?: string }>;
}

const payColors = ['#10b981', '#6366f1', '#f59e0b', '#ec4899', '#3b82f6'];

function delta(current: number, previous: number) {
    const pct = percentChange(current, previous);
    if (pct === null) return null;
    if (Math.abs(pct) < 0.05) return { value: 0, type: 'flat' as const, suffix: 'vs kemarin' };
    return { value: pct, type: pct > 0 ? ('up' as const) : ('down' as const), suffix: 'vs kemarin' };
}

export default function Dashboard({ stats, previous, weekly, hourly, live, payments_today, recent_orders, top_products, low_stock_alerts }: DashboardProps) {
    const { props } = usePage<PageProps>();
    const user = props.auth.user;
    const permissions = user?.permissions ?? [];
    const firstName = (user?.name ?? '').split(' ')[0] || 'Tim';
    const [chartTab, setChartTab] = useState('week');

    const weekSeries = weekly.map((d) => d.revenue);
    const orderSeries = weekly.map((d) => d.orders);
    const weekTotal = weekSeries.reduce((a, b) => a + b, 0);
    const maxSold = Math.max(0, ...top_products.map((p) => p.sold));

    const today = new Date();

    return (
        <AuthenticatedLayout
            title="Dashboard"
            header={
                <PageHeader
                    title={
                        <>
                            {greeting()}, <span className="text-gradient">{firstName}</span>
                        </>
                    }
                    subtitle={`Ringkasan bisnis hari ini — ${today.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}`}
                    actions={
                        <>
                            <Link href="/operations"><Button leftIcon={<ClipboardCheck size={18}/>}>Workspace</Button></Link>
                            {live.shift ? (
                                <Link href="/shifts" className="shift-pill is-open" title="Shift aktif">
                                    <span className="status-dot live" />
                                    Shift aktif · {timeAgo(live.shift.opened_at).replace(' lalu', '')}
                                </Link>
                            ) : can(permissions, 'access_pos') ? (
                                <Link href="/pos" className="shift-pill is-closed" title="Belum ada shift">
                                    <span className="status-dot" />
                                    Belum buka shift
                                </Link>
                            ) : null}
                            {can(permissions, 'access_pos') && (
                                <Link href="/pos">
                                    <Button leftIcon={<ShoppingCart size={18} />}>Buka POS</Button>
                                </Link>
                            )}
                        </>
                    }
                />
            }
        >
            <Head title="Dashboard" />
            <section className="border rounded-2xl p-5 mb-6" style={{background:'var(--bg-secondary)',borderColor:'var(--border-primary)'}}>
                <div className="flex flex-wrap justify-between items-start gap-3"><div><h2 className="text-lg font-semibold">Kendali operasional hari ini</h2><p className="text-sm text-muted">Pilih pekerjaan berdasarkan data terakhir saat halaman dimuat, bukan status perangkat real-time.</p></div><Link href="/operations" className="text-sm underline">Workspace</Link></div>
                <div className="grid sm:grid-cols-2 xl:grid-cols-4 gap-3 mt-4">
                    {[
                        {title:'Order belum dibayar',value:live.unpaid_orders,href:'/orders',permission:'view_orders'},
                        {title:'Antrean dapur',value:live.kitchen_queue,href:'/kitchen',permission:'access_pos'},
                        {title:'Stok rendah',value:live.low_stock,href:'/warehouse-control',permission:'view_inventory'},
                        {title:'Notifikasi',value:live.unread_notifications,href:'/notifications',permission:undefined},
                    ].filter(item=>can(permissions,item.permission)).map(item=><Link href={item.href} key={item.href} className="block border rounded-xl p-4">
                        <p className="text-sm text-muted">{item.title}</p><div className="flex justify-between items-center mt-2"><strong className="text-2xl tabular-nums">{item.value}</strong><ArrowRight size={18}/></div>
                    </Link>)}
                </div>
            </section>

            {/* KPI row */}
            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard
                    label="Pendapatan Hari Ini"
                    count={stats.revenue_today}
                    format={formatCurrency}
                    change={delta(stats.revenue_today, previous.revenue)}
                    icon={<DollarSign size={24} />}
                    iconColor="success"
                    sparkline={weekSeries}
                />
                <StatCard
                    label="Total Transaksi"
                    count={stats.transactions_today}
                    change={delta(stats.transactions_today, previous.transactions)}
                    icon={<ShoppingCart size={24} />}
                    iconColor="primary"
                    sparkline={orderSeries}
                />
                <StatCard
                    label="Rata-rata Pesanan"
                    count={stats.avg_order_value}
                    format={formatCurrency}
                    change={delta(stats.avg_order_value, previous.avg_order_value)}
                    icon={<TrendingUp size={24} />}
                    iconColor="warning"
                />
                <StatCard
                    label="Pelanggan Hari Ini"
                    count={stats.customers_today}
                    change={delta(stats.customers_today, previous.customers)}
                    icon={<Users size={24} />}
                    iconColor="danger"
                />
            </Stagger>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                {/* Revenue chart */}
                <Card className="lg:col-span-2 anim-fade-up" style={{ animationDelay: '120ms' }}>
                    <CardHeader>
                        <div>
                            <CardTitle>Pendapatan</CardTitle>
                            <p className="text-xs text-muted" style={{ marginTop: 2 }}>
                                {chartTab === 'week' ? (
                                    <>
                                        7 hari terakhir · total <strong style={{ color: 'var(--text-primary)' }}>{formatCurrency(weekTotal)}</strong>
                                    </>
                                ) : (
                                    'Penjualan hari ini per jam'
                                )}
                            </p>
                        </div>
                        <Tabs
                            variant="pill"
                            value={chartTab}
                            onChange={setChartTab}
                            tabs={[
                                { id: 'week', label: '7 Hari' },
                                { id: 'hour', label: 'Hari Ini' },
                            ]}
                        />
                    </CardHeader>
                    <CardBody>
                        {chartTab === 'week' ? (
                            <AreaChart
                                key="week"
                                height={260}
                                data={weekly.map((d) => ({ label: d.label, value: d.revenue, sub: `${d.orders} transaksi` }))}
                                formatValue={formatCurrency}
                                formatTick={formatCurrencyCompact}
                            />
                        ) : (
                            <BarChart
                                key="hour"
                                height={260}
                                highlightMax
                                data={hourly.map((h) => ({ label: h.hour, value: h.revenue, sub: `${h.orders} transaksi` }))}
                                formatValue={formatCurrency}
                            />
                        )}
                    </CardBody>
                </Card>

                {/* Live operations */}
                <Card className="anim-fade-up" style={{ animationDelay: '180ms' }}>
                    <CardHeader>
                        <CardTitle>Operasional Langsung</CardTitle>
                        <span className="live-chip">
                            <span className="status-dot live" /> Live
                        </span>
                    </CardHeader>
                    <CardBody>
                        <div className="ops-grid">
                            <OpsTile href="/kitchen" icon={<ChefHat size={20} />} tone="warning" value={live.kitchen_queue} label="Antrian dapur" disabled={!can(permissions, 'access_pos')} />
                            <OpsTile href="/kitchen" icon={<BellRing size={20} />} tone="success" value={live.ready_orders} label="Siap diantar" disabled={!can(permissions, 'access_pos')} />
                            <OpsTile href="/pos" icon={<Hourglass size={20} />} tone="info" value={live.unpaid_orders} label="Belum dibayar" disabled={!can(permissions, 'access_pos')} />
                            <OpsTile href="/inventory" icon={<AlertTriangle size={20} />} tone="danger" value={live.low_stock} label="Stok menipis" disabled={!can(permissions, 'view_inventory')} />
                        </div>

                        <div className="pay-mix">
                            <p className="pay-mix-title">Metode pembayaran hari ini</p>
                            {payments_today.length === 0 ? (
                                <p className="text-xs text-muted">Belum ada pembayaran.</p>
                            ) : (
                                <>
                                    <div className="pay-mix-bar">
                                        {payments_today.map((p, i) => (
                                            <span
                                                key={p.method}
                                                className="pay-mix-seg"
                                                style={{ flexGrow: p.total, background: payColors[i % payColors.length], animationDelay: `${i * 90}ms` }}
                                                title={`${paymentMethodLabel[p.method] ?? p.method}: ${formatCurrency(p.total)}`}
                                            />
                                        ))}
                                    </div>
                                    <div className="pay-mix-legend">
                                        {payments_today.map((p, i) => (
                                            <span key={p.method}>
                                                <i style={{ background: payColors[i % payColors.length] }} />
                                                {paymentMethodLabel[p.method] ?? p.method}
                                                <strong>{formatCurrencyCompact(p.total)}</strong>
                                            </span>
                                        ))}
                                    </div>
                                </>
                            )}
                        </div>

                        {live.shift && (
                            <div className="shift-summary">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs text-muted flex items-center gap-2">
                                        <Clock size={14} /> Shift #{live.shift.id} sejak {formatTime(live.shift.opened_at)}
                                    </span>
                                    <Badge variant="success" dot>
                                        Aktif
                                    </Badge>
                                </div>
                                <div className="flex items-end justify-between" style={{ marginTop: 10 }}>
                                    <div>
                                        <p className="text-xs text-muted">Penjualan shift</p>
                                        <p className="font-bold" style={{ fontSize: '1.35rem', color: 'var(--text-primary)' }}>
                                            <AnimatedNumber value={live.shift.sales} format={formatCurrency} />
                                        </p>
                                    </div>
                                    <p className="text-xs text-muted">{live.shift.orders} transaksi</p>
                                </div>
                            </div>
                        )}
                    </CardBody>
                </Card>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                {/* Recent orders */}
                <Card className="lg:col-span-2 anim-fade-up" style={{ animationDelay: '220ms' }}>
                    <CardHeader>
                        <CardTitle>Pesanan Terbaru</CardTitle>
                        {can(permissions, 'view_orders') && (
                            <Link href="/orders">
                                <Button variant="ghost" size="sm" rightIcon={<ArrowRight size={16} />}>
                                    Lihat Semua
                                </Button>
                            </Link>
                        )}
                    </CardHeader>
                    <CardBody>
                        {recent_orders.length === 0 ? (
                            <EmptyState icon={<Receipt size={30} />} title="Belum ada pesanan" description="Pesanan yang masuk dari POS akan muncul di sini." />
                        ) : (
                            <Stagger variant="left" className="recent-orders">
                                {recent_orders.map((order) => {
                                    const meta = orderStatusMeta[order.status] ?? { label: order.status, variant: 'neutral' as const };
                                    const href = can(permissions, 'view_orders') ? `/orders/${order.id}` : '#';
                                    return (
                                        <Link key={order.id} href={href} className="recent-order">
                                            <div className="recent-order-icon">
                                                <Receipt size={18} />
                                            </div>
                                            <div style={{ minWidth: 0, flex: 1 }}>
                                                <p className="recent-order-number">{order.order_number}</p>
                                                <p className="recent-order-customer">{order.customer_name}</p>
                                            </div>
                                            <div className="recent-order-right">
                                                <p className="recent-order-total">{formatCurrency(order.total)}</p>
                                                <div className="flex items-center gap-2" style={{ justifyContent: 'flex-end' }}>
                                                    <span className="text-xs text-muted">{timeAgo(order.created_at)}</span>
                                                    <Badge variant={meta.variant}>{meta.label}</Badge>
                                                </div>
                                            </div>
                                        </Link>
                                    );
                                })}
                            </Stagger>
                        )}
                    </CardBody>
                </Card>

                <div className="space-y-6">
                    {/* Low stock */}
                    <Card className="anim-fade-up" style={{ animationDelay: '260ms' }}>
                        <CardHeader>
                            <div className="flex items-center gap-2">
                                <AlertTriangle size={18} className="text-warning-500" />
                                <CardTitle>Stok Menipis</CardTitle>
                            </div>
                            <Badge variant={low_stock_alerts.length ? 'warning' : 'success'}>{live.low_stock}</Badge>
                        </CardHeader>
                        <CardBody>
                            {low_stock_alerts.length === 0 ? (
                                <p className="text-sm text-muted text-center" style={{ padding: '12px 0' }}>
                                    Semua stok aman 🎉
                                </p>
                            ) : (
                                <div className="space-y-4">
                                    {low_stock_alerts.map((item) => (
                                        <div key={item.id}>
                                            <div className="flex justify-between" style={{ marginBottom: 6 }}>
                                                <span className="text-sm font-medium" style={{ color: 'var(--text-primary)' }}>
                                                    {item.name}
                                                </span>
                                                <span className={cn('text-sm font-semibold', item.stock <= 0 ? 'text-danger-500' : 'text-warning-500')}>
                                                    {item.stock <= 0 ? 'Habis' : `${item.stock} ${item.unit ?? ''} tersisa`}
                                                </span>
                                            </div>
                                            <Progress value={item.stock} max={Math.max(item.threshold * 2, 1)} variant={item.stock <= 0 ? 'danger' : 'warning'} />
                                        </div>
                                    ))}
                                </div>
                            )}
                            {can(permissions, 'view_inventory') && (
                                <Link href="/inventory">
                                    <Button variant="secondary" className="w-full mt-4" size="sm">
                                        Kelola Stok
                                    </Button>
                                </Link>
                            )}
                        </CardBody>
                    </Card>

                    {/* Top products */}
                    <Card className="anim-fade-up" style={{ animationDelay: '300ms' }}>
                        <CardHeader>
                            <div>
                                <CardTitle>Produk Terlaris</CardTitle>
                                <p className="text-xs text-muted" style={{ marginTop: 2 }}>
                                    30 hari terakhir
                                </p>
                            </div>
                        </CardHeader>
                        <CardBody>
                            {top_products.length === 0 ? (
                                <p className="text-sm text-muted text-center" style={{ padding: '12px 0' }}>
                                    Belum ada penjualan.
                                </p>
                            ) : (
                                <div className="space-y-4">
                                    {top_products.map((product, index) => (
                                        <BarRow
                                            key={product.id}
                                            index={index}
                                            label={
                                                <span className="flex items-center gap-2">
                                                    <span className="rank-chip">{index + 1}</span>
                                                    {product.name}
                                                </span>
                                            }
                                            value={product.sold}
                                            max={maxSold}
                                            right={`${product.sold}×`}
                                            sub={formatCurrency(product.revenue)}
                                            color={index === 0 ? 'linear-gradient(90deg,#6366f1,#a855f7)' : undefined}
                                        />
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>
                </div>
            </div>

            {/* Quick actions */}
            <h3 className="text-lg font-semibold mb-4">Aksi Cepat</h3>
            <Stagger variant="scale" className="grid grid-cols-2 md:grid-cols-4 gap-4">
                {can(permissions, 'access_pos') && <QuickAction icon={<ShoppingCart size={24} />} title="Buka POS" description="Mulai transaksi baru" tone="primary" href="/pos" />}
                {can(permissions, 'create_products') && <QuickAction icon={<Plus size={24} />} title="Tambah Produk" description="Buat produk baru" tone="success" href="/products/create" />}
                {can(permissions, 'view_reports') && <QuickAction icon={<FileBarChart size={24} />} title="Laporan" description="Lihat laporan penjualan" tone="warning" href="/reports" />}
                {can(permissions, 'stock_opname') && <QuickAction icon={<ClipboardCheck size={24} />} title="Stock Opname" description="Cek stok barang" tone="danger" href="/stock-opname" />}
                {!can(permissions, 'access_pos') && <QuickAction icon={<Package size={24} />} title="Produk" description="Lihat daftar produk" tone="primary" href="/products" />}
            </Stagger>
        </AuthenticatedLayout>
    );
}

function OpsTile({
    href,
    icon,
    tone,
    value,
    label,
    disabled,
}: {
    href: string;
    icon: React.ReactNode;
    tone: 'primary' | 'success' | 'warning' | 'danger' | 'info';
    value: number;
    label: string;
    disabled?: boolean;
}) {
    const content = (
        <>
            <div className={cn('icon-tile', `icon-tile-${tone}`)} style={{ width: 38, height: 38 }}>
                {icon}
            </div>
            <div>
                <p className="ops-tile-value">
                    <AnimatedNumber value={value} duration={700} />
                </p>
                <p className="ops-tile-label">{label}</p>
            </div>
        </>
    );
    return disabled ? (
        <div className="ops-tile is-disabled">{content}</div>
    ) : (
        <Link href={href} className="ops-tile">
            {content}
        </Link>
    );
}

function QuickAction({
    icon,
    title,
    description,
    tone,
    href,
    style,
}: {
    icon: React.ReactNode;
    title: string;
    description: string;
    tone: 'primary' | 'success' | 'warning' | 'danger';
    href: string;
    style?: React.CSSProperties;
}) {
    return (
        <Link href={href} className={cn('quick-action', `quick-action-${tone}`)} style={style}>
            <div className="quick-action-icon">{icon}</div>
            <h4 className="quick-action-title">{title}</h4>
            <p className="quick-action-desc">{description}</p>
            <ArrowRight size={16} className="quick-action-arrow" />
        </Link>
    );
}
