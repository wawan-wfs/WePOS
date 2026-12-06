import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Input, Modal, Textarea, PageHeader, toast, cn } from '@/Components/ui';
import { ArrowLeft, Receipt, User, CreditCard, ShoppingCart, Printer, Ban, Undo2, CheckCircle2, CircleDot, XCircle, Ticket, Phone, Utensils, Store as StoreIcon, MessageCircle, Lock } from 'lucide-react';
import { apiRequest } from '@/lib/api';
import { formatCurrency, formatDateTime, orderStatusMeta, orderTypeLabel, paymentMethodLabel, paymentStatusMeta } from '@/lib/format';
import { buildWhatsAppReceiptUrl } from '@/lib/whatsapp';
import type { Order, Store } from '@/types';

type FullOrder = Order & {
    refunds?: Array<{ id: number; amount: number | string; reason: string; created_at: string; user?: { name: string } }>;
    discount?: { id: number; name: string; code: string } | null;
};

interface OrderShowProps {
    order: FullOrder;
    store?: Pick<Store, 'id' | 'name' | 'address' | 'phone' | 'receipt_footer'> | null;
    can: { void: boolean; refund: boolean; pin_override?: boolean };
}

interface Step {
    key: string;
    label: string;
    time?: string | null;
    state: 'done' | 'current' | 'todo' | 'failed';
}

function buildTimeline(order: FullOrder): Step[] {
    const paid = order.payment_status === 'paid' || order.payment_status === 'refunded';
    const firstPayment = order.payments?.[0]?.created_at;
    const rank: Record<string, number> = { pending: 0, processing: 1, ready: 2, completed: 3 };
    const r = rank[order.status] ?? -1;

    if (order.status === 'cancelled') {
        return [
            { key: 'created', label: 'Order dibuat', time: order.created_at, state: 'done' },
            ...(paid ? [{ key: 'paid', label: 'Dibayar', time: firstPayment, state: 'done' as const }] : []),
            {
                key: 'cancelled',
                label: order.payment_status === 'refunded' ? 'Dibatalkan & dikembalikan' : 'Dibatalkan',
                time: order.cancelled_at,
                state: 'failed',
            },
        ];
    }

    return [
        { key: 'created', label: 'Order dibuat', time: order.created_at, state: 'done' },
        { key: 'paid', label: 'Pembayaran', time: paid ? firstPayment : null, state: paid ? 'done' : 'current' },
        { key: 'processing', label: 'Diproses dapur', state: r >= 2 ? 'done' : r === 1 ? 'current' : 'todo' },
        { key: 'ready', label: 'Siap diantar', state: r >= 3 ? 'done' : r === 2 ? 'current' : 'todo' },
        { key: 'completed', label: 'Selesai', time: order.completed_at, state: r >= 3 ? 'done' : 'todo' },
    ];
}

export default function OrderShow({ order, store, can }: OrderShowProps) {
    const [dialog, setDialog] = useState<null | 'void' | 'refund'>(null);
    const [reason, setReason] = useState('');
    const [supervisorPin, setSupervisorPin] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const status = orderStatusMeta[order.status] ?? { label: order.status, variant: 'neutral' as const };
    const pay = paymentStatusMeta[order.payment_status] ?? { label: order.payment_status, variant: 'neutral' as const };
    const steps = buildTimeline(order);

    const canVoid = order.status !== 'cancelled' && order.status !== 'completed' && (order.payment_status !== 'paid' || can.void || !!can.pin_override);
    const canRefund = order.status === 'completed' && order.payment_status === 'paid' && (can.refund || !!can.pin_override);

    const open = (kind: 'void' | 'refund') => {
        setReason('');
        setSupervisorPin('');
        setError('');
        setDialog(kind);
    };

    const submit = async () => {
        if (dialog === 'refund' && !reason.trim()) {
            setError('Alasan refund wajib diisi');
            return;
        }
        const needsPin = (dialog === 'refund' && !can.refund) || (dialog === 'void' && order.payment_status === 'paid' && !can.void);
        if (needsPin && supervisorPin.length !== 6) {
            setError('Masukkan PIN supervisor 6 digit');
            return;
        }
        setBusy(true);
        const url = dialog === 'refund' ? `/pos/orders/${order.id}/refund` : `/pos/orders/${order.id}/cancel`;
        const res = await apiRequest(url, 'POST', {
            reason: reason.trim() || null,
            ...(supervisorPin ? { supervisor_pin: supervisorPin } : {}),
        });
        setBusy(false);
        if (!res.ok) {
            setError(res.error ?? 'Gagal memproses');
            return;
        }
        toast.success(dialog === 'refund' ? 'Order berhasil direfund' : 'Order dibatalkan');
        setDialog(null);
        router.reload();
    };

    const waHref = buildWhatsAppReceiptUrl(
        {
            storeName: store?.name ?? 'WePOS',
            storeAddress: store?.address,
            storeFooter: store?.receipt_footer,
            orderNumber: order.order_number,
            createdAt: order.created_at,
            tableNumber: order.table_number,
            items: order.items.map((it) => ({
                name: it.name,
                quantity: Number(it.quantity),
                subtotal: Number(it.subtotal),
                modifiers: it.modifiers,
            })),
            subtotal: Number(order.subtotal),
            discountAmount: Number(order.discount_amount),
            serviceCharge: Number(order.service_charge),
            taxAmount: Number(order.tax_amount),
            total: Number(order.total),
            paidAmount: Number(order.paid_amount),
            changeAmount: Number(order.change_amount),
        },
        order.customer?.phone
    );

    const lineTotal = (i: Order['items'][number]) => Number(i.subtotal);

    return (
        <AuthenticatedLayout
            title={`Order ${order.order_number}`}
            header={
                <PageHeader
                    breadcrumbs={[{ label: 'Orders', href: '/orders' }, { label: order.order_number }]}
                    icon={<Receipt size={24} />}
                    title={order.order_number}
                    subtitle={formatDateTime(order.created_at)}
                    actions={
                        <>
                            <Link href="/orders">
                                <Button variant="ghost" leftIcon={<ArrowLeft size={18} />}>
                                    Kembali
                                </Button>
                            </Link>
                            <Badge variant={status.variant} dot className="text-sm">
                                {status.label}
                            </Badge>
                            <Badge variant={pay.variant} className="text-sm">
                                {pay.label}
                            </Badge>
                            <a href={`/receipt/${order.id}`} target="_blank" rel="noopener noreferrer">
                                <Button variant="secondary" leftIcon={<Printer size={18} />}>
                                    Struk
                                </Button>
                            </a>
                            <a href={waHref} target="_blank" rel="noopener noreferrer">
                                <Button variant="secondary" leftIcon={<MessageCircle size={18} />}>
                                    WhatsApp
                                </Button>
                            </a>
                            {canVoid && (
                                <Button variant="secondary" onClick={() => open('void')} leftIcon={<Ban size={18} />}>
                                    Batalkan
                                </Button>
                            )}
                            {canRefund && (
                                <Button variant="danger" onClick={() => open('refund')} leftIcon={<Undo2 size={18} />}>
                                    Refund
                                </Button>
                            )}
                        </>
                    }
                />
            }
        >
            <Head title={`Order ${order.order_number}`} />

            {/* Timeline */}
            <Card className="mb-6">
                <CardBody>
                    <ol className="order-steps">
                        {steps.map((s, i) => (
                            <li key={s.key} className={cn('order-step', `is-${s.state}`)} style={{ ['--i' as string]: i } as React.CSSProperties}>
                                <span className="order-step-dot">
                                    {s.state === 'done' ? <CheckCircle2 size={18} /> : s.state === 'failed' ? <XCircle size={18} /> : <CircleDot size={18} />}
                                </span>
                                <div>
                                    <strong>{s.label}</strong>
                                    {s.time && <small>{formatDateTime(s.time)}</small>}
                                </div>
                            </li>
                        ))}
                    </ol>
                    {order.cancel_reason && (
                        <p className="order-cancel-reason">
                            <Ban size={14} /> {order.cancel_reason}
                        </p>
                    )}
                </CardBody>
            </Card>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div className="lg:col-span-2 space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ShoppingCart size={20} /> Item pesanan
                            </CardTitle>
                            <span className="text-sm text-muted">{order.items.reduce((s, i) => s + i.quantity, 0)} item</span>
                        </CardHeader>
                        <CardBody>
                            <ul className="order-items">
                                {order.items.map((item, i) => (
                                    <li key={item.id} style={{ ['--i' as string]: i } as React.CSSProperties}>
                                        <span className="order-item-qty">{item.quantity}×</span>
                                        <div className="order-item-main">
                                            <strong>{item.name}</strong>
                                            {item.modifiers?.length > 0 && <small>{item.modifiers.map((m) => m.name.split(': ')[1] ?? m.name).join(' • ')}</small>}
                                            {item.notes && <em>“{item.notes}”</em>}
                                            <span className="text-xs text-muted">{formatCurrency(item.unit_price)} / item</span>
                                        </div>
                                        <strong className="tabular-nums">{formatCurrency(lineTotal(item))}</strong>
                                    </li>
                                ))}
                            </ul>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CreditCard size={20} /> Pembayaran
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            {order.payments?.length ? (
                                <div className="space-y-3">
                                    {order.payments.map((p) => (
                                        <div key={p.id} className="order-payment">
                                            <div className="icon-tile icon-tile-primary" style={{ width: 40, height: 40 }}>
                                                <CreditCard size={18} />
                                            </div>
                                            <div style={{ flex: 1 }}>
                                                <strong>{paymentMethodLabel[p.payment_method] ?? p.payment_method}</strong>
                                                <small>{formatDateTime(p.created_at)}{p.reference ? ` · ref ${p.reference}` : ''}</small>
                                            </div>
                                            <div style={{ textAlign: 'right' }}>
                                                <strong className="tabular-nums">{formatCurrency(p.amount)}</strong>
                                                {p.tendered_amount && Number(p.tendered_amount) > Number(p.amount) && <small>diterima {formatCurrency(p.tendered_amount)}</small>}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-muted text-center" style={{ padding: 16 }}>
                                    Belum ada pembayaran
                                </p>
                            )}

                            {order.refunds && order.refunds.length > 0 && (
                                <div className="order-refunds">
                                    {order.refunds.map((r) => (
                                        <div key={r.id}>
                                            <Undo2 size={16} />
                                            <span>
                                                Refund {formatCurrency(r.amount)} — {r.reason}
                                                <small>
                                                    {' '}
                                                    · {r.user?.name} · {formatDateTime(r.created_at)}
                                                </small>
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>
                </div>

                <div className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <User size={20} /> Pelanggan & layanan
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            <dl className="order-dl">
                                <div>
                                    <dt>Pelanggan</dt>
                                    <dd>
                                        {order.customer ? (
                                            <Link href={`/customers/${order.customer.id}`} className="text-primary-400">
                                                {order.customer.name}
                                            </Link>
                                        ) : (
                                            'Walk-in'
                                        )}
                                    </dd>
                                </div>
                                {order.customer?.phone && (
                                    <div>
                                        <dt>Telepon</dt>
                                        <dd>
                                            <Phone size={12} style={{ display: 'inline' }} /> {order.customer.phone}
                                        </dd>
                                    </div>
                                )}
                                <div>
                                    <dt>Tipe</dt>
                                    <dd>
                                        <Utensils size={12} style={{ display: 'inline' }} /> {orderTypeLabel[order.order_type] ?? order.order_type}
                                    </dd>
                                </div>
                                {order.table_number && (
                                    <div>
                                        <dt>Meja</dt>
                                        <dd>{order.table_number}</dd>
                                    </div>
                                )}
                                <div>
                                    <dt>Kasir</dt>
                                    <dd>{order.user?.name ?? '-'}</dd>
                                </div>
                                {order.notes && (
                                    <div>
                                        <dt>Catatan</dt>
                                        <dd>{order.notes}</dd>
                                    </div>
                                )}
                            </dl>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <StoreIcon size={20} /> Ringkasan
                            </CardTitle>
                        </CardHeader>
                        <CardBody>
                            <dl className="order-dl">
                                <div>
                                    <dt>Subtotal</dt>
                                    <dd className="tabular-nums">{formatCurrency(order.subtotal)}</dd>
                                </div>
                                {Number(order.discount_amount) > 0 && (
                                    <div>
                                        <dt>
                                            <Ticket size={12} style={{ display: 'inline' }} /> Diskon{order.discount ? ` (${order.discount.code})` : ''}
                                        </dt>
                                        <dd className="tabular-nums" style={{ color: 'var(--color-success-500)' }}>
                                            −{formatCurrency(order.discount_amount)}
                                        </dd>
                                    </div>
                                )}
                                {Number(order.service_charge) > 0 && (
                                    <div>
                                        <dt>Service</dt>
                                        <dd className="tabular-nums">{formatCurrency(order.service_charge)}</dd>
                                    </div>
                                )}
                                {Number(order.tax_amount) > 0 && (
                                    <div>
                                        <dt>Pajak</dt>
                                        <dd className="tabular-nums">{formatCurrency(order.tax_amount)}</dd>
                                    </div>
                                )}
                                <div className="is-total">
                                    <dt>Total</dt>
                                    <dd className="tabular-nums">{formatCurrency(order.total)}</dd>
                                </div>
                                {Number(order.paid_amount) > 0 && (
                                    <>
                                        <div>
                                            <dt>Diterima</dt>
                                            <dd className="tabular-nums">{formatCurrency(order.paid_amount)}</dd>
                                        </div>
                                        <div>
                                            <dt>Kembalian</dt>
                                            <dd className="tabular-nums">{formatCurrency(order.change_amount)}</dd>
                                        </div>
                                    </>
                                )}
                            </dl>
                        </CardBody>
                    </Card>
                </div>
            </div>

            <Modal
                isOpen={dialog !== null}
                onClose={() => !busy && setDialog(null)}
                title={dialog === 'refund' ? 'Refund order' : 'Batalkan order'}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setDialog(null)} disabled={busy}>
                            Kembali
                        </Button>
                        <Button variant="danger" onClick={submit} isLoading={busy}>
                            {dialog === 'refund' ? 'Ya, refund' : 'Ya, batalkan'}
                        </Button>
                    </>
                }
            >
                <p className="text-sm text-secondary" style={{ marginBottom: 14 }}>
                    {dialog === 'refund'
                        ? 'Stok dikembalikan, poin & statistik pelanggan dibalik, dan order dikeluarkan dari pendapatan.'
                        : order.payment_status === 'paid'
                          ? 'Order sudah dibayar: pembayaran akan ditandai dikembalikan dan stok dikembalikan.'
                          : 'Order belum dibayar akan dibatalkan.'}
                </p>
                <Textarea label={dialog === 'refund' ? 'Alasan (wajib)' : 'Alasan (opsional)'} value={reason} onChange={(e) => setReason(e.target.value)} error={error} placeholder="mis. pesanan salah / makanan dingin" style={{ minHeight: 84 }} />
                {((dialog === 'refund' && !can.refund) || (dialog === 'void' && order.payment_status === 'paid' && !can.void)) && (
                    <div className="mt-3">
                        <Input
                            label="PIN Supervisor (6 digit)"
                            type="password"
                            inputMode="numeric"
                            maxLength={6}
                            placeholder="••••••"
                            value={supervisorPin}
                            onChange={(e) => setSupervisorPin(e.target.value.replace(/\D/g, '').slice(0, 6))}
                            leftAddon={<Lock size={15} />}
                        />
                    </div>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
