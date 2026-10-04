/**
 * Shared formatting helpers (Bahasa Indonesia / IDR).
 * Pages historically defined their own copies — prefer importing from here.
 */

const idrFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
});

const numberFormatter = new Intl.NumberFormat('id-ID');

const compactFormatter = new Intl.NumberFormat('id-ID', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

/** Rp 25.000 */
export function formatCurrency(amount: number | string | null | undefined): string {
    const value = Number(amount);
    return idrFormatter.format(Number.isFinite(value) ? value : 0);
}

/** 1.234.567 */
export function formatNumber(value: number | string | null | undefined): string {
    const n = Number(value);
    return numberFormatter.format(Number.isFinite(n) ? n : 0);
}

/** 1,2 jt / 12 rb — for tight spaces (chart axes, badges) */
export function formatCompact(value: number | string | null | undefined): string {
    const n = Number(value);
    return compactFormatter.format(Number.isFinite(n) ? n : 0);
}

/** Rp 1,2 jt */
export function formatCurrencyCompact(value: number | string | null | undefined): string {
    return `Rp ${formatCompact(value)}`;
}

export function formatDate(value: string | Date | null | undefined, opts?: Intl.DateTimeFormatOptions): string {
    if (!value) return '-';
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return '-';
    return d.toLocaleDateString('id-ID', opts ?? { day: '2-digit', month: 'short', year: 'numeric' });
}

export function formatTime(value: string | Date | null | undefined): string {
    if (!value) return '-';
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return '-';
    return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
}

export function formatDateTime(value: string | Date | null | undefined): string {
    if (!value) return '-';
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return '-';
    return d.toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** "5 menit lalu", "2 jam lalu", "kemarin" */
export function timeAgo(value: string | Date | null | undefined): string {
    if (!value) return '-';
    const d = value instanceof Date ? value : new Date(value);
    const diff = Math.round((Date.now() - d.getTime()) / 1000);
    if (!Number.isFinite(diff)) return '-';
    if (diff < 45) return 'baru saja';
    if (diff < 90) return '1 menit lalu';
    const minutes = Math.round(diff / 60);
    if (minutes < 60) return `${minutes} menit lalu`;
    const hours = Math.round(minutes / 60);
    if (hours < 24) return `${hours} jam lalu`;
    const days = Math.round(hours / 24);
    if (days === 1) return 'kemarin';
    if (days < 7) return `${days} hari lalu`;
    return formatDate(d);
}

/** Percent change helper: null when there is no baseline (previous is 0) — "+100%" from nothing is noise */
export function percentChange(current: number, previous: number): number | null {
    if (!previous) return null;
    return ((current - previous) / previous) * 100;
}

/** "Selamat pagi/siang/sore/malam" */
export function greeting(date: Date = new Date()): string {
    const h = date.getHours();
    if (h < 11) return 'Selamat pagi';
    if (h < 15) return 'Selamat siang';
    if (h < 18) return 'Selamat sore';
    return 'Selamat malam';
}

export const orderStatusMeta: Record<
    string,
    { label: string; variant: 'success' | 'warning' | 'info' | 'danger' | 'neutral' | 'primary' }
> = {
    pending: { label: 'Menunggu', variant: 'warning' },
    processing: { label: 'Diproses', variant: 'info' },
    ready: { label: 'Siap', variant: 'primary' },
    completed: { label: 'Selesai', variant: 'success' },
    cancelled: { label: 'Dibatalkan', variant: 'danger' },
};

export const paymentStatusMeta: Record<
    string,
    { label: string; variant: 'success' | 'warning' | 'info' | 'danger' | 'neutral' | 'primary' }
> = {
    unpaid: { label: 'Belum Bayar', variant: 'warning' },
    partial: { label: 'Sebagian', variant: 'info' },
    paid: { label: 'Lunas', variant: 'success' },
    refunded: { label: 'Dikembalikan', variant: 'danger' },
};

export const orderTypeLabel: Record<string, string> = {
    dine_in: 'Dine In',
    takeaway: 'Take Away',
    delivery: 'Delivery',
};

export const paymentMethodLabel: Record<string, string> = {
    cash: 'Tunai',
    card: 'Kartu',
    transfer: 'Transfer',
    qris: 'QRIS',
    other: 'Lainnya',
};
