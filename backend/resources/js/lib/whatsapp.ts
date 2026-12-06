import { formatCurrency } from '@/lib/format';

export interface WhatsAppReceiptItem {
    name: string;
    quantity: number;
    subtotal: number;
    modifiers?: Array<{ name: string }>;
}

export interface WhatsAppReceiptInput {
    storeName: string;
    storeAddress?: string | null;
    storeFooter?: string | null;
    orderNumber: string;
    createdAt?: string;
    tableNumber?: string | null;
    items?: WhatsAppReceiptItem[];
    subtotal?: number;
    discountAmount?: number;
    serviceCharge?: number;
    taxAmount?: number;
    total: number;
    paidAmount?: number;
    changeAmount?: number;
    paymentMethods?: string[];
}

export function formatWhatsAppPhone(raw?: string | null): string {
    const digits = (raw ?? '').replace(/\D/g, '');
    if (!digits) return '';
    if (digits.startsWith('0')) return `62${digits.slice(1)}`;
    if (digits.startsWith('8')) return `62${digits}`;
    return digits;
}

export function buildWhatsAppReceiptText(input: WhatsAppReceiptInput): string {
    const lines: string[] = [`*${input.storeName}*`];
    if (input.storeAddress) lines.push(input.storeAddress);
    lines.push('------------------------------');
    lines.push(`No: ${input.orderNumber}`);
    lines.push(`Tgl: ${new Date(input.createdAt ?? Date.now()).toLocaleString('id-ID')}`);
    if (input.tableNumber) lines.push(`Meja: ${input.tableNumber}`);

    if (input.items && input.items.length > 0) {
        lines.push('------------------------------');
        input.items.forEach((item) => {
            lines.push(`${item.quantity}x ${item.name}  ${formatCurrency(item.subtotal)}`);
            item.modifiers?.forEach((m) => lines.push(`   + ${m.name}`));
        });
    }

    lines.push('------------------------------');
    if (typeof input.subtotal === 'number') lines.push(`Subtotal: ${formatCurrency(input.subtotal)}`);
    if ((input.discountAmount ?? 0) > 0) lines.push(`Diskon: -${formatCurrency(input.discountAmount!)}`);
    if ((input.serviceCharge ?? 0) > 0) lines.push(`Service: ${formatCurrency(input.serviceCharge!)}`);
    if ((input.taxAmount ?? 0) > 0) lines.push(`Pajak: ${formatCurrency(input.taxAmount!)}`);
    lines.push(`*TOTAL: ${formatCurrency(input.total)}*`);
    if (typeof input.paidAmount === 'number' && input.paidAmount > 0) {
        lines.push(`Dibayar: ${formatCurrency(input.paidAmount)}`);
    }
    if ((input.changeAmount ?? 0) > 0) {
        lines.push(`Kembalian: ${formatCurrency(input.changeAmount!)}`);
    }
    lines.push('------------------------------');
    lines.push(input.storeFooter || 'Terima kasih atas kunjungan Anda!');
    return lines.join('\n');
}

export function buildWhatsAppReceiptUrl(input: WhatsAppReceiptInput, phone?: string | null): string {
    const cleanPhone = formatWhatsAppPhone(phone);
    const text = encodeURIComponent(buildWhatsAppReceiptText(input));
    return `https://wa.me/${cleanPhone}?text=${text}`;
}
