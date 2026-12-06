import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, CardBody, CardHeader, CardTitle, FilterChips, Input, PageHeader, Table } from '@/Components/ui';
import { Award, Camera, Clock, Fingerprint, Lock, LogIn, LogOut, ScanFace } from 'lucide-react';
import { formatCurrency, formatDate, formatDateTime, formatNumber } from '@/lib/format';

interface AttendanceRow {
    id: number;
    user_id: number;
    user_name: string;
    clock_in_at: string | null;
    clock_out_at: string | null;
    duration_minutes: number | null;
    method: string;
    match_score: number | null;
    photo_path: string | null;
    notes: string | null;
}

interface CommissionRow {
    user_id: number;
    name: string;
    has_pin: boolean;
    has_face: boolean;
    orders_count: number;
    net_sales: number;
    commission_rate: number;
    commission_earned: number;
}

interface AttendanceIndexProps {
    records: AttendanceRow[];
    commissions: CommissionRow[];
    period: string;
    range: { from: string; to: string };
}

const presets = [
    { value: 'today', label: 'Hari ini' },
    { value: '7days', label: '7 hari' },
    { value: 'month', label: 'Bulan ini' },
    { value: '30days', label: '30 hari' },
];

function formatDuration(minutes: number | null): string {
    if (minutes === null) return 'Sedang bertugas';
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return h > 0 ? `${h}j ${m}m` : `${m} menit`;
}

export default function AttendanceIndex({ records, commissions, period, range }: AttendanceIndexProps) {
    const [pin, setPin] = useState('');
    const [notes, setNotes] = useState('');
    const [busy, setBusy] = useState(false);
    const [pinError, setPinError] = useState('');

    const clock = (mode: 'in' | 'out') => {
        if (pin.length !== 6 || busy) {
            setPinError('Masukkan tepat 6 digit PIN karyawan.');
            return;
        }
        setPinError('');
        setBusy(true);
        router.post(
            '/attendance/clock',
            { pin, mode, notes: notes.trim() || null },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setPin('');
                    setNotes('');
                },
                onError: (errors) => {
                    setPinError(errors.pin ?? 'PIN gagal diproses.');
                },
                onFinish: () => setBusy(false),
            }
        );
    };

    const shortDate = (iso: string) => formatDate(iso, { day: 'numeric', month: 'short' });

    const recordColumns = [
        {
            key: 'user',
            header: 'Karyawan',
            render: (r: AttendanceRow) => <strong>{r.user_name}</strong>,
        },
        {
            key: 'in',
            header: 'Masuk',
            render: (r: AttendanceRow) => <span className="text-sm tabular-nums">{formatDateTime(r.clock_in_at)}</span>,
        },
        {
            key: 'out',
            header: 'Keluar',
            render: (r: AttendanceRow) => <span className="text-sm tabular-nums text-muted">{r.clock_out_at ? formatDateTime(r.clock_out_at) : '—'}</span>,
        },
        {
            key: 'duration',
            header: 'Durasi',
            render: (r: AttendanceRow) => (
                <Badge variant={r.clock_out_at ? 'neutral' : 'success'}>
                    <Clock size={12} /> {formatDuration(r.duration_minutes)}
                </Badge>
            ),
        },
        {
            key: 'method',
            header: 'Metode',
            render: (r: AttendanceRow) => (
                <div className="flex items-center gap-2">
                    <Badge variant={r.method === 'face' ? 'success' : 'info'}>
                        {r.method === 'face' ? <ScanFace size={12} /> : <Lock size={12} />}
                        {r.method === 'face'
                            ? `Wajah${typeof r.match_score === 'number' ? ` ${Math.round(r.match_score * 100)}%` : ''}`
                            : 'PIN'}
                    </Badge>
                    {r.photo_path && (
                        <a
                            href={r.photo_path}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                        >
                            <Camera size={12} /> Foto
                        </a>
                    )}
                </div>
            ),
        },
        {
            key: 'notes',
            header: 'Catatan',
            render: (r: AttendanceRow) => <span className="text-xs text-muted">{r.notes || '—'}</span>,
        },
    ];

    const commissionColumns = [
        {
            key: 'name',
            header: 'Staf',
            render: (c: CommissionRow) => (
                <div className="flex items-center gap-2 flex-wrap">
                    <strong>{c.name}</strong>
                    {c.has_pin && (
                        <Badge variant="info">
                            <Lock size={11} /> PIN
                        </Badge>
                    )}
                    {c.has_face && (
                        <Badge variant="success">
                            <ScanFace size={11} /> Wajah
                        </Badge>
                    )}
                </div>
            ),
        },
        {
            key: 'orders',
            header: 'Order Lunas',
            render: (c: CommissionRow) => <span className="tabular-nums">{formatNumber(c.orders_count)}</span>,
        },
        {
            key: 'sales',
            header: 'Omzet Penjualan',
            render: (c: CommissionRow) => <span className="tabular-nums">{formatCurrency(c.net_sales)}</span>,
        },
        {
            key: 'rate',
            header: 'Tarif Komisi',
            render: (c: CommissionRow) => <span className="tabular-nums">{c.commission_rate}%</span>,
        },
        {
            key: 'earned',
            header: 'Estimasi Komisi',
            render: (c: CommissionRow) => <strong className="tabular-nums text-success">{formatCurrency(c.commission_earned)}</strong>,
        },
    ];

    return (
        <AuthenticatedLayout
            title="Absensi & Komisi"
            header={
                <PageHeader
                    icon={<Fingerprint size={24} />}
                    title="Absensi Wajah, PIN & Komisi Staf"
                    subtitle={`Periode ${shortDate(range.from)}${range.from === range.to ? '' : ` – ${shortDate(range.to)}`}`}
                    actions={
                        <Link href="/attendance/kiosk">
                            <Button variant="primary" leftIcon={<ScanFace size={16} />}>
                                Buka Mode Kiosk
                            </Button>
                        </Link>
                    }
                />
            }
        >
            <Head title="Absensi & Komisi" />

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Fingerprint size={18} className="title-icon" /> Clock-In / Clock-Out PIN
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                clock('in');
                            }}
                            className="space-y-3"
                        >
                            <Input
                                label="PIN 6 digit"
                                type="password"
                                inputMode="numeric"
                                maxLength={6}
                                autoComplete="off"
                                value={pin}
                                onChange={(e) => {
                                    setPin(e.target.value.replace(/\D/g, '').slice(0, 6));
                                    setPinError('');
                                }}
                                error={pinError}
                                placeholder="••••••"
                            />
                            <Input label="Catatan (opsional)" value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Mis. Shift pagi" />
                            <div className="grid grid-cols-2 gap-3 pt-1">
                                <Button type="button" variant="primary" leftIcon={<LogIn size={16} />} onClick={() => clock('in')} isLoading={busy} disabled={pin.length !== 6}>
                                    Masuk
                                </Button>
                                <Button type="button" variant="secondary" leftIcon={<LogOut size={16} />} onClick={() => clock('out')} isLoading={busy} disabled={pin.length !== 6}>
                                    Keluar
                                </Button>
                            </div>
                        </form>
                    </CardBody>
                </Card>

                <div className="lg:col-span-2">
                    <Card className="mb-4">
                        <CardHeader>
                            <CardTitle>
                                <Award size={18} className="title-icon" /> Rekap Komisi Penjualan Staf
                            </CardTitle>
                            <FilterChips
                                value={period}
                                onChange={(v) => v && router.get('/attendance', { period: v }, { preserveState: true, preserveScroll: true })}
                                options={presets}
                            />
                        </CardHeader>
                        <CardBody>
                            <Table columns={commissionColumns} data={commissions} keyExtractor={(c) => c.user_id} emptyMessage="Belum ada data staf" />
                        </CardBody>
                    </Card>
                </div>
            </div>

            <h3 className="text-base font-semibold mb-3">Log Absensi Terbaru</h3>
            <Table columns={recordColumns} data={records} keyExtractor={(r) => r.id} emptyMessage="Belum ada catatan absensi" emptyIcon={<Fingerprint size={30} />} />
        </AuthenticatedLayout>
    );
}
