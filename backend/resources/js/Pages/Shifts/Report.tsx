import React, { useEffect } from 'react';
import { Head } from '@inertiajs/react';
import { Printer, X } from 'lucide-react';
import { formatCurrency, formatDateTime, paymentMethodLabel } from '@/lib/format';
import type { CashDrawerLog, Shift, Store } from '@/types';

interface ShiftReportProps {
    shift: Shift & { cash_logs?: CashDrawerLog[] };
    store: Store;
    summary: {
        total_orders: number;
        paid_orders: number;
        cancelled_orders: number;
        cancelled_amount: number;
        gross_sales: number;
        discount_total: number;
        tax_total: number;
        service_charge_total: number;
        net_sales: number;
        payment_breakdown: Record<string, number>;
        cash_in: number;
        cash_out: number;
        expected_cash: number;
        closing_cash: number | null;
        cash_difference: number | null;
        categories: Array<{ name: string; qty: number; total: number }>;
    };
}

export default function ShiftReport({ shift, store, summary }: ShiftReportProps) {
    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('print') !== '1') return;
        const t = setTimeout(() => window.print(), 450);
        return () => clearTimeout(t);
    }, []);

    const methods = Object.entries(summary.payment_breakdown).filter(([, amount]) => amount > 0);
    const logs = shift.cash_logs ?? [];

    return (
        <>
            <Head title={`Z-Report Shift #${shift.id}`} />
            <div className="rcp-page">
                <div className="rcp-toolbar no-print">
                    <button type="button" className="is-primary" onClick={() => window.print()}>
                        <Printer size={17} /> Cetak Z-Report
                    </button>
                    <button type="button" onClick={() => window.close()} aria-label="Tutup">
                        <X size={17} />
                    </button>
                </div>

                <div className="rcp-paper">
                    <header>
                        <h1>{store.name}</h1>
                        {store.address && <p>{store.address}</p>}
                        {store.phone && <p>Telp: {store.phone}</p>}
                    </header>

                    <div className="rcp-meta">
                        <div>
                            <span>Laporan</span>
                            <strong>Z-Report Shift #{shift.id}</strong>
                        </div>
                        <div>
                            <span>Kasir</span>
                            <span>{shift.user?.name ?? '—'}</span>
                        </div>
                        <div>
                            <span>Buka</span>
                            <span>{formatDateTime(shift.opened_at)}</span>
                        </div>
                        <div>
                            <span>Tutup</span>
                            <span>{shift.closed_at ? formatDateTime(shift.closed_at) : 'Masih berjalan'}</span>
                        </div>
                    </div>

                    <div className="rcp-totals" style={{ marginTop: 10 }}>
                        <div>
                            <span>Transaksi berhasil</span>
                            <span>{summary.paid_orders} / {summary.total_orders}</span>
                        </div>
                        <div>
                            <span>Order batal / refund</span>
                            <span>{summary.cancelled_orders} ({formatCurrency(summary.cancelled_amount)})</span>
                        </div>
                        <div>
                            <span>Penjualan kotor</span>
                            <span>{formatCurrency(summary.gross_sales)}</span>
                        </div>
                        {summary.discount_total > 0 && (
                            <div>
                                <span>Diskon &amp; poin</span>
                                <span>−{formatCurrency(summary.discount_total)}</span>
                            </div>
                        )}
                        {summary.service_charge_total > 0 && (
                            <div>
                                <span>Service charge</span>
                                <span>{formatCurrency(summary.service_charge_total)}</span>
                            </div>
                        )}
                        {summary.tax_total > 0 && (
                            <div>
                                <span>Pajak</span>
                                <span>{formatCurrency(summary.tax_total)}</span>
                            </div>
                        )}
                        <div className="is-total">
                            <span>Penjualan bersih</span>
                            <strong>{formatCurrency(summary.net_sales)}</strong>
                        </div>
                    </div>

                    <div className="rcp-totals" style={{ marginTop: 10 }}>
                        <div>
                            <strong>Metode pembayaran</strong>
                            <span />
                        </div>
                        {methods.length === 0 ? (
                            <div>
                                <span>Belum ada pembayaran</span>
                                <span>{formatCurrency(0)}</span>
                            </div>
                        ) : (
                            methods.map(([method, amount]) => (
                                <div key={method}>
                                    <span>{paymentMethodLabel[method] ?? method}</span>
                                    <span>{formatCurrency(amount)}</span>
                                </div>
                            ))
                        )}
                    </div>

                    <div className="rcp-totals" style={{ marginTop: 10 }}>
                        <div>
                            <strong>Rekonsiliasi laci kas</strong>
                            <span />
                        </div>
                        <div>
                            <span>Kas awal</span>
                            <span>{formatCurrency(shift.opening_cash)}</span>
                        </div>
                        <div>
                            <span>Penjualan tunai</span>
                            <span>{formatCurrency(summary.payment_breakdown.cash ?? 0)}</span>
                        </div>
                        <div>
                            <span>Kas masuk</span>
                            <span>+{formatCurrency(summary.cash_in)}</span>
                        </div>
                        <div>
                            <span>Kas keluar</span>
                            <span>−{formatCurrency(summary.cash_out)}</span>
                        </div>
                        <div>
                            <span>Kas diharapkan</span>
                            <strong>{formatCurrency(summary.expected_cash)}</strong>
                        </div>
                        {summary.closing_cash !== null && (
                            <div>
                                <span>Kas fisik (aktual)</span>
                                <strong>{formatCurrency(summary.closing_cash)}</strong>
                            </div>
                        )}
                        {summary.cash_difference !== null && (
                            <div className="is-total">
                                <span>Selisih kas</span>
                                <strong>
                                    {summary.cash_difference > 0 ? '+' : ''}
                                    {formatCurrency(summary.cash_difference)}
                                </strong>
                            </div>
                        )}
                    </div>

                    {logs.length > 0 && (
                        <div className="rcp-totals" style={{ marginTop: 10 }}>
                            <div>
                                <strong>Log kas masuk/keluar</strong>
                                <span />
                            </div>
                            {logs.map((l) => (
                                <div key={l.id}>
                                    <span>{l.type === 'cash_in' ? '+' : '−'} {l.reason}</span>
                                    <span>{formatCurrency(l.amount)}</span>
                                </div>
                            ))}
                        </div>
                    )}

                    {summary.categories.length > 0 && (
                        <div className="rcp-totals" style={{ marginTop: 10 }}>
                            <div>
                                <strong>Penjualan per kategori</strong>
                                <span />
                            </div>
                            {summary.categories.map((cat) => (
                                <div key={cat.name}>
                                    <span>{cat.name} ({cat.qty})</span>
                                    <span>{formatCurrency(cat.total)}</span>
                                </div>
                            ))}
                        </div>
                    )}

                    {shift.notes && (
                        <p className="rcp-thanks" style={{ marginTop: 12 }}>Catatan: {shift.notes}</p>
                    )}

                    <footer>
                        <p className="rcp-thanks">Dicetak {formatDateTime(new Date().toISOString())}</p>
                    </footer>
                </div>
            </div>
        </>
    );
}
