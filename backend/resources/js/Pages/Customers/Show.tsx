import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, BarChart, Button, Card, CardBody, CardHeader, CardTitle, EmptyState, Input, Modal, PageHeader, Stagger, StatCard, Table, useConfirm } from '@/Components/ui';
import { ArrowLeft, Cake, CalendarDays, CircleDollarSign, Gift, Heart, Mail, MapPin, Minus, Phone, Plus, Receipt, Repeat, ShoppingCart, Star, Trash2 } from 'lucide-react';
import { TierBadge, tierMeta, tierOf } from '@/Components/TierBadge';
import { formatCurrency, formatDate, formatNumber, orderStatusMeta, paymentStatusMeta, timeAgo } from '@/lib/format';
import type { Customer } from '@/types';

interface RecentOrder {
    id: number;
    order_number: string;
    total: number;
    status: string;
    payment_status: string;
    items_count: number;
    created_at: string;
}

interface CustomerShowProps {
    customer: Customer;
    recentOrders: RecentOrder[];
    purchaseStats: {
        avg_order: number;
        last_visit: string | null;
        first_visit: string | null;
        favorite_items: Array<{ name: string; qty: number }>;
    };
    monthlySpend: Array<{ label: string; value: number; sub: string }>;
    pointsLog: Array<{ id: number; action: 'points_added' | 'points_redeemed'; points: number; reason: string | null; created_at: string }>;
    pointsPerRupiah: number;
}

export default function CustomerShow({ customer, recentOrders, purchaseStats, monthlySpend, pointsLog, pointsPerRupiah }: CustomerShowProps) {
    const confirm = useConfirm();
    const [pointsOpen, setPointsOpen] = useState(false);
    const [action, setAction] = useState<'add' | 'redeem'>('add');
    const form = useForm({ points: '', reason: '' });

    const tier = tierOf(customer.loyalty_points);
    const meta = tierMeta[tier];
    const progress = meta.nextMin ? Math.min(100, ((customer.loyalty_points - meta.min) / (meta.nextMin - meta.min)) * 100) : 100;
    const maxFav = Math.max(1, ...purchaseStats.favorite_items.map((f) => f.qty));
    const hasSpend = monthlySpend.some((m) => m.value > 0);

    const openPoints = (a: 'add' | 'redeem') => {
        setAction(a);
        form.reset();
        form.clearErrors();
        setPointsOpen(true);
    };

    const submitPoints = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(`/customers/${customer.id}/${action === 'add' ? 'add-points' : 'redeem-points'}`, {
            preserveScroll: true,
            onSuccess: () => {
                setPointsOpen(false);
                form.reset();
            },
        });
    };

    const remove = async () => {
        const ok = await confirm({ title: `Hapus ${customer.name}?`, message: 'Data pelanggan dan poinnya akan dihapus. Riwayat order tetap tersimpan.', confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/customers/${customer.id}`);
    };

    const orderColumns = [
        {
            key: 'order',
            header: 'Order',
            render: (o: RecentOrder) => (
                <div>
                    <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                        {o.order_number}
                    </p>
                    <p className="text-xs text-muted">
                        {o.items_count} item • {timeAgo(o.created_at)}
                    </p>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (o: RecentOrder) => {
                const s = orderStatusMeta[o.status] ?? { label: o.status, variant: 'neutral' as const };
                const p = paymentStatusMeta[o.payment_status] ?? { label: o.payment_status, variant: 'neutral' as const };
                return (
                    <div className="flex flex-wrap gap-1">
                        <Badge variant={s.variant} dot>
                            {s.label}
                        </Badge>
                        <Badge variant={p.variant}>{p.label}</Badge>
                    </div>
                );
            },
        },
        {
            key: 'total',
            header: 'Total',
            className: 'text-right',
            render: (o: RecentOrder) => <span className="font-bold tabular-nums">{formatCurrency(o.total)}</span>,
        },
    ];

    const contacts = [
        { icon: <Phone size={17} />, tone: 'primary', label: 'Telepon', value: customer.phone, href: customer.phone ? `tel:${customer.phone}` : undefined },
        { icon: <Mail size={17} />, tone: 'success', label: 'Email', value: customer.email, href: customer.email ? `mailto:${customer.email}` : undefined },
        { icon: <MapPin size={17} />, tone: 'warning', label: 'Alamat', value: customer.address },
        { icon: <Cake size={17} />, tone: 'primary', label: 'Ulang tahun', value: customer.birthday ? formatDate(customer.birthday, { day: 'numeric', month: 'long' }) : null },
    ].filter((c) => c.value);

    return (
        <AuthenticatedLayout
            title={customer.name}
            header={
                <PageHeader
                    breadcrumbs={[{ label: 'Pelanggan', href: '/customers' }, { label: customer.name }]}
                    icon={<span style={{ fontSize: '1.35rem', fontWeight: 600 }}>{customer.name.charAt(0).toUpperCase()}</span>}
                    title={customer.name}
                    subtitle={`Member sejak ${formatDate(customer.created_at, { day: 'numeric', month: 'long', year: 'numeric' })}`}
                    actions={
                        <>
                            <TierBadge tier={tier} size="md" />
                            <Link href="/customers">
                                <Button variant="secondary" leftIcon={<ArrowLeft size={18} />}>
                                    Kembali
                                </Button>
                            </Link>
                            <Button variant="ghost" className="btn-icon" aria-label="Hapus pelanggan" onClick={remove}>
                                <Trash2 size={18} style={{ color: 'var(--color-danger-500)' }} />
                            </Button>
                        </>
                    }
                />
            }
        >
            <Head title={customer.name} />

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div className="lg:col-span-2 space-y-6">
                    <div className="loyalty-card anim-fade-up">
                        <div className="loyalty-top">
                            <div>
                                <p className="loyalty-label">Poin loyalitas</p>
                                <p className="loyalty-points">
                                    <Star size={34} />
                                    {formatNumber(customer.loyalty_points)}
                                </p>
                                <p className="loyalty-label" style={{ marginTop: 8 }}>
                                    1 poin untuk setiap {formatCurrency(pointsPerRupiah)}
                                </p>
                            </div>
                            <div className="loyalty-actions">
                                <button type="button" onClick={() => openPoints('add')}>
                                    <Plus size={15} /> Tambah
                                </button>
                                <button type="button" onClick={() => openPoints('redeem')}>
                                    <Gift size={15} /> Tukar
                                </button>
                            </div>
                        </div>
                        <div className="loyalty-progress">
                            {meta.next && meta.nextMin ? (
                                <>
                                    <div className="loyalty-progress-head">
                                        <span>Menuju {tierMeta[meta.next].label}</span>
                                        <span>{formatNumber(meta.nextMin - customer.loyalty_points)} poin lagi</span>
                                    </div>
                                    <div className="loyalty-bar">
                                        <i style={{ width: `${progress}%` }} />
                                    </div>
                                </>
                            ) : (
                                <div className="loyalty-progress-head">
                                    <span>Tier tertinggi tercapai</span>
                                </div>
                            )}
                        </div>
                    </div>

                    <Stagger className="grid grid-cols-2 gap-4">
                        <StatCard label="Total belanja" count={customer.total_spent} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="success" />
                        <StatCard label="Kunjungan" count={customer.total_transactions} icon={<Repeat size={22} />} iconColor="primary" />
                        <StatCard label="Rata-rata order" count={purchaseStats.avg_order} format={formatCurrency} icon={<Receipt size={22} />} iconColor="warning" />
                        <StatCard label="Terakhir datang" value={purchaseStats.last_visit ? timeAgo(purchaseStats.last_visit) : '—'} icon={<CalendarDays size={22} />} iconColor="primary" />
                    </Stagger>

                    <Card>
                        <CardHeader>
                            <CardTitle>Belanja 6 bulan terakhir</CardTitle>
                        </CardHeader>
                        <CardBody>
                            {hasSpend ? (
                                <BarChart data={monthlySpend} height={190} formatValue={formatCurrency} highlightMax />
                            ) : (
                                <p className="text-sm text-muted text-center py-6">Belum ada belanja dalam 6 bulan terakhir.</p>
                            )}
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>
                                <ShoppingCart size={18} className="title-icon" /> Riwayat transaksi
                            </CardTitle>
                        </CardHeader>
                        <CardBody className="p-0">
                            {recentOrders.length > 0 ? (
                                <Table columns={orderColumns} data={recentOrders} keyExtractor={(o) => o.id} onRowClick={(o) => router.visit(`/orders/${o.id}`)} />
                            ) : (
                                <EmptyState icon={<Receipt size={28} />} title="Belum ada transaksi" description="Pilih pelanggan ini di POS agar transaksi tercatat." />
                            )}
                        </CardBody>
                    </Card>
                </div>

                <div className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Kontak</CardTitle>
                        </CardHeader>
                        <CardBody className="space-y-4">
                            {contacts.length === 0 ? (
                                <p className="text-sm text-muted text-center py-2">Belum ada info kontak</p>
                            ) : (
                                contacts.map((c) => (
                                    <div key={c.label} className="contact-row">
                                        <span className={`icon-tile icon-tile-${c.tone}`}>{c.icon}</span>
                                        <div>
                                            <small>{c.label}</small>
                                            {c.href ? (
                                                <a href={c.href} style={{ color: 'inherit' }}>
                                                    <p>{c.value}</p>
                                                </a>
                                            ) : (
                                                <p>{c.value}</p>
                                            )}
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>
                                <Heart size={18} className="title-icon" /> Menu favorit
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            {purchaseStats.favorite_items.length === 0 ? (
                                <p className="text-sm text-muted">Belum ada data.</p>
                            ) : (
                                <div className="fav-list">
                                    {purchaseStats.favorite_items.map((f, i) => (
                                        <div key={f.name} className="fav-item">
                                            <span className="rank-chip">{i + 1}</span>
                                            <span>{f.name}</span>
                                            <small>{f.qty}×</small>
                                            <span className="fav-bar" style={{ width: `${(f.qty / maxFav) * 100}%` }} />
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Riwayat poin manual</CardTitle>
                        </CardHeader>
                        <CardBody>
                            {pointsLog.length === 0 ? (
                                <p className="text-sm text-muted">Belum ada penambahan / penukaran manual.</p>
                            ) : (
                                <div className="points-log">
                                    {pointsLog.map((l) => (
                                        <div key={l.id} className="points-log-item">
                                            <div>
                                                {l.action === 'points_added' ? 'Ditambahkan' : 'Ditukar'}
                                                <small>
                                                    {l.reason ? `${l.reason} • ` : ''}
                                                    {timeAgo(l.created_at)}
                                                </small>
                                            </div>
                                            <strong className={l.action === 'points_added' ? 'is-plus' : 'is-minus'}>
                                                {l.action === 'points_added' ? '+' : '−'}
                                                {formatNumber(l.points)}
                                            </strong>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {customer.notes && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Catatan</CardTitle>
                            </CardHeader>
                            <CardBody>
                                <p className="text-sm" style={{ color: 'var(--text-secondary)' }}>
                                    {customer.notes}
                                </p>
                            </CardBody>
                        </Card>
                    )}
                </div>
            </div>

            <Modal
                isOpen={pointsOpen}
                onClose={() => setPointsOpen(false)}
                title={action === 'add' ? 'Tambah poin' : 'Tukar poin'}
                description={action === 'redeem' ? `Saldo saat ini ${formatNumber(customer.loyalty_points)} poin` : undefined}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setPointsOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submitPoints} isLoading={form.processing} leftIcon={action === 'add' ? <Plus size={16} /> : <Minus size={16} />}>
                            {action === 'add' ? 'Tambah' : 'Tukar'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submitPoints}>
                    <Input label="Jumlah poin" type="number" min={1} max={action === 'redeem' ? customer.loyalty_points : undefined} value={form.data.points} onChange={(e) => form.setData('points', e.target.value)} error={form.errors.points} autoFocus />
                    {action === 'add' && <Input label="Alasan (opsional)" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} error={form.errors.reason} placeholder="mis. Bonus ulang tahun" />}
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
