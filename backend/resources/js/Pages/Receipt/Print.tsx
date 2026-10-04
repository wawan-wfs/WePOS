import React, { useEffect } from 'react';
import { Head } from '@inertiajs/react';
import type { Order, Store } from '@/types';

interface ReceiptPrintProps {
    order: Order;
    store: Store;
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

export default function ReceiptPrint({ order, store }: ReceiptPrintProps) {
    useEffect(() => {
        // Auto print when page loads
        const timer = setTimeout(() => {
            window.print();
        }, 500);
        return () => clearTimeout(timer);
    }, []);

    const paymentMethodLabels: Record<string, string> = {
        cash: 'Tunai',
        card: 'Kartu',
        transfer: 'Transfer',
        qris: 'QRIS',
    };

    return (
        <>
            <Head title={`Struk ${order.order_number}`} />

            <style>{`
                * {
                    box-sizing: border-box;
                }
                html, body {
                    margin: 0;
                    padding: 0;
                    height: auto;
                }
                @media print {
                    @page {
                        size: 80mm auto;
                        margin: 0;
                    }
                    html, body {
                        width: 80mm;
                        margin: 0 !important;
                        padding: 0 !important;
                        background: white !important;
                        height: auto !important;
                        overflow: visible !important;
                    }
                    .no-print {
                        display: none !important;
                    }
                    .receipt-container {
                        width: 80mm !important;
                        margin: 0 !important;
                        padding: 5mm !important;
                        box-shadow: none !important;
                        page-break-after: avoid;
                        page-break-inside: avoid;
                    }
                }
                @media screen {
                    body {
                        background: #f5f5f5;
                    }
                }
            `}</style>

            <div className="no-print" style={{
                position: 'fixed',
                top: '20px',
                right: '20px',
                zIndex: 1000
            }}>
                <button
                    onClick={() => window.print()}
                    style={{
                        padding: '12px 24px',
                        background: '#6366f1',
                        color: 'white',
                        border: 'none',
                        borderRadius: '8px',
                        cursor: 'pointer',
                        fontWeight: 'bold',
                        marginRight: '10px'
                    }}
                >
                    🖨️ Print
                </button>
                <button
                    onClick={() => window.close()}
                    style={{
                        padding: '12px 24px',
                        background: '#6b7280',
                        color: 'white',
                        border: 'none',
                        borderRadius: '8px',
                        cursor: 'pointer'
                    }}
                >
                    Tutup
                </button>
            </div>

            <div
                className="receipt-container"
                style={{
                    width: '80mm',
                    margin: '20px auto',
                    padding: '10mm',
                    background: 'white',
                    color: '#000000',
                    fontFamily: 'Courier New, monospace',
                    fontSize: '12px',
                    lineHeight: '1.4',
                    boxShadow: '0 2px 10px rgba(0,0,0,0.1)'
                }}
            >
                {/* Header */}
                <div style={{ textAlign: 'center', marginBottom: '10px' }}>
                    {/* Logo */}
                    {store?.logo ? (
                        <img
                            src={store.logo}
                            alt={store.name}
                            style={{
                                width: '60px',
                                height: '60px',
                                objectFit: 'contain',
                                margin: '0 auto 10px auto',
                                display: 'block',
                            }}
                        />
                    ) : (
                        <div
                            style={{
                                width: '50px',
                                height: '50px',
                                borderRadius: '10px',
                                background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                margin: '0 auto 10px auto',
                            }}
                        >
                            <span style={{ color: 'white', fontWeight: 'bold', fontSize: '20px' }}>
                                {store?.name?.charAt(0)?.toUpperCase() || 'W'}
                            </span>
                        </div>
                    )}

                    <h2 style={{ margin: '0 0 5px 0', fontSize: '16px', fontWeight: 'bold', color: '#000' }}>
                        {store?.name || 'Toko'}
                    </h2>
                    {store?.address && (
                        <p style={{ margin: '0', fontSize: '10px', color: '#333' }}>
                            {store.address}
                        </p>
                    )}
                    {store?.phone && (
                        <p style={{ margin: '0', fontSize: '10px', color: '#333' }}>
                            Tel: {store.phone}
                        </p>
                    )}
                    {store?.receipt_header && (
                        <p style={{ margin: '5px 0 0 0', fontSize: '10px', color: '#000' }}>
                            {store.receipt_header}
                        </p>
                    )}
                </div>

                <div style={{ borderTop: '1px dashed #000', margin: '10px 0' }} />

                {/* Order Info */}
                <div style={{ fontSize: '11px', marginBottom: '10px', color: '#000' }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                        <span>No:</span>
                        <span style={{ fontWeight: 'bold' }}>{order?.order_number || '-'}</span>
                    </div>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                        <span>Tanggal:</span>
                        <span>{order?.created_at ? new Date(order.created_at).toLocaleString('id-ID') : '-'}</span>
                    </div>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                        <span>Kasir:</span>
                        <span>{order?.user?.name || '-'}</span>
                    </div>
                    {order?.customer && (
                        <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                            <span>Pelanggan:</span>
                            <span>{order.customer.name}</span>
                        </div>
                    )}
                    {order?.table_number && (
                        <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                            <span>Meja:</span>
                            <span>{order.table_number}</span>
                        </div>
                    )}
                </div>

                <div style={{ borderTop: '1px dashed #000', margin: '10px 0' }} />

                {/* Items */}
                <div style={{ marginBottom: '10px', color: '#000' }}>
                    {order?.items?.map((item: any, idx: number) => (
                        <div key={idx} style={{ marginBottom: '8px' }}>
                            <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                                <span style={{ flex: 1, fontWeight: 'bold', color: '#000' }}>{item.name || '-'}</span>
                            </div>
                            <div style={{ display: 'flex', justifyContent: 'space-between', paddingLeft: '10px', color: '#000' }}>
                                <span>{item.quantity || 0} x {formatCurrency(Number(item.unit_price) || 0)}</span>
                                <span>{formatCurrency(Number(item.subtotal) || 0)}</span>
                            </div>
                            {/* Modifiers */}
                            {item.modifiers && item.modifiers.length > 0 && (
                                <div style={{ paddingLeft: '15px', fontSize: '10px', color: '#333' }}>
                                    {item.modifiers.map((mod: any, modIdx: number) => (
                                        <div key={modIdx} style={{ display: 'flex', justifyContent: 'space-between' }}>
                                            <span>+ {mod.name}</span>
                                            <span>{Number(mod.price) > 0 ? `+${formatCurrency(Number(mod.price))}` : ''}</span>
                                        </div>
                                    ))}
                                </div>
                            )}
                            {item.notes && (
                                <div style={{ paddingLeft: '10px', fontSize: '10px', color: '#555', fontStyle: 'italic' }}>
                                    Note: {item.notes}
                                </div>
                            )}
                        </div>
                    ))}
                </div>

                <div style={{ borderTop: '1px dashed #000', margin: '10px 0' }} />

                {/* Totals */}
                <div style={{ marginBottom: '10px', color: '#000' }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                        <span>Subtotal</span>
                        <span>{formatCurrency(Number(order?.subtotal) || 0)}</span>
                    </div>
                    {Number(order?.discount_amount) > 0 && (
                        <div style={{ display: 'flex', justifyContent: 'space-between', color: '#16a34a' }}>
                            <span>Diskon</span>
                            <span>-{formatCurrency(Number(order.discount_amount))}</span>
                        </div>
                    )}
                    {Number(order?.tax_amount) > 0 && (
                        <div style={{ display: 'flex', justifyContent: 'space-between', color: '#000' }}>
                            <span>{Math.abs(Number(order.subtotal) - Number(order.discount_amount || 0) + Number(order.tax_amount) + Number(order.service_charge || 0) - Number(order.total)) > 1 ? 'Pajak (sudah termasuk)' : 'Pajak'}</span>
                            <span>{formatCurrency(Number(order.tax_amount))}</span>
                        </div>
                    )}
                    {Number(order?.service_charge) > 0 && (
                        <div style={{ display: 'flex', justifyContent: 'space-between', color: '#000' }}>
                            <span>Service</span>
                            <span>{formatCurrency(Number(order.service_charge))}</span>
                        </div>
                    )}
                    <div style={{
                        display: 'flex',
                        justifyContent: 'space-between',
                        fontWeight: 'bold',
                        fontSize: '14px',
                        marginTop: '5px',
                        paddingTop: '5px',
                        borderTop: '1px solid #000',
                        color: '#000'
                    }}>
                        <span>TOTAL</span>
                        <span>{formatCurrency(Number(order?.total) || 0)}</span>
                    </div>
                </div>

                <div style={{ borderTop: '1px dashed #000', margin: '10px 0' }} />

                {/* Payment */}
                <div style={{ marginBottom: '10px', color: '#000' }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                        <span>Metode</span>
                        <span>
                            {paymentMethodLabels[order?.payments?.[0]?.payment_method] || order?.payments?.[0]?.payment_method || '-'}
                        </span>
                    </div>
                    <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                        <span>Dibayar</span>
                        <span>{formatCurrency(Number(order?.paid_amount) || 0)}</span>
                    </div>
                    {Number(order?.change_amount) > 0 && (
                        <div style={{ display: 'flex', justifyContent: 'space-between', fontWeight: 'bold', color: '#000' }}>
                            <span>Kembalian</span>
                            <span>{formatCurrency(Number(order.change_amount))}</span>
                        </div>
                    )}
                </div>

                <div style={{ borderTop: '1px dashed #000', margin: '10px 0' }} />

                {/* Footer */}
                <div style={{ textAlign: 'center', fontSize: '10px', color: '#000' }}>
                    <p style={{ margin: '5px 0', color: '#000' }}>
                        {store?.receipt_footer || 'Terima kasih atas kunjungan Anda!'}
                    </p>
                    <p style={{ margin: '5px 0', color: '#666' }}>
                        Powered by WePOS
                    </p>
                </div>
            </div>
        </>
    );
}
