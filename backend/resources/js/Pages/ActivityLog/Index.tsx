import React, { useMemo } from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody, PageHeader, FilterChips, Pagination, EmptyState, SearchInput, Badge, cn } from '@/Components/ui';
import {
    History,
    ShoppingCart,
    Package,
    Boxes,
    Clock,
    Users,
    UserRound,
    Percent,
    Truck,
    CalendarDays,
    Wallet,
    Settings,
    HardDrive,
    LogIn,
    Activity,
} from 'lucide-react';
import { useFilters } from '@/hooks/useUtility';
import { formatCurrency, formatTime, timeAgo } from '@/lib/format';
import type { PaginatedData } from '@/types';

interface ActivityItem {
    id: number;
    type: string;
    action: string;
    description: string;
    subject_type?: string | null;
    subject_id?: number | null;
    subject_name?: string | null;
    causer_name: string;
    causer_id?: number | null;
    properties: Record<string, unknown>;
    created_at: string;
}

interface ActivityLogProps {
    activities: PaginatedData<ActivityItem>;
    activityTypes: string[];
    typeCounts: Record<string, number>;
    currentFilter: string;
    search: string;
}

const typeMeta: Record<string, { label: string; icon: React.ReactNode; tone: string }> = {
    order: { label: 'Order', icon: <ShoppingCart size={16} />, tone: 'primary' },
    product: { label: 'Produk', icon: <Package size={16} />, tone: 'info' },
    stock: { label: 'Stok', icon: <Boxes size={16} />, tone: 'warning' },
    shift: { label: 'Shift', icon: <Clock size={16} />, tone: 'success' },
    employee: { label: 'Karyawan', icon: <Users size={16} />, tone: 'primary' },
    customer: { label: 'Pelanggan', icon: <UserRound size={16} />, tone: 'info' },
    discount: { label: 'Diskon', icon: <Percent size={16} />, tone: 'success' },
    purchase: { label: 'Pembelian', icon: <Truck size={16} />, tone: 'warning' },
    reservation: { label: 'Reservasi', icon: <CalendarDays size={16} />, tone: 'primary' },
    expense: { label: 'Pengeluaran', icon: <Wallet size={16} />, tone: 'danger' },
    settings: { label: 'Pengaturan', icon: <Settings size={16} />, tone: 'info' },
    backup: { label: 'Backup', icon: <HardDrive size={16} />, tone: 'info' },
    auth: { label: 'Akses', icon: <LogIn size={16} />, tone: 'success' },
};

const fieldLabels: Record<string, string> = {
    name: 'Nama',
    price: 'Harga',
    cost_price: 'Harga pokok',
    total: 'Total',
    amount: 'Jumlah',
    opening_cash: 'Kas awal',
    closing_cash: 'Kas akhir',
    expected_cash: 'Kas seharusnya',
    difference: 'Selisih',
    total_sales: 'Total penjualan',
    points: 'Poin',
    quantity: 'Jumlah',
    is_active: 'Aktif',
    status: 'Status',
    stock_quantity: 'Stok',
};

const moneyFields = new Set(['change', 'price', 'cost_price', 'total', 'amount', 'opening_cash', 'closing_cash', 'expected_cash', 'difference', 'total_sales', 'value', 'min_order', 'max_discount']);

function fmtValue(key: string, value: unknown): string {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'boolean') return value ? 'Ya' : 'Tidak';
    if (moneyFields.has(key) && !Number.isNaN(Number(value))) return formatCurrency(Number(value));
    return String(value);
}

function dayLabel(date: Date): string {
    const today = new Date();
    const y = new Date();
    y.setDate(today.getDate() - 1);
    if (date.toDateString() === today.toDateString()) return 'Hari ini';
    if (date.toDateString() === y.toDateString()) return 'Kemarin';
    return date.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

function Details({ properties }: { properties: Record<string, unknown> }) {
    const changes = properties.changes as Record<string, { old: unknown; new: unknown }> | undefined;
    const rest = Object.entries(properties).filter(([k]) => k !== 'changes');

    if (!changes && rest.length === 0) return null;

    return (
        <div className="log-details">
            {changes &&
                Object.entries(changes).map(([field, diff]) => (
                    <span key={field} className="log-chip">
                        <em>{fieldLabels[field] ?? field}</em>
                        <s>{fmtValue(field, diff.old)}</s>
                        <b>→</b>
                        <strong>{fmtValue(field, diff.new)}</strong>
                    </span>
                ))}
            {rest.map(([key, value]) =>
                value !== null && typeof value !== 'object' ? (
                    <span key={key} className="log-chip">
                        <em>{fieldLabels[key] ?? key.replace(/_/g, ' ')}</em>
                        <strong>{fmtValue(key, value)}</strong>
                    </span>
                ) : null
            )}
        </div>
    );
}

export default function ActivityLogIndex({ activities, activityTypes, typeCounts, currentFilter, search }: ActivityLogProps) {
    const { filters, setFilter } = useFilters('/activity-log', { type: currentFilter, search });

    const grouped = useMemo(() => {
        const map = new Map<string, ActivityItem[]>();
        activities.data.forEach((a) => {
            const label = dayLabel(new Date(a.created_at));
            map.set(label, [...(map.get(label) ?? []), a]);
        });
        return [...map.entries()];
    }, [activities.data]);

    const total = Object.values(typeCounts).reduce((a, b) => a + b, 0);

    return (
        <AuthenticatedLayout
            title="Log Aktivitas"
            header={<PageHeader icon={<History size={24} />} title="Log Aktivitas" subtitle="Jejak audit: siapa melakukan apa dan kapan" />}
        >
            <Head title="Log Aktivitas" />

            <Card className="mb-6">
                <CardBody>
                    <div className="space-y-4">
                        <SearchInput
                            placeholder="Cari aktivitas atau nama objek…"
                            value={filters.search}
                            onChange={(e) => setFilter('search', e.target.value)}
                            onClear={() => setFilter('search', '')}
                        />
                        <FilterChips
                            value={filters.type}
                            onChange={(v) => setFilter('type', v)}
                            options={[
                                { value: '', label: 'Semua', count: total },
                                ...activityTypes
                                    .filter((t) => typeCounts[t])
                                    .map((t) => ({ value: t, label: typeMeta[t]?.label ?? t, count: typeCounts[t] })),
                            ]}
                        />
                    </div>
                </CardBody>
            </Card>

            {activities.data.length === 0 ? (
                <Card>
                    <EmptyState icon={<Activity size={30} />} title="Belum ada aktivitas" description="Aktivitas seperti membuat order, mengubah produk, dan membuka shift akan tercatat di sini." />
                </Card>
            ) : (
                <div className="log-timeline">
                    {grouped.map(([label, items]) => (
                        <section key={label}>
                            <h3 className="log-day">{label}</h3>
                            <ul className="log-list">
                                {items.map((a, i) => {
                                    const meta = typeMeta[a.type] ?? { label: a.type, icon: <Activity size={16} />, tone: 'primary' };
                                    return (
                                        <li key={a.id} className="log-item" style={{ ['--i' as string]: i } as React.CSSProperties}>
                                            <span className={cn('log-icon', `icon-tile-${meta.tone}`)}>{meta.icon}</span>
                                            <div className="log-body">
                                                <div className="log-head">
                                                    <p className="log-desc">{a.description}</p>
                                                    <Badge variant={meta.tone as 'primary'}>{meta.label}</Badge>
                                                </div>
                                                <p className="log-meta">
                                                    <strong>{a.causer_name}</strong> · {formatTime(a.created_at)} · {timeAgo(a.created_at)}
                                                    {a.subject_name && a.subject_type ? ` · ${a.subject_type}: ${a.subject_name}` : ''}
                                                </p>
                                                <Details properties={a.properties} />
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    ))}
                </div>
            )}

            <Pagination links={activities.links} from={activities.from} to={activities.to} total={activities.total} noun="aktivitas" />
        </AuthenticatedLayout>
    );
}
