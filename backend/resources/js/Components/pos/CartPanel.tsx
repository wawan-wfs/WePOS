import React, { useState } from 'react';
import { Minus, Plus, Trash2, ShoppingCart, Users, LayoutGrid, Ticket, X, Pencil, CreditCard, PauseCircle, Store, ShoppingBag, Bike, Utensils, CheckCircle2 } from 'lucide-react';
import { Badge, Segmented, AnimatedNumber, Button, Kbd, cn } from '@/Components/ui';
import { ProductImage } from '@/Components/ProductImage';
import { formatCurrency } from '@/lib/format';
import { lineTotal, modifiersPerUnit, type Totals } from '@/lib/pricing';
import type { CartLine } from '@/hooks/usePosCart';
import type { DiscountOption, HeldOrder, OrderType, PosCustomer, SalesChannel } from './types';

interface DeliveryChannelMeta {
    enabled?: boolean;
    markup_pct?: number;
    commission_pct?: number;
}

const channelLabels: Record<SalesChannel, string> = {
    gofood: 'GoFood',
    grabfood: 'GrabFood',
    shopeefood: 'ShopeeFood',
};

interface CartPanelProps {
    lines: CartLine[];
    leaving: string[];
    totals: Totals;
    appendOrder?: HeldOrder | null;
    onCancelAppend?: () => void;
    onAppendSubmit?: () => void;
    orderType: OrderType;
    onOrderType: (t: OrderType) => void;
    salesChannel?: SalesChannel | null;
    onSalesChannel?: (ch: SalesChannel | null) => void;
    deliveryChannels?: Record<string, DeliveryChannelMeta>;
    customer: PosCustomer | null;
    onPickCustomer: () => void;
    loyaltyPoints: number;
    onLoyaltyPoints: (points: number) => void;
    loyaltyPointValue: number;
    tableName: string;
    onPickTable: () => void;
    voucher: DiscountOption | null;
    vouchers: DiscountOption[];
    onApplyVoucher: (code: string) => string | null;
    onRemoveVoucher: () => void;
    orderNotes: string;
    onOrderNotes: (v: string) => void;
    onInc: (key: string) => void;
    onDec: (key: string) => void;
    onRemove: (key: string) => void;
    onLineNotes: (key: string, notes: string) => void;
    onClear: () => void;
    onHold: () => void;
    onPay: () => void;
    shiftOpen: boolean;
    busy: boolean;
    cartIconRef?: React.RefObject<HTMLSpanElement | null>;
}

const typeOptions = [
    { value: 'dine_in' as const, label: 'Dine In', icon: <Utensils size={14} /> },
    { value: 'takeaway' as const, label: 'Take Away', icon: <ShoppingBag size={14} /> },
    { value: 'delivery' as const, label: 'Delivery', icon: <Bike size={14} /> },
];

export const CartPanel: React.FC<CartPanelProps> = ({
    lines,
    leaving,
    totals,
    appendOrder,
    onCancelAppend,
    onAppendSubmit,
    orderType,
    onOrderType,
    salesChannel = null,
    onSalesChannel,
    deliveryChannels,
    customer,
    onPickCustomer,
    loyaltyPoints,
    onLoyaltyPoints,
    loyaltyPointValue,
    tableName,
    onPickTable,
    voucher,
    vouchers,
    onApplyVoucher,
    onRemoveVoucher,
    orderNotes,
    onOrderNotes,
    onInc,
    onDec,
    onRemove,
    onLineNotes,
    onClear,
    onHold,
    onPay,
    shiftOpen,
    busy,
    cartIconRef,
}) => {
    const [code, setCode] = useState('');
    const [codeError, setCodeError] = useState('');
    const [editingNote, setEditingNote] = useState<string | null>(null);
    const [showNotes, setShowNotes] = useState(false);

    const apply = (value: string) => {
        const err = onApplyVoucher(value);
        setCodeError(err ?? '');
        if (!err) setCode('');
    };

    const empty = lines.length === 0;

    return (
        <div className="pos-cart-panel">
            {/* Header */}
            <div className="pos-cart-top">
                <div className="flex items-center justify-between">
                    <h2 className="pos-cart-heading">
                        <span ref={cartIconRef} className="pos-cart-icon">
                            <ShoppingCart size={20} />
                        </span>
                        {appendOrder ? `Tambah ke ${appendOrder.order_number}` : 'Keranjang'}
                        {totals.itemsCount > 0 && (
                            <Badge key={totals.itemsCount} variant="primary" className="anim-bump">
                                {totals.itemsCount}
                            </Badge>
                        )}
                    </h2>
                    {appendOrder && onCancelAppend ? (
                        <button type="button" className="pos-clear" onClick={onCancelAppend}>
                            <X size={14} /> Batal tambah
                        </button>
                    ) : !empty ? (
                        <button type="button" className="pos-clear" onClick={onClear}>
                            <Trash2 size={14} /> Kosongkan
                        </button>
                    ) : null}
                </div>

                {appendOrder ? (
                    <div className="rounded-lg border px-3 py-2 text-xs" style={{ borderColor: 'var(--color-primary-500)', background: 'var(--bg-subtle)' }}>
                        <strong>Mode Open Bill:</strong> item baru akan ditambahkan ke <strong>{appendOrder.order_number}</strong>
                        {appendOrder.table_number ? ` (${appendOrder.table_number})` : ''}.
                    </div>
                ) : (
                    <>
                        <Segmented options={typeOptions} value={orderType} onChange={onOrderType} size="sm" className="pos-type" />

                        {orderType === 'delivery' && onSalesChannel && (
                            <div className="pos-channel-pills">
                                <button
                                    type="button"
                                    onClick={() => onSalesChannel(null)}
                                    className={cn('pos-channel-pill', !salesChannel && 'is-active')}
                                >
                                    Reguler
                                </button>
                                {(['gofood', 'grabfood', 'shopeefood'] as SalesChannel[]).map((ch) => {
                                    const cfg = deliveryChannels?.[ch];
                                    if (cfg && cfg.enabled === false) return null;
                                    const markup = Number(cfg?.markup_pct ?? 0);
                                    const active = salesChannel === ch;
                                    return (
                                        <button
                                            key={ch}
                                            type="button"
                                            onClick={() => onSalesChannel(ch)}
                                            className={cn('pos-channel-pill', active && 'is-active')}
                                        >
                                            {channelLabels[ch]}
                                            {markup > 0 ? ` +${markup}%` : ''}
                                        </button>
                                    );
                                })}
                            </div>
                        )}

                <div className="pos-pickers">
                    <button type="button" className={cn('pos-picker', customer && 'is-set')} onClick={onPickCustomer}>
                        <Users size={15} />
                        <span className="truncate">{customer ? customer.name : 'Pelanggan'}</span>
                        {customer && typeof customer.loyalty_points === 'number' && <em>{customer.loyalty_points} poin</em>}
                    </button>
                    {orderType === 'dine_in' && (
                        <button type="button" className={cn('pos-picker', tableName && 'is-set')} onClick={onPickTable}>
                            <LayoutGrid size={15} />
                            <span className="truncate">{tableName || 'Pilih meja'}</span>
                        </button>
                    )}
                </div>

                {customer && loyaltyPointValue > 0 && (customer.loyalty_points ?? 0) > 0 && (
                    <div className="pos-loyalty">
                        <label htmlFor="pos-loyalty-points">Tukar poin</label>
                        <input
                            id="pos-loyalty-points"
                            type="number"
                            inputMode="numeric"
                            min={0}
                            max={customer.loyalty_points}
                            step={1}
                            value={loyaltyPoints || ''}
                            placeholder={`maks ${customer.loyalty_points}`}
                            onChange={(e) => {
                                const raw = Math.trunc(Number(e.target.value));
                                onLoyaltyPoints(Number.isFinite(raw) ? Math.min(Math.max(raw, 0), customer.loyalty_points ?? 0) : 0);
                            }}
                        />
                        <span className="pos-loyalty-value">
                            {totals.loyaltyDiscount > 0 ? `−${formatCurrency(totals.loyaltyDiscount)}` : `1 poin = ${formatCurrency(loyaltyPointValue)}`}
                        </span>
                    </div>
                )}
                    </>
                )}
            </div>

            {/* Lines */}
            <div className="pos-cart-lines">
                {empty ? (
                    <div className="pos-cart-empty">
                        <div className="pos-cart-empty-icon">
                            <ShoppingCart size={34} />
                        </div>
                        <p className="pos-cart-empty-title">Keranjang kosong</p>
                        <p className="pos-cart-empty-sub">Ketuk produk untuk menambahkan, atau scan barcode.</p>
                    </div>
                ) : (
                    <ul className="pos-lines">
                        {lines.map((line) => {
                            const unit = Number(line.unit_price) + modifiersPerUnit(line.modifiers);
                            const isLeaving = leaving.includes(line.key);
                            return (
                                <li key={line.key} className={cn('pos-line', isLeaving && 'is-leaving')}>
                                    <div className="pos-line-main">
                                        <div className="pos-line-thumb">
                                            <ProductImage src={line.product.image} name={line.product.name} size="sm" />
                                        </div>
                                        <div className="pos-line-info">
                                            <h4>
                                                {line.product.name}
                                                {line.variant ? <span className="ml-1 text-xs font-normal text-muted">({line.variant.name})</span> : null}
                                            </h4>
                                            <p>
                                                {formatCurrency(unit)} <span>× {line.quantity}</span>
                                            </p>
                                            {line.modifiers.length > 0 && (
                                                <div className="pos-line-mods">
                                                    {line.modifiers.map((m) => (
                                                        <span key={m.modifier_option_id}>{m.name.split(': ')[1] ?? m.name}</span>
                                                    ))}
                                                </div>
                                            )}
                                            {line.notes && editingNote !== line.key && <p className="pos-line-note">“{line.notes}”</p>}
                                        </div>
                                        <div className="pos-line-total">
                                            <strong key={line.pulse} className="anim-tick-in">{formatCurrency(lineTotal({ ...line, discount: 0 }))}</strong>
                                        </div>
                                    </div>

                                    {editingNote === line.key && (
                                        <input
                                            autoFocus
                                            className="input pos-line-note-input"
                                            placeholder="Catatan untuk dapur…"
                                            defaultValue={line.notes ?? ''}
                                            maxLength={200}
                                            onBlur={(e) => {
                                                onLineNotes(line.key, e.target.value.trim());
                                                setEditingNote(null);
                                            }}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter' || e.key === 'Escape') (e.target as HTMLInputElement).blur();
                                            }}
                                        />
                                    )}

                                    <div className="pos-line-actions">
                                        <div className="pos-qty pos-qty-sm">
                                            <button type="button" onClick={() => onDec(line.key)} aria-label={`Kurangi ${line.product.name}`}>
                                                <Minus size={14} />
                                            </button>
                                            <span key={line.pulse} className="anim-bump">{line.quantity}</span>
                                            <button type="button" onClick={() => onInc(line.key)} aria-label={`Tambah ${line.product.name}`}>
                                                <Plus size={14} />
                                            </button>
                                        </div>
                                        <button type="button" className="pos-line-btn" onClick={() => setEditingNote(line.key)} aria-label="Catatan">
                                            <Pencil size={14} /> Catatan
                                        </button>
                                        <button type="button" className="pos-line-btn is-danger" onClick={() => onRemove(line.key)} aria-label={`Hapus ${line.product.name}`}>
                                            <Trash2 size={14} />
                                        </button>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>

            {/* Voucher + notes + summary */}
            <div className="pos-cart-bottom">
                {!empty && (
                    <>
                        {voucher ? (
                            <div className={cn('pos-voucher is-applied', !totals.voucherApplies && 'is-inactive')}>
                                <CheckCircle2 size={16} />
                                <div style={{ minWidth: 0, flex: 1 }}>
                                    <strong>{voucher.code}</strong>
                                    <span>
                                        {totals.voucherApplies
                                            ? voucher.type === 'percentage'
                                                ? `${voucher.value}%`
                                                : formatCurrency(voucher.value)
                                            : `min. ${formatCurrency(voucher.min_order_amount ?? 0)}`}
                                    </span>
                                </div>
                                <button type="button" onClick={onRemoveVoucher} aria-label="Hapus voucher">
                                    <X size={14} />
                                </button>
                            </div>
                        ) : (
                            <div>
                                <div className="pos-voucher-input">
                                    <Ticket size={15} />
                                    <input
                                        id="pos-voucher-code"
                                        name="voucher_code"
                                        value={code}
                                        placeholder="Kode voucher"
                                        onChange={(e) => {
                                            setCode(e.target.value.toUpperCase());
                                            setCodeError('');
                                        }}
                                        onKeyDown={(e) => e.key === 'Enter' && apply(code)}
                                    />
                                    <button type="button" onClick={() => apply(code)} disabled={!code.trim()}>
                                        Pakai
                                    </button>
                                </div>
                                {codeError && <p className="form-error anim-fade-down">{codeError}</p>}
                                {vouchers.length > 0 && (
                                    <div className="pos-voucher-chips hide-scrollbar">
                                        {vouchers.slice(0, 6).map((v) => (
                                            <button key={v.id} type="button" onClick={() => apply(v.code)} title={v.name}>
                                                {v.code}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}

                        <button type="button" className="pos-notes-toggle" onClick={() => setShowNotes((s) => !s)}>
                            <Pencil size={13} /> {orderNotes ? 'Catatan order: ' + orderNotes.slice(0, 28) + (orderNotes.length > 28 ? '…' : '') : 'Tambah catatan order'}
                        </button>
                        {showNotes && (
                            <input
                                className="input anim-fade-down"
                                autoFocus
                                placeholder="Catatan untuk seluruh order…"
                                value={orderNotes}
                                maxLength={300}
                                onChange={(e) => onOrderNotes(e.target.value)}
                            />
                        )}
                    </>
                )}

                <div className="pos-summary">
                    {orderType === 'delivery' && salesChannel && (
                        <div className="pos-summary-row is-info">
                            <span>Channel {channelLabels[salesChannel]}</span>
                            <span>
                                {Number(deliveryChannels?.[salesChannel]?.markup_pct ?? 0) > 0
                                    ? `Markup +${deliveryChannels?.[salesChannel]?.markup_pct}%`
                                    : 'Harga Channel'}
                            </span>
                        </div>
                    )}
                    <div className="pos-summary-row">
                        <span>Subtotal</span>
                        <span>{formatCurrency(totals.subtotal)}</span>
                    </div>
                    {totals.discountAmount > 0 && (
                        <div className="pos-summary-row is-discount anim-fade-down">
                            <span>
                                {voucher
                                    ? `Diskon (${voucher.code})`
                                    : totals.appliedPromo?.name
                                      ? `Promo otomatis (${totals.appliedPromo.name})`
                                      : 'Diskon'}
                            </span>
                            <span>−{formatCurrency(totals.discountAmount)}</span>
                        </div>
                    )}
                    {totals.loyaltyDiscount > 0 && (
                        <div className="pos-summary-row is-discount anim-fade-down">
                            <span>Tukar poin ({totals.loyaltyPointsUsed})</span>
                            <span>−{formatCurrency(totals.loyaltyDiscount)}</span>
                        </div>
                    )}
                    {totals.serviceCharge > 0 && (
                        <div className="pos-summary-row anim-fade-down">
                            <span>Service ({totals.serviceChargeRate}%)</span>
                            <span>{formatCurrency(totals.serviceCharge)}</span>
                        </div>
                    )}
                    {totals.tax > 0 && (
                        <div className={cn('pos-summary-row anim-fade-down', totals.taxInclusive && 'is-info')}>
                            <span>{totals.taxInclusive ? `Termasuk pajak (${totals.taxRate}%)` : `Pajak (${totals.taxRate}%)`}</span>
                            <span>{formatCurrency(totals.tax)}</span>
                        </div>
                    )}
                    <div className="pos-summary-total">
                        <span>Total</span>
                        <AnimatedNumber value={totals.total} format={formatCurrency} duration={450} />
                    </div>
                </div>

                {appendOrder ? (
                    <div className="pos-actions">
                        <Button variant="secondary" size="lg" onClick={onCancelAppend} disabled={busy}>
                            Batal
                        </Button>
                        <Button size="lg" className="pos-pay-btn" onClick={onAppendSubmit} disabled={empty || !shiftOpen || busy} isLoading={busy}>
                            <Plus size={18} /> Simpan ke Bill
                        </Button>
                    </div>
                ) : (
                    <div className="pos-actions">
                        <Button variant="secondary" size="lg" onClick={onHold} disabled={empty || !shiftOpen || busy} title="Simpan order tanpa bayar (F8)">
                            <PauseCircle size={18} /> Simpan
                        </Button>
                        <Button size="lg" className="pos-pay-btn" onClick={onPay} disabled={empty || !shiftOpen || busy} title="Bayar (F9)">
                            <CreditCard size={18} /> Bayar <Kbd className="pos-kbd">F9</Kbd>
                        </Button>
                    </div>
                )}
                {!shiftOpen && (
                    <p className="pos-shift-warning">
                        <Store size={13} /> Buka shift terlebih dahulu untuk bertransaksi
                    </p>
                )}
            </div>
        </div>
    );
};
