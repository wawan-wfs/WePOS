import React from 'react';
import { Badge } from '@/Components/ui';
import { formatCurrency } from '@/lib/format';

/** "2j 15m" / "42m" between two timestamps (end defaults to now). */
export function formatDuration(start: string, end?: string | null, now: Date = new Date()) {
    const diff = Math.max(0, (end ? new Date(end) : now).getTime() - new Date(start).getTime());
    const hours = Math.floor(diff / 3_600_000);
    const minutes = Math.floor((diff % 3_600_000) / 60_000);
    return hours > 0 ? `${hours}j ${minutes}m` : `${minutes}m`;
}

/** Cash-drawer difference as a coloured badge (green = exact, red = short, amber = over). */
export function DifferenceBadge({ value }: { value: number | string | null | undefined }) {
    if (value === null || value === undefined) return <span className="text-muted">—</span>;
    const diff = Number(value);
    if (Math.abs(diff) < 1) return <Badge variant="success">Sesuai</Badge>;
    return <Badge variant={diff < 0 ? 'danger' : 'warning'}>{`${diff > 0 ? '+' : '−'}${formatCurrency(Math.abs(diff))}`}</Badge>;
}
