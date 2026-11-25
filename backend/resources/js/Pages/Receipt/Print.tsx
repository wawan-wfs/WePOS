import React, { useEffect, useMemo, useState } from 'react';
import { Head } from '@inertiajs/react';
import { Check, Copy, MessageCircle, Printer, X } from 'lucide-react';
import { formatCurrency, orderTypeLabel, paymentMethodLabel } from '@/lib/format';
import type { Order, Store } from '@/types';

interface ReceiptPrintProps {
    order: Order & { tendered?: number };
    store: Store & { logo?: string | null };
}

interface Line {
    name: string;
    qty: number;
    unit: number;
    subtotal: number;
    mods: Array<{ name: string; price: number }>;
    notes?: string | null;
}

const money = (n: unknown) => formatCurrency(Number(n) || 0);

/** Plain-text version of the receipt for "Salin" / WhatsApp. */
function toText(order: ReceiptPrintProps['order'], store: ReceiptPrintProps['store'], lines: Line[], inclusive: boolean) {
    const out: string[] = [store.name];
    if (store.address) out.push(store.address);
    out.push('SALINAN CATATAN INTERNAL', `Status: ${order.status} / ${order.payment_status}`, '------------------------------', `No: ${order.order_number}`, `Tgl: ${new Date(order.created_at).toLocaleString('id-ID')}`, '------------------------------');
    lines.forEach((l) => {
        out.push(`${l.qty}x ${l.name}  ${money(l.subtotal)}`);
        l.mods.forEach((m) => out.push(`   + ${m.name}`));
    });
    out.push('------------------------------', `Subtotal: ${money(order.subtotal)}`);
    if (Number(order.discount_amount) > 0) out.push(`Diskon: -${money(order.discount_amount)}`);
    if (Number(order.service_charge) > 0) out.push(`Service: ${money(order.service_charge)}`);
    if (Number(order.tax_amount) > 0) out.push(`${inclusive ? 'Pajak (termasuk)' : 'Pajak'}: ${money(order.tax_amount)}`);
    out.push(`TOTAL: ${money(order.total)}`, '------------------------------', store.receipt_footer || 'Terima kasih!');
    return out.join('\n');
}

export default function ReceiptPrint({ order, store }: ReceiptPrintProps) {
    const [copied, setCopied] = useState(false);

    // Only auto-open the print dialog when the POS asks for it (?print=1)
    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('print') !== '1') return;
        const t = setTimeout(() => window.print(), 500);
        return () => clearTimeout(t);
    }, []);

    const showLogo = (store.settings as { show_logo?: boolean } | undefined)?.show_logo !== false && !!store.logo;
    const subtotal = Number(order.subtotal) || 0;
    const discount = Number(order.discount_amount) || 0;
    const tax = Number(order.tax_amount) || 0;
    const service = Number(order.service_charge) || 0;
    const total = Number(order.total) || 0;
    // Inclusive tax is part of the price, so the lines no longer add up to the total by themselves
    const inclusive = tax > 0 && Math.abs(subtotal - discount + tax + service - total) > 1;

    const lines: Line[] = useMemo(
        () =>
            (order.items ?? []).map((i: any) => ({
                name: i.name,
                qty: Number(i.quantity) || 0,
                unit: Number(i.unit_price) || 0,
                subtotal: Number(i.subtotal) || 0,
                mods: (i.modifiers ?? []).map((m: any) => ({ name: m.name, price: Number(m.price) || 0 })),
                notes: i.notes,
            })),
        [order.items]
    );

    const payments = (order.payments ?? []) as Array<{ id: number; payment_method: string; amount: number | string; tendered_amount?: number | string | null }>;
    const tendered = payments.reduce((s, p) => s + (Number(p.tendered_amount) || Number(p.amount) || 0), 0);
    const paid = payments.reduce((s, p) => s + (Number(p.amount) || 0), 0);
    const change = Math.max(0, tendered - paid);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(toText(order, store, lines, inclusive));
            setCopied(true);
            setTimeout(() => setCopied(false), 1800);
        } catch {
            /* clipboard blocked */
        }
    };

    const waText = encodeURIComponent(toText(order, store, lines, inclusive));
    const phone = (order.customer?.phone ?? '').replace(/\D/g, '');
    const waHref = `https://wa.me/${phone ? (phone.startsWith('0') ? `62${phone.slice(1)}` : phone) : ''}?text=${waText}`;

    return (
        <>
            <Head title={`Struk ${order.order_number}`} />

            <div className="rcp-page">
                <div className="rcp-toolbar no-print">
                    <button type="button" className="is-primary" onClick={() => window.print()}>
                        <Printer size={17} /> Cetak
                    </button>
                    <button type="button" onClick={copy}>
                        {copied ? <Check size={17} /> : <Copy size={17} />} {copied ? 'Tersalin' : 'Salin teks'}
                    </button>
                    <a href={waHref} target="_blank" rel="noreferrer">
                        <MessageCircle size={17} /> WhatsApp
                    </a>
                    <button type="button" onClick={() => window.close()} aria-label="Tutup">
                        <X size={17} />
                    </button>
                </div>

                <div className="rcp-paper">
                    <header>
                        {showLogo && <img src={store.logo as string} alt={store.name} />}
                        <h1>{store.name}</h1>
                        {store.address && <p>{store.address}</p>}
                        {store.phone && <p>Tel: {store.phone}</p>}
                        {store.receipt_header && <p className="strong">{store.receipt_header}</p>}
                    </header>

                    <p className="strong" role="status">{order.payment_status === 'paid' && order.status !== 'cancelled' ? 'Lunas tercatat' : `Status: ${order.payment_status} / ${order.status}`}</p>
                    <p>Salinan internal — bukan bukti settlement bank</p>
                    <hr />
                    <dl className="rcp-meta">
                        <div>
                            <dt>No</dt>
                            <dd className="strong">{order.order_number}</dd>
                        </div>
                        <div>
                            <dt>Tanggal</dt>
                            <dd>{new Date(order.created_at).toLocaleString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</dd>
                        </div>
                        <div>
                            <dt>Kasir</dt>
                            <dd>{order.user?.name ?? '-'}</dd>
                        </div>
                        {order.customer && (
                            <div>
                                <dt>Pelanggan</dt>
                                <dd>{order.customer.name}</dd>
                            </div>
                        )}
                        <div>
                            <dt>Tipe</dt>
                            <dd>
                                {orderTypeLabel[order.order_type] ?? order.order_type}
                                {order.table_number ? ` • ${order.table_number}` : ''}
                            </dd>
                        </div>
                    </dl>
                    <hr />

                    <div className="rcp-lines">
                        {lines.map((l, i) => (
                            <div key={i} className="rcp-line">
                                <p className="strong">{l.name}</p>
                                <div className="row">
                                    <span>
                                        {l.qty} × {money(l.unit)}
                                    </span>
                                    <span>{money(l.subtotal)}</span>
                                </div>
                                {l.mods.map((m, mi) => (
                                    <div key={mi} className="row sub">
                                        <span>+ {m.name}</span>
                                        <span>{m.price > 0 ? `+${money(m.price)}` : ''}</span>
                                    </div>
                                ))}
                                {l.notes && <p className="sub note">Catatan: {l.notes}</p>}
                            </div>
                        ))}
                    </div>
                    <hr />

                    <div className="rcp-sum">
                        <div className="row">
                            <span>Subtotal</span>
                            <span>{money(subtotal)}</span>
                        </div>
                        {discount > 0 && (
                            <div className="row">
                                <span>Diskon</span>
                                <span>-{money(discount)}</span>
                            </div>
                        )}
                        {service > 0 && (
                            <div className="row">
                                <span>Service</span>
                                <span>{money(service)}</span>
                            </div>
                        )}
                        {tax > 0 && (
                            <div className="row">
                                <span>{inclusive ? 'Pajak (sudah termasuk)' : 'Pajak'}</span>
                                <span>{money(tax)}</span>
                            </div>
                        )}
                        <div className="row total">
                            <span>TOTAL</span>
                            <span>{money(total)}</span>
                        </div>
                    </div>
                    <hr />

                    <div className="rcp-sum">
                        {payments.map((p) => (
                            <div key={p.id} className="row">
                                <span>{paymentMethodLabel[p.payment_method] ?? p.payment_method}</span>
                                <span>{money(p.amount)}</span>
                            </div>
                        ))}
                        {change > 0 && (
                            <>
                                <div className="row">
                                    <span>Diterima</span>
                                    <span>{money(tendered)}</span>
                                </div>
                                <div className="row strong">
                                    <span>Kembalian</span>
                                    <span>{money(change)}</span>
                                </div>
                            </>
                        )}
                        {order.payment_status !== 'paid' && (
                            <p className="center strong" style={{ marginTop: 8 }}>
                                BELUM LUNAS
                            </p>
                        )}
                    </div>
                    <hr />

                    <footer>
                        <p>{store.receipt_footer || 'Terima kasih atas kunjungan Anda!'}</p>
                        <p className="faint">Powered by WePOS</p>
                    </footer>
                </div>
            </div>
        </>
    );
}
