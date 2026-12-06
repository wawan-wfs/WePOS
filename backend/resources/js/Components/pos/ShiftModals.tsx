import React, { useEffect, useState } from 'react';
import { Play, Power, ArrowDownToLine, ArrowUpFromLine, Clock, Wallet, Calculator, Printer, EyeOff } from 'lucide-react';
import { Modal, Button, Input, Segmented, SkeletonText, AnimatedNumber, SuccessCheck, cn } from '@/Components/ui';
import { apiRequest } from '@/lib/api';
import { formatCurrency, formatNumber, formatTime } from '@/lib/format';

const digits = (v: string) => v.replace(/\D/g, '').slice(0, 11);
const money = (v: string) => (v ? formatNumber(Number(v)) : '');

/* ---------- Open shift ---------- */
export const OpenShiftModal: React.FC<{ isOpen: boolean; onBack: () => void; onOpened: () => void }> = ({ isOpen, onBack, onOpened }) => {
    const [cash, setCash] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const submit = async () => {
        if (cash === '') return;
        setBusy(true);
        setError('');
        const res = await apiRequest('/shifts/open', 'POST', { opening_cash: Number(cash) });
        setBusy(false);
        if (!res.ok) return setError(res.error ?? 'Gagal membuka shift');
        onOpened();
    };

    return (
        <Modal isOpen={isOpen} onClose={onBack} title="Buka Shift" size="sm" closeOnBackdrop={false}>
            <div className="shift-modal">
                <div className="shift-modal-icon is-primary anim-pop">
                    <Clock size={30} />
                </div>
                <h3>Mulai shift baru</h3>
                <p>Hitung uang di laci kasir lalu masukkan sebagai kas awal.</p>

                {error && <div className="pay-error anim-shake">{error}</div>}

                <div className="pay-amount" style={{ width: '100%', textAlign: 'left' }}>
                    <span>Kas awal (Rp)</span>
                    <input autoFocus inputMode="numeric" placeholder="0" value={money(cash)} onChange={(e) => setCash(digits(e.target.value))} onKeyDown={(e) => e.key === 'Enter' && submit()} />
                </div>
                <div className="pay-suggest" style={{ width: '100%' }}>
                    {[100000, 200000, 300000, 500000].map((a) => (
                        <button key={a} type="button" className={cn(Number(cash) === a && 'is-active')} onClick={() => setCash(String(a))}>
                            {formatNumber(a)}
                        </button>
                    ))}
                </div>

                <Button size="lg" className="w-full" onClick={submit} isLoading={busy} disabled={cash === ''} leftIcon={<Play size={18} />}>
                    Buka shift
                </Button>
                <Button variant="ghost" className="w-full" onClick={onBack}>
                    Kembali ke dashboard
                </Button>
            </div>
        </Modal>
    );
};

/* ---------- Close shift ---------- */
interface ShiftStats {
    total_orders: number;
    completed_orders: number;
    total_sales: number;
    cash_sales: number | null;
    cash_in: number;
    cash_out: number;
    expected_cash: number | null;
}

interface ShiftInfo {
    id: number;
    opened_at: string;
    opening_cash: number;
}

export interface ClosedSummary {
    shiftId?: number;
    expected: number;
    actual: number;
    difference: number;
    sales: number;
    orders: number;
}

const DENOMINATIONS = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100];

export const CloseShiftModal: React.FC<{ isOpen: boolean; blindClose?: boolean; onClose: () => void; onClosed: (summary: ClosedSummary) => void }> = ({
    isOpen,
    blindClose: initialBlind = false,
    onClose,
    onClosed,
}) => {
    const [cash, setCash] = useState('');
    const [notes, setNotes] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    const [stats, setStats] = useState<ShiftStats | null>(null);
    const [shift, setShift] = useState<ShiftInfo | null>(null);
    const [blindClose, setBlindClose] = useState(initialBlind);
    const [showCalc, setShowCalc] = useState(false);
    const [denomCounts, setDenomCounts] = useState<Record<number, number>>({});

    useEffect(() => {
        if (!isOpen) return;
        setCash('');
        setNotes('');
        setError('');
        setStats(null);
        setBlindClose(initialBlind);
        setShowCalc(false);
        setDenomCounts({});
        setLoading(true);
        apiRequest<{ shift: ShiftInfo | null; stats?: ShiftStats; blind_close?: boolean }>('/shifts/current').then((res) => {
            setLoading(false);
            if (res.ok) {
                setShift(res.data.shift ?? null);
                setStats(res.data.stats ?? null);
                setBlindClose(Boolean(res.data.blind_close ?? initialBlind));
            }
        });
    }, [isOpen, initialBlind]);

    const updateDenom = (denom: number, raw: string) => {
        const count = Math.max(0, Math.trunc(Number(raw.replace(/\D/g, '')) || 0));
        const next = { ...denomCounts, [denom]: count };
        setDenomCounts(next);
        const total = DENOMINATIONS.reduce((sum, d) => sum + d * (next[d] ?? 0), 0);
        setCash(String(total));
    };

    const isMasked = blindClose || stats?.expected_cash === null;
    const expected = Number(stats?.expected_cash ?? 0);
    const diff = isMasked || cash === '' ? null : Number(cash) - expected;

    const submit = async () => {
        if (cash === '') return;
        setBusy(true);
        setError('');
        const res = await apiRequest<{ shift: { id: number; expected_cash: number } }>('/shifts/close', 'POST', { closing_cash: Number(cash), notes: notes.trim() || null });
        setBusy(false);
        if (!res.ok) return setError(res.error ?? 'Gagal menutup shift');
        const exp = Number(res.data.shift?.expected_cash ?? expected);
        onClosed({
            shiftId: res.data.shift?.id ?? shift?.id,
            expected: exp,
            actual: Number(cash),
            difference: Number(cash) - exp,
            sales: Number(stats?.total_sales ?? 0),
            orders: stats?.completed_orders ?? 0,
        });
    };

    return (
        <Modal isOpen={isOpen} onClose={() => !busy && onClose()} title="Tutup Shift" size="md">
            <div className="space-y-4">
                {loading ? (
                    <SkeletonText lines={4} />
                ) : (
                    stats && (
                        isMasked ? (
                            <div className="rounded-xl border p-3.5 flex items-start gap-3" style={{ borderColor: 'var(--border-subtle)', background: 'var(--bg-subtle)' }}>
                                <EyeOff size={18} style={{ color: 'var(--color-primary-500)', flexShrink: 0, marginTop: 2 }} />
                                <div className="text-sm">
                                    <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>Mode Blind Shift Close Aktif</p>
                                    <p className="text-xs text-muted mt-0.5">
                                        Hitung uang fisik di laci secara akurat tanpa melihat target kas. Selisih kas akan ditampilkan setelah shift ditutup. ({stats.total_orders} order · sejak {shift ? formatTime(shift.opened_at) : '-'})
                                    </p>
                                </div>
                            </div>
                        ) : (
                            <div className="shift-stats">
                                <div>
                                    <span>Penjualan</span>
                                    <strong>{formatCurrency(stats.total_sales)}</strong>
                                    <small>{stats.total_orders} order</small>
                                </div>
                                <div>
                                    <span>Tunai masuk</span>
                                    <strong>{formatCurrency(stats.cash_sales ?? 0)}</strong>
                                    <small>Kas awal {formatCurrency(shift?.opening_cash ?? 0)}</small>
                                </div>
                                <div>
                                    <span>Kas masuk/keluar</span>
                                    <strong>
                                        +{formatCurrency(stats.cash_in)} / −{formatCurrency(stats.cash_out)}
                                    </strong>
                                    <small>sejak {shift ? formatTime(shift.opened_at) : '-'}</small>
                                </div>
                                <div className="is-expected">
                                    <span>Seharusnya di laci</span>
                                    <strong>
                                        <AnimatedNumber value={expected} format={formatCurrency} duration={500} />
                                    </strong>
                                    <small>kas awal + tunai + masuk − keluar</small>
                                </div>
                            </div>
                        )
                    )
                )}

                {error && <div className="pay-error anim-shake">{error}</div>}

                <div className="pay-amount">
                    <div className="flex items-center justify-between mb-1">
                        <span>Uang di laci saat ini (Rp)</span>
                        <button
                            type="button"
                            className="text-xs font-medium inline-flex items-center gap-1"
                            style={{ color: 'var(--color-primary-500)' }}
                            onClick={() => setShowCalc((v) => !v)}
                        >
                            <Calculator size={13} /> {showCalc ? 'Tutup kalkulator pecahan' : 'Hitung pecahan'}
                        </button>
                    </div>
                    <input inputMode="numeric" placeholder="0" value={money(cash)} onChange={(e) => setCash(digits(e.target.value))} autoFocus />
                </div>

                {showCalc && (
                    <div className="rounded-xl border p-3 grid grid-cols-2 sm:grid-cols-5 gap-2" style={{ borderColor: 'var(--border-subtle)', background: 'var(--bg-subtle)' }}>
                        {DENOMINATIONS.map((d) => (
                            <label key={d} className="text-xs space-y-1">
                                <span className="block font-medium text-muted">Rp {formatNumber(d)}</span>
                                <input
                                    type="number"
                                    min={0}
                                    inputMode="numeric"
                                    placeholder="0"
                                    className="input py-1 px-2 text-sm tabular-nums"
                                    value={denomCounts[d] || ''}
                                    onChange={(e) => updateDenom(d, e.target.value)}
                                />
                            </label>
                        ))}
                    </div>
                )}

                {diff !== null && (
                    <div className={cn('shift-diff anim-fade-down', diff === 0 ? 'is-ok' : diff > 0 ? 'is-over' : 'is-short')}>
                        <span>{diff === 0 ? 'Pas — kas sesuai' : diff > 0 ? 'Kas lebih' : 'Kas kurang'}</span>
                        <strong>
                            {diff > 0 ? '+' : ''}
                            {formatCurrency(diff)}
                        </strong>
                    </div>
                )}

                <Input label="Catatan (opsional)" value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="mis. selisih karena kembalian" />

                <div className="flex gap-3">
                    <Button variant="secondary" className="flex-1" onClick={onClose} disabled={busy}>
                        Batal
                    </Button>
                    <Button variant="danger" className="flex-1" onClick={submit} isLoading={busy} disabled={cash === ''} leftIcon={<Power size={18} />}>
                        Tutup shift
                    </Button>
                </div>
            </div>
        </Modal>
    );
};

/* ---------- After closing ---------- */
export const ShiftClosedModal: React.FC<{ summary: ClosedSummary | null; onDone: () => void }> = ({ summary, onDone }) => (
    <Modal isOpen={!!summary} onClose={onDone} size="sm" hideClose closeOnBackdrop={false}>
        {summary && (
            <div className="shift-modal">
                <SuccessCheck color="#8b5cf6" />
                <h3>Shift ditutup</h3>
                <div className="shift-closed-grid">
                    <div>
                        <span>Seharusnya</span>
                        <strong>{formatCurrency(summary.expected)}</strong>
                    </div>
                    <div>
                        <span>Aktual</span>
                        <strong>{formatCurrency(summary.actual)}</strong>
                    </div>
                </div>
                <div className={cn('shift-diff', summary.difference === 0 ? 'is-ok' : summary.difference > 0 ? 'is-over' : 'is-short')}>
                    <span>{summary.difference === 0 ? 'Pas!' : summary.difference > 0 ? 'Lebih' : 'Kurang'}</span>
                    <strong>
                        {summary.difference > 0 ? '+' : ''}
                        {formatCurrency(summary.difference)}
                    </strong>
                </div>
                <p className="text-xs text-muted">
                    {summary.orders} transaksi · penjualan {formatCurrency(summary.sales)}
                </p>
                {summary.shiftId && (
                    <Button
                        variant="secondary"
                        className="w-full"
                        leftIcon={<Printer size={17} />}
                        onClick={() => window.open(`/shifts/${summary.shiftId}/report?print=1`, '_blank', 'width=440,height=720')}
                    >
                        Cetak Z-Report
                    </Button>
                )}
                <Button className="w-full" size="lg" onClick={onDone}>
                    Kembali ke dashboard
                </Button>
            </div>
        )}
    </Modal>
);

/* ---------- Cash in / out ---------- */
export const CashLogModal: React.FC<{ isOpen: boolean; onClose: () => void; onSaved: () => void }> = ({ isOpen, onClose, onSaved }) => {
    const [type, setType] = useState<'cash_in' | 'cash_out'>('cash_out');
    const [amount, setAmount] = useState('');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (isOpen) {
            setType('cash_out');
            setAmount('');
            setReason('');
            setError('');
        }
    }, [isOpen]);

    const submit = async () => {
        if (!amount || !reason.trim()) {
            setError('Jumlah dan alasan wajib diisi');
            return;
        }
        setBusy(true);
        const res = await apiRequest('/shifts/cash-log', 'POST', { type, amount: Number(amount), reason: reason.trim() });
        setBusy(false);
        if (!res.ok) return setError(res.error ?? 'Gagal menyimpan');
        onSaved();
        onClose();
    };

    return (
        <Modal isOpen={isOpen} onClose={onClose} title="Kas Masuk / Keluar" size="sm">
            <div className="space-y-4">
                <Segmented
                    value={type}
                    onChange={setType}
                    options={[
                        { value: 'cash_out', label: 'Kas keluar', icon: <ArrowUpFromLine size={15} /> },
                        { value: 'cash_in', label: 'Kas masuk', icon: <ArrowDownToLine size={15} /> },
                    ]}
                />
                {error && <div className="pay-error anim-shake">{error}</div>}
                <div className="pay-amount">
                    <span>
                        <Wallet size={13} style={{ display: 'inline', verticalAlign: '-2px' }} /> Jumlah (Rp)
                    </span>
                    <input inputMode="numeric" placeholder="0" value={money(amount)} onChange={(e) => setAmount(digits(e.target.value))} autoFocus />
                </div>
                <Input label="Alasan" value={reason} onChange={(e) => setReason(e.target.value)} placeholder={type === 'cash_out' ? 'mis. beli es batu' : 'mis. tambah uang kembalian'} />
                <Button className="w-full" size="lg" onClick={submit} isLoading={busy}>
                    Simpan
                </Button>
            </div>
        </Modal>
    );
};
