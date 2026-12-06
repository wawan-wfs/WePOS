import React, { useEffect, useState } from 'react';
import { Printer, Plus, MessageCircle } from 'lucide-react';
import { Modal, Button, Input, SuccessCheck, AnimatedNumber } from '@/Components/ui';
import { formatCurrency, paymentMethodLabel } from '@/lib/format';
import { buildWhatsAppReceiptUrl } from '@/lib/whatsapp';
import type { PaidSummary } from './types';

/** Success screen after a payment: check animation, change due, receipt and WhatsApp actions. */
export const PaidModal: React.FC<{
    summary: PaidSummary | null;
    storeName: string;
    onNew: () => void;
    onPrint: (orderId: number) => void;
}> = ({ summary, storeName, onNew, onPrint }) => {
    const [waPhone, setWaPhone] = useState('');

    useEffect(() => {
        setWaPhone(summary?.customerPhone ?? '');
    }, [summary?.orderId, summary?.customerPhone]);

    const waHref = summary
        ? buildWhatsAppReceiptUrl(
              {
                  storeName,
                  orderNumber: summary.orderNumber,
                  tableNumber: summary.tableNumber,
                  items: summary.items,
                  total: summary.total,
                  paidAmount: summary.tendered,
                  changeAmount: summary.change,
                  paymentMethods: summary.methods,
              },
              waPhone
          )
        : '#';

    return (
        <Modal isOpen={!!summary} onClose={onNew} size="sm" hideClose closeOnBackdrop={false}>
            {summary && (
                <div className="paid-modal">
                    <SuccessCheck />
                    <h3>Pembayaran berhasil</h3>
                    <p className="paid-order">{summary.orderNumber}</p>

                    <div className="paid-lines">
                        <div>
                            <span>Total</span>
                            <strong>{formatCurrency(summary.total)}</strong>
                        </div>
                        <div>
                            <span>{summary.methods.map((m) => paymentMethodLabel[m] ?? m).join(' + ')}</span>
                            <strong>{formatCurrency(summary.tendered)}</strong>
                        </div>
                    </div>

                    {summary.change > 0 && (
                        <div className="paid-change anim-pop">
                            <span>Kembalian</span>
                            <strong>
                                <AnimatedNumber value={summary.change} format={formatCurrency} duration={700} />
                            </strong>
                        </div>
                    )}

                    <div className="mt-4 text-left">
                        <Input
                            label="WhatsApp pelanggan (opsional)"
                            type="tel"
                            inputMode="tel"
                            placeholder="08xx xxxx xxxx"
                            value={waPhone}
                            onChange={(e) => setWaPhone(e.target.value)}
                        />
                    </div>

                    <div className="flex flex-wrap gap-2" style={{ marginTop: 12 }}>
                        <Button variant="secondary" className="flex-1" leftIcon={<Printer size={17} />} onClick={() => onPrint(summary.orderId)}>
                            Struk
                        </Button>
                        <a href={waHref} target="_blank" rel="noopener noreferrer" className="flex-1">
                            <Button type="button" variant="secondary" className="w-full" leftIcon={<MessageCircle size={17} />}>
                                WhatsApp
                            </Button>
                        </a>
                        <Button className="w-full" leftIcon={<Plus size={18} />} onClick={onNew} autoFocus>
                            Order baru
                        </Button>
                    </div>
                </div>
            )}
        </Modal>
    );
};
