import React, { useMemo } from 'react';
import { Head, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button, Card, EmptyState, FilterChips, PageHeader, Pagination, cn, useConfirm } from '@/Components/ui';
import { AlertTriangle, Bell, BellOff, CalendarDays, CheckCheck, Clock, CreditCard, Newspaper, Package, ShoppingCart, Trash2, UserRound, X } from 'lucide-react';
import { useFilters } from '@/hooks/useUtility';
import { formatDate, timeAgo } from '@/lib/format';
import type { PaginatedData } from '@/types';

interface Notice {
    id: number;
    type: string;
    title: string;
    message: string;
    read: boolean;
    created_at: string;
    action_url?: string | null;
}

interface NotificationsIndexProps {
    notifications: PaginatedData<Notice>;
    unreadCount: number;
    readCount: number;
    typeCounts: Record<string, number>;
    filters: { type: string; unread: string };
}

const typeMeta: Record<string, { label: string; icon: React.ReactNode; tone: string }> = {
    order: { label: 'Pesanan', icon: <ShoppingCart size={18} />, tone: 'primary' },
    stock: { label: 'Stok', icon: <Package size={18} />, tone: 'warning' },
    reservation: { label: 'Reservasi', icon: <CalendarDays size={18} />, tone: 'info' },
    shift: { label: 'Shift', icon: <Clock size={18} />, tone: 'success' },
    payment: { label: 'Pembayaran', icon: <CreditCard size={18} />, tone: 'primary' },
    customer: { label: 'Pelanggan', icon: <UserRound size={18} />, tone: 'primary' },
    report: { label: 'Laporan', icon: <Newspaper size={18} />, tone: 'success' },
    system: { label: 'Sistem', icon: <AlertTriangle size={18} />, tone: 'danger' },
};
const metaOf = (t: string) => typeMeta[t] ?? { label: t, icon: <Bell size={18} />, tone: 'primary' };

const dayLabel = (iso: string) => {
    const d = new Date(iso);
    const today = new Date();
    const yest = new Date(Date.now() - 86_400_000);
    if (d.toDateString() === today.toDateString()) return 'Hari ini';
    if (d.toDateString() === yest.toDateString()) return 'Kemarin';
    return formatDate(iso, { weekday: 'long', day: 'numeric', month: 'long' });
};

export default function NotificationsIndex({ notifications, unreadCount, readCount, typeCounts, filters: initial }: NotificationsIndexProps) {
    const confirm = useConfirm();
    const { filters, setFilter } = useFilters('/notifications', initial, { debounce: 0, only: ['notifications', 'filters', 'unreadCount', 'typeCounts', 'readCount'] });

    const groups = useMemo(() => {
        const map = new Map<string, Notice[]>();
        notifications.data.forEach((n) => {
            const key = dayLabel(n.created_at);
            map.set(key, [...(map.get(key) ?? []), n]);
        });
        return [...map.entries()];
    }, [notifications.data]);

    const open = (n: Notice) => {
        if (!n.read) router.post(`/notifications/${n.id}/read`, {}, { preserveScroll: true, preserveState: true, only: ['notifications', 'unreadCount', 'counts'], onSuccess: () => n.action_url && router.visit(n.action_url) });
        else if (n.action_url) router.visit(n.action_url);
    };

    const clearRead = async () => {
        const ok = await confirm({ title: 'Bersihkan notifikasi yang sudah dibaca?', message: `${readCount} notifikasi akan dihapus permanen.`, confirmText: 'Ya, bersihkan' });
        if (ok) router.delete('/notifications/read', { preserveScroll: true });
    };

    const total = Object.values(typeCounts).reduce((a, b) => a + b, 0);

    return (
        <AuthenticatedLayout
            title="Notifikasi"
            header={
                <PageHeader
                    icon={<Bell size={24} />}
                    title="Notifikasi"
                    subtitle={unreadCount > 0 ? `${unreadCount} belum dibaca` : 'Semua sudah dibaca'}
                    actions={
                        <>
                            {readCount > 0 && (
                                <Button variant="ghost" leftIcon={<Trash2 size={17} />} onClick={clearRead}>
                                    Bersihkan yang dibaca
                                </Button>
                            )}
                            {unreadCount > 0 && (
                                <Button variant="secondary" leftIcon={<CheckCheck size={17} />} onClick={() => router.post('/notifications/read-all', {}, { preserveScroll: true })}>
                                    Tandai semua dibaca
                                </Button>
                            )}
                        </>
                    }
                />
            }
        >
            <Head title="Notifikasi" />

            <div className="flex items-center justify-between gap-4 flex-wrap mb-6">
                <FilterChips
                    value={filters.type}
                    onChange={(v) => setFilter('type', v)}
                    options={[{ value: '', label: 'Semua', count: total }, ...Object.entries(typeCounts).map(([t, c]) => ({ value: t, label: metaOf(t).label, count: c }))]}
                />
                <FilterChips value={filters.unread} onChange={(v) => setFilter('unread', v)} options={[{ value: '', label: 'Semua status' }, { value: '1', label: 'Belum dibaca', count: unreadCount }]} />
            </div>

            {groups.length === 0 ? (
                <Card>
                    <EmptyState icon={<BellOff size={30} />} title="Tidak ada notifikasi" description={filters.type || filters.unread ? 'Tidak ada yang cocok dengan filter ini.' : 'Peringatan stok, reservasi, dan laporan akan muncul di sini.'} />
                </Card>
            ) : (
                groups.map(([label, items]) => (
                    <section key={label} className="notice-group">
                        <h2>{label}</h2>
                        <div className="notice-list">
                            {items.map((n) => {
                                const meta = metaOf(n.type);
                                return (
                                    <div key={n.id} className={cn('notice', !n.read && 'is-unread', n.action_url && 'is-link')} role={n.action_url ? 'link' : undefined} tabIndex={0} onClick={() => open(n)} onKeyDown={(e) => e.key === 'Enter' && open(n)}>
                                        <span className={`icon-tile icon-tile-${meta.tone}`}>{meta.icon}</span>
                                        <div className="notice-body">
                                            <p>
                                                <strong>{n.title}</strong>
                                                {!n.read && <i aria-label="Belum dibaca" />}
                                            </p>
                                            <span>{n.message}</span>
                                        </div>
                                        <time title={new Date(n.created_at).toLocaleString('id-ID')}>{timeAgo(n.created_at)}</time>
                                        <button
                                            type="button"
                                            className="notice-x"
                                            aria-label="Hapus notifikasi"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                router.delete(`/notifications/${n.id}`, { preserveScroll: true });
                                            }}
                                        >
                                            <X size={15} />
                                        </button>
                                    </div>
                                );
                            })}
                        </div>
                    </section>
                ))
            )}

            <Pagination links={notifications.links} from={notifications.from} to={notifications.to} total={notifications.total} noun="notifikasi" />
        </AuthenticatedLayout>
    );
}
