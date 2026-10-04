import React from 'react';
import { Printer, Plus } from 'lucide-react';
import { Modal, Button, SuccessCheck, Confetti, AnimatedNumber } from '@/Components/ui';
import { formatCurrency, paymentMethodLabel } from '@/lib/format';
import type { PaidSummary } from './types';

/** Success screen after a payment: check animation, confetti, change due, receipt actions. */
export const PaidModal: React.FC<{ summary: PaidSummary | null; onNew: () => void; onPrint: (orderId: number) => void }> = ({ summary, onNew, onPrint }) => (
    <>
        <Confetti active={!!summary} pieces={summary && summary.change > 0 ? 80 : 50} />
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

                    <div className="flex gap-3" style={{ marginTop: 20 }}>
                        <Button variant="secondary" className="flex-1" leftIcon={<Printer size={18} />} onClick={() => onPrint(summary.orderId)}>
                            Cetak struk
                        </Button>
                        <Button className="flex-1" leftIcon={<Plus size={18} />} onClick={onNew} autoFocus>
                            Order baru
                        </Button>
                    </div>
                </div>
            )}
        </Modal>
    </>
);
