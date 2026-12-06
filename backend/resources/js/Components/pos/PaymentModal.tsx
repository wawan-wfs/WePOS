import React, { useEffect, useMemo, useState } from 'react';
import { Banknote, CreditCard, QrCode, Landmark, Delete, Plus, X, Check, Split, RefreshCw } from 'lucide-react';
import QRCode from 'qrcode';
import { Modal, Button, AnimatedNumber, cn } from '@/Components/ui';
import { formatCurrency, formatNumber } from '@/lib/format';
import { cashSuggestions } from '@/lib/pricing';
import type { PayMethod } from './types';

interface Row {
    id: number;
    method: PayMethod;
    /** digits only */
    amount: string;
}

export interface PaymentSubmit {
    payments: Array<{ payment_method: PayMethod; amount: number }>;
    tendered: number;
    change: number;
}

export interface DynamicQrisData {
    id: number;
    order_id: number;
    provider: string;
    external_id: string;
    qr_string: string;
    amount: number;
    status: string;
    expires_at?: string | null;
}

interface PaymentModalProps {
    isOpen: boolean;
    onClose: () => void;
    total: number;
    title?: string;
    busy: boolean;
    error?: string;
    qrisProvider?: string;
    onGenerateQris?: (amount: number) => Promise<DynamicQrisData | null>;
    onCheckQrisStatus?: (orderId: number) => Promise<{ status: string; order?: Record<string, unknown> | null } | null>;
    onQrisSettled?: (orderId: number, order: Record<string, unknown>) => void;
    onSubmit: (payload: PaymentSubmit) => void;
}

const methods: Array<{ id: PayMethod; label: string; icon: React.ReactNode }> = [
    { id: 'cash', label: 'Tunai', icon: <Banknote size={22} /> },
    { id: 'qris', label: 'QRIS', icon: <QrCode size={22} /> },
    { id: 'card', label: 'Kartu', icon: <CreditCard size={22} /> },
    { id: 'transfer', label: 'Transfer', icon: <Landmark size={22} /> },
];

const methodLabel = (m: PayMethod) => methods.find((x) => x.id === m)?.label ?? m;
const keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '000', '0', 'back'];

export const PaymentModal: React.FC<PaymentModalProps> = ({
    isOpen,
    onClose,
    total,
    title = 'Pembayaran',
    busy,
    error,
    qrisProvider = 'manual',
    onGenerateQris,
    onCheckQrisStatus,
    onQrisSettled,
    onSubmit,
}) => {
    const [rows, setRows] = useState<Row[]>([{ id: 1, method: 'cash', amount: '' }]);
    const [active, setActive] = useState(0);
    const [qrisTx, setQrisTx] = useState<DynamicQrisData | null>(null);
    const [qrisImage, setQrisImage] = useState('');
    const [qrisBusy, setQrisBusy] = useState(false);
    const [qrisError, setQrisError] = useState('');
    const nextId = React.useRef(2);

    useEffect(() => {
        if (isOpen) {
            setRows([{ id: 1, method: 'cash', amount: '' }]);
            setActive(0);
            setQrisTx(null);
            setQrisImage('');
            setQrisBusy(false);
            setQrisError('');
        }
    }, [isOpen]);

    useEffect(() => {
        if (!qrisTx?.qr_string) {
            setQrisImage('');
            return;
        }
        QRCode.toDataURL(qrisTx.qr_string, { width: 220, margin: 1 })
            .then(setQrisImage)
            .catch(() => setQrisImage(''));
    }, [qrisTx?.qr_string]);

    useEffect(() => {
        if (!isOpen || !qrisTx || qrisTx.status === 'paid' || !onCheckQrisStatus) return;
        const timer = window.setInterval(async () => {
            const res = await onCheckQrisStatus(qrisTx.order_id);
            if (!res) return;
            if (res.status === 'paid' && res.order) {
                setQrisTx((prev) => (prev ? { ...prev, status: 'paid' } : prev));
                onQrisSettled?.(qrisTx.order_id, res.order);
            } else if (res.status !== qrisTx.status) {
                setQrisTx((prev) => (prev ? { ...prev, status: res.status } : prev));
            }
        }, 3000);
        return () => window.clearInterval(timer);
    }, [isOpen, onCheckQrisStatus, onQrisSettled, qrisTx]);

    const single = rows.length === 1;

    // Effective amount per row: a lone non-cash row always pays the exact bill
    const amountOf = (row: Row) => (single && row.method !== 'cash' ? total : Number(row.amount || 0));

    const calc = useMemo(() => {
        const rowAmount = (row: Row) => (rows.length === 1 && row.method !== 'cash' ? total : Number(row.amount || 0));
        const cash = rows.filter((r) => r.method === 'cash').reduce((s, r) => s + rowAmount(r), 0);
        const nonCash = rows.filter((r) => r.method !== 'cash').reduce((s, r) => s + rowAmount(r), 0);
        const cashDue = Math.max(0, total - nonCash);
        const paid = cash + nonCash;
        const remaining = Math.max(0, total - paid);
        const change = Math.max(0, cash - cashDue);
        const overNonCash = nonCash > total + 0.5;
        const valid =
            total <= 0
                ? rows.length === 1 && !overNonCash
                : !overNonCash && paid + 0.5 >= total && rows.every((r) => rowAmount(r) > 0);
        return { cash, nonCash, cashDue, paid, remaining, change, overNonCash, valid };
    }, [rows, total]);

    const row = rows[active] ?? rows[0];

    const setMethod = (method: PayMethod) => setRows((prev) => prev.map((r, i) => (i === active ? { ...r, method, amount: method === 'cash' ? r.amount : '' } : r)));

    const setAmount = (amount: string) => setRows((prev) => prev.map((r, i) => (i === active ? { ...r, amount: amount.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 11) } : r)));

    const press = (key: string) => {
        if (key === 'back') return setAmount(row.amount.slice(0, -1));
        setAmount(row.amount + key);
    };

    const addSplit = () => {
        setRows((prev) => {
            let base = prev;
            // From a lone non-cash row (which paid the exact bill) start from half the bill, adjustable
            if (prev.length === 1 && prev[0].method !== 'cash') {
                const half = Math.max(1000, Math.round(total / 2 / 1000) * 1000);
                base = [{ ...prev[0], amount: String(Math.min(half, total)) }];
            }
            const paidNow = base.reduce((sum, r) => sum + Number(r.amount || 0), 0);
            const remaining = Math.max(0, total - paidNow);
            return [
                ...base,
                { id: nextId.current++, method: base[0].method === 'cash' ? 'qris' : 'cash', amount: remaining > 0 ? String(remaining) : '' },
            ];
        });
        setActive(rows.length);
    };

    const removeRow = (index: number) => {
        setRows((prev) => prev.filter((_, i) => i !== index));
        setActive(0);
    };

    const submit = () => {
        if (!calc.valid || busy) return;
        onSubmit({
            payments: rows.map((r) => ({ payment_method: r.method, amount: amountOf(r) })),
            tendered: calc.paid,
            change: calc.change,
        });
    };

    useEffect(() => {
        if (!isOpen) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Enter' && !(e.target instanceof HTMLButtonElement)) {
                e.preventDefault();
                submit();
            } else if (/^[0-9]$/.test(e.key) && !(e.target instanceof HTMLInputElement) && row.method === 'cash') {
                press(e.key);
            } else if (e.key === 'Backspace' && !(e.target instanceof HTMLInputElement) && row.method === 'cash') {
                press('back');
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    const suggestions = cashSuggestions(Math.max(1, total - calc.nonCash + (single ? 0 : 0)));
    const showKeypad = row.method === 'cash';

    return (
        <Modal
            isOpen={isOpen}
            onClose={() => !busy && onClose()}
            title={title}
            size="lg"
            footer={
                <div className="pay-footer">
                    <Button variant="secondary" size="lg" onClick={onClose} disabled={busy}>
                        Batal
                    </Button>
                    <Button variant="success" size="lg" className="flex-1" onClick={submit} disabled={!calc.valid} isLoading={busy}>
                        <Check size={20} /> Konfirmasi pembayaran
                    </Button>
                </div>
            }
        >
            <div className="pay-grid">
                <div className="pay-left">
                    <div className="pay-total">
                        <span>Total tagihan</span>
                        <strong>
                            <AnimatedNumber value={total} format={formatCurrency} duration={500} />
                        </strong>
                    </div>

                    {error && <div className="pay-error anim-shake">{error}</div>}

                    <div className="pay-methods">
                        {methods.map((m) => (
                            <button key={m.id} type="button" className={cn('pay-method', row.method === m.id && 'is-active')} onClick={() => setMethod(m.id)}>
                                {m.icon}
                                <span>{m.label}</span>
                            </button>
                        ))}
                    </div>

                    {!single && (
                        <div className="pay-rows">
                            {rows.map((r, i) => (
                                <div key={r.id} className={cn('pay-row', i === active && 'is-active')} onClick={() => setActive(i)}>
                                    <span className="pay-row-method">{methodLabel(r.method)}</span>
                                    <span className="pay-row-amount">{formatCurrency(amountOf(r))}</span>
                                    <button
                                        type="button"
                                        aria-label="Hapus"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            removeRow(i);
                                        }}
                                    >
                                        <X size={14} />
                                    </button>
                                </div>
                            ))}
                        </div>
                    )}

                    {total > 0 && (
                        <button type="button" className="pay-split" onClick={addSplit} disabled={calc.remaining <= 0 && single && row.method !== 'cash'}>
                            {single ? <Split size={15} /> : <Plus size={15} />} {single ? 'Bagi pembayaran' : 'Tambah metode'}
                        </button>
                    )}
                </div>

                <div className="pay-right">
                    {showKeypad ? (
                        <>
                            <div className="pay-amount">
                                <span>Uang diterima</span>
                                <input
                                    inputMode="numeric"
                                    aria-label="Jumlah uang diterima"
                                    value={row.amount ? formatNumber(Number(row.amount)) : ''}
                                    placeholder={formatNumber(Math.max(0, total - (calc.nonCash)))}
                                    onChange={(e) => setAmount(e.target.value)}
                                    autoFocus
                                />
                            </div>
                            <div className="pay-suggest">
                                {suggestions.map((amt, i) => (
                                    <button key={amt} type="button" className={cn(Number(row.amount) === amt && 'is-active', i === 0 && 'is-exact')} onClick={() => setAmount(String(amt))}>
                                        {i === 0 ? 'Uang pas' : formatNumber(amt)}
                                    </button>
                                ))}
                            </div>
                            <div className="pay-keypad">
                                {keys.map((k) => (
                                    <button key={k} type="button" onClick={() => press(k)} aria-label={k === 'back' ? 'Hapus digit' : k}>
                                        {k === 'back' ? <Delete size={20} /> : k}
                                    </button>
                                ))}
                            </div>
                        </>
                    ) : (
                        <div className="pay-noncash">
                            {row.method === 'qris' && qrisTx ? (
                                <div className="flex flex-col items-center gap-2 text-center">
                                    {qrisImage && <img src={qrisImage} alt="QRIS Dinamis" width={180} height={180} className="rounded-lg border p-1 bg-white" />}
                                    <p className="text-xs font-semibold">{qrisTx.external_id} · {formatCurrency(qrisTx.amount)}</p>
                                    <p className="text-xs text-muted">
                                        {qrisTx.status === 'paid' ? 'Pembayaran diterima!' : `Menunggu scan QRIS (${qrisProvider.toUpperCase()})…`}
                                    </p>
                                    {onCheckQrisStatus && qrisTx.status !== 'paid' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            leftIcon={<RefreshCw size={14} />}
                                            onClick={async () => {
                                                const res = await onCheckQrisStatus(qrisTx.order_id);
                                                if (res?.status === 'paid' && res.order) {
                                                    onQrisSettled?.(qrisTx.order_id, res.order);
                                                }
                                            }}
                                        >
                                            Cek status QRIS
                                        </Button>
                                    )}
                                </div>
                            ) : (
                                <>
                                    <div className="pay-noncash-icon anim-pop">{methods.find((m) => m.id === row.method)?.icon}</div>
                                    <p className="pay-noncash-title">Pembayaran {methodLabel(row.method)}</p>
                                    {single ? (
                                        <p className="pay-noncash-sub">Nominal otomatis sesuai total tagihan. Tekan konfirmasi setelah pembayaran diterima.</p>
                                    ) : (
                                        <div className="pay-amount" style={{ width: '100%' }}>
                                            <span>Nominal</span>
                                            <input inputMode="numeric" value={row.amount ? formatNumber(Number(row.amount)) : ''} onChange={(e) => setAmount(e.target.value)} placeholder="0" autoFocus />
                                        </div>
                                    )}
                                    {row.method === 'qris' && onGenerateQris && amountOf(row) > 0 && (
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            className="mt-3"
                                            isLoading={qrisBusy}
                                            leftIcon={<QrCode size={15} />}
                                            onClick={async () => {
                                                setQrisBusy(true);
                                                setQrisError('');
                                                const tx = await onGenerateQris(amountOf(row));
                                                setQrisBusy(false);
                                                if (!tx) setQrisError('Gagal membuat QRIS dinamis');
                                                else setQrisTx(tx);
                                            }}
                                        >
                                            Buat QR Dinamis
                                        </Button>
                                    )}
                                    {qrisError && <p className="form-error mt-2">{qrisError}</p>}
                                </>
                            )}
                        </div>
                    )}

                    <div className={cn('pay-result', calc.valid ? 'is-ok' : 'is-pending')}>
                        {calc.overNonCash ? (
                            <>
                                <span>Non-tunai melebihi tagihan</span>
                                <strong>{formatCurrency(calc.nonCash - total)}</strong>
                            </>
                        ) : calc.paid + 0.5 >= total ? (
                            <>
                                <span>Kembalian</span>
                                <strong key={calc.change} className="anim-tick-in">{formatCurrency(calc.change)}</strong>
                            </>
                        ) : (
                            <>
                                <span>Kurang</span>
                                <strong>{formatCurrency(calc.remaining)}</strong>
                            </>
                        )}
                    </div>
                </div>
            </div>
        </Modal>
    );
};
