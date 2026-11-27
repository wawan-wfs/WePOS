import React from 'react';
import { Clock, Utensils, ShoppingBag, Bike, CreditCard, XCircle, PauseCircle } from 'lucide-react';
import { Drawer, Button, EmptyState } from '@/Components/ui';
import { formatCurrency, orderTypeLabel, timeAgo } from '@/lib/format';
import type { HeldOrder } from './types';

const typeIcon = { dine_in: <Utensils size={14} />, takeaway: <ShoppingBag size={14} />, delivery: <Bike size={14} /> } as const;

interface HeldOrdersDrawerProps {
    isOpen: boolean;
    onClose: () => void;
    orders: HeldOrder[];
    shiftOpen: boolean;
    busyId: number | null;
    onPay: (order: HeldOrder) => void;
    onCancel: (order: HeldOrder) => void;
}

export const HeldOrdersDrawer: React.FC<HeldOrdersDrawerProps> = ({ isOpen, onClose, orders, shiftOpen, busyId, onPay, onCancel }) => (
    <Drawer isOpen={isOpen} onClose={onClose} title={`Order tertunda (${orders.length})`} width={440}>
        {orders.length === 0 ? (
            <EmptyState icon={<PauseCircle size={30} />} title="Tidak ada order tertunda" description="Gunakan tombol Simpan di keranjang untuk menyimpan order dan membayarnya nanti." />
        ) : (
            <ul className="held-list">
                {orders.map((o, i) => (
                    <li key={o.id} className="held-order" style={{ ['--i' as string]: i } as React.CSSProperties}>
                        <div className="held-head">
                            <div>
                                <strong>{o.order_number}</strong>
                                <span>
                                    {typeIcon[o.order_type]} {orderTypeLabel[o.order_type]}
                                    {o.table_number ? ` · ${o.table_number}` : ''}
                                    {o.warehouse_id ? ` · Gudang #${o.warehouse_id}` : ''}
                                </span>
                            </div>
                            <em>{formatCurrency(o.total)}</em>
                        </div>
                        <p className="held-items">{o.items.map((it) => `${it.quantity}× ${it.name}`).join(', ')}</p>
                        <div className="held-foot">
                            <span>
                                <Clock size={12} /> {timeAgo(o.created_at)}
                                {o.customer ? ` · ${o.customer.name}` : ''}
                            </span>
                            <div className="flex gap-2">
                                <Button size="sm" variant="ghost" onClick={() => onCancel(o)} isLoading={busyId === o.id} leftIcon={<XCircle size={14} />}>
                                    Batal
                                </Button>
                                <Button size="sm" onClick={() => onPay(o)} disabled={!shiftOpen} leftIcon={<CreditCard size={14} />}>
                                    Bayar
                                </Button>
                            </div>
                        </div>
                    </li>
                ))}
            </ul>
        )}
    </Drawer>
);
