import React, { useMemo, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    Badge,
    Button,
    Card,
    CardBody,
    CardHeader,
    CardTitle,
    Dropdown,
    EmptyState,
    FilterChips,
    Input,
    Modal,
    PageHeader,
    Select,
    Stagger,
    StatCard,
    Textarea,
    cn,
    useConfirm,
} from '@/Components/ui';
import {
    CalendarClock,
    CalendarDays,
    CalendarPlus,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    MoreVertical,
    Phone,
    UserCheck,
    UserX,
    Users,
    XCircle,
} from 'lucide-react';
import { formatDate } from '@/lib/format';

interface Reservation {
    id: number;
    customer_name: string;
    customer_phone: string;
    date: string;
    time: string;
    end_time: string;
    duration: number;
    party_size: number;
    table_id: number;
    table_name: string;
    status: string;
    notes?: string | null;
}

interface TableOption {
    id: number;
    name: string;
    capacity: number;
}

interface StripDay {
    date: string;
    day: string;
    dom: string;
    count: number;
    is_today: boolean;
}

interface ReservationsIndexProps {
    reservations: Reservation[];
    tables: TableOption[];
    timeSlots: string[];
    selectedDate: string;
    stats: { today: number; pending: number; confirmed: number; total_guests: number };
    strip: StripDay[];
}

const statusMeta: Record<string, { label: string; variant: 'success' | 'warning' | 'danger' | 'neutral' | 'info' }> = {
    pending: { label: 'Menunggu', variant: 'warning' },
    confirmed: { label: 'Dikonfirmasi', variant: 'success' },
    completed: { label: 'Selesai', variant: 'neutral' },
    cancelled: { label: 'Dibatalkan', variant: 'danger' },
    no_show: { label: 'Tidak datang', variant: 'danger' },
};

const TL_START = 10; // timeline starts 10:00
const TL_END = 24; // ...and ends midnight
const hours = Array.from({ length: TL_END - TL_START }, (_, i) => TL_START + i);

const toMinutes = (hhmm: string) => {
    const [h, m] = hhmm.split(':').map(Number);
    return h * 60 + m;
};

const isoOf = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

const shiftDate = (iso: string, days: number) => {
    const d = new Date(`${iso}T00:00:00`);
    d.setDate(d.getDate() + days);
    return isoOf(d);
};

const live = (r: Reservation) => r.status === 'pending' || r.status === 'confirmed';

export default function ReservationsIndex({ reservations, tables, timeSlots, selectedDate, stats, strip }: ReservationsIndexProps) {
    const confirm = useConfirm();
    const [modalOpen, setModalOpen] = useState(false);
    const [filter, setFilter] = useState('');
    const [showAllTables, setShowAllTables] = useState(false);

    const form = useForm({
        customer_name: '',
        customer_phone: '',
        date: selectedDate,
        time: '19:00',
        duration: '2',
        party_size: '2',
        table_id: '',
        notes: '',
    });

    const goTo = (date: string) => router.get('/reservations', { date }, { preserveState: true, preserveScroll: true, only: ['reservations', 'selectedDate', 'stats', 'strip'] });

    const todayIso = isoOf(new Date());
    const isToday = selectedDate === todayIso;

    const openCreate = () => {
        form.reset();
        form.clearErrors();
        form.setData('date', selectedDate);
        setModalOpen(true);
    };

    // Which tables are free for the chosen slot (reservations prop only holds the selected date)
    const clashFor = (tableId: number) => {
        if (form.data.date !== selectedDate) return null;
        const start = toMinutes(form.data.time);
        const end = start + Number(form.data.duration) * 60;
        return (
            reservations.find((r) => r.table_id === tableId && live(r) && start < toMinutes(r.time) + (r.duration || 2) * 60 && end > toMinutes(r.time)) ?? null
        );
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/reservations', {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                if (form.data.date !== selectedDate) goTo(form.data.date);
                form.reset();
            },
        });
    };

    const changeStatus = (r: Reservation, status: string) => router.post(`/reservations/${r.id}/status`, { status }, { preserveScroll: true });

    const cancel = async (r: Reservation) => {
        const ok = await confirm({
            title: `Batalkan reservasi ${r.customer_name}?`,
            message: `${r.table_name} pukul ${r.time} akan dibebaskan kembali.`,
            confirmText: 'Ya, batalkan',
        });
        if (ok) router.post(`/reservations/${r.id}/cancel`, {}, { preserveScroll: true });
    };

    const visible = useMemo(() => {
        const list = filter === 'active' ? reservations.filter(live) : filter ? reservations.filter((r) => r.status === filter) : reservations;
        return list;
    }, [reservations, filter]);

    const counts = useMemo(
        () => ({
            all: reservations.length,
            active: reservations.filter(live).length,
            completed: reservations.filter((r) => r.status === 'completed').length,
            closed: reservations.filter((r) => r.status === 'cancelled' || r.status === 'no_show').length,
        }),
        [reservations]
    );

    // Timeline rows: tables with a live booking; the full floor is one toggle away
    const allRows = useMemo(
        () => tables.map((t) => ({ table: t, items: reservations.filter((r) => r.table_id === t.id && live(r)) })),
        [tables, reservations]
    );
    const timelineRows = showAllTables ? allRows : allRows.filter((row) => row.items.length > 0);

    const nowPct = (() => {
        if (!isToday) return null;
        const n = new Date();
        const mins = n.getHours() * 60 + n.getMinutes();
        const pct = ((mins - TL_START * 60) / ((TL_END - TL_START) * 60)) * 100;
        return pct >= 0 && pct <= 100 ? pct : null;
    })();

    const rowActions = (r: Reservation) => [
        ...(r.status === 'pending' ? [{ label: 'Konfirmasi', icon: <CheckCircle2 size={16} />, onClick: () => changeStatus(r, 'confirmed') }] : []),
        ...(live(r) ? [{ label: 'Tamu sudah datang (selesai)', icon: <UserCheck size={16} />, onClick: () => changeStatus(r, 'completed') }] : []),
        ...(live(r) ? [{ label: 'Tidak datang', icon: <UserX size={16} />, onClick: () => changeStatus(r, 'no_show') }] : []),
        ...(live(r) ? [{ label: 'Batalkan', icon: <XCircle size={16} />, onClick: () => cancel(r), variant: 'danger' as const, divider: true }] : []),
        ...(!live(r) ? [{ label: 'Aktifkan lagi', icon: <CalendarClock size={16} />, onClick: () => changeStatus(r, 'pending') }] : []),
    ];

    return (
        <AuthenticatedLayout
            title="Reservasi"
            header={
                <PageHeader
                    icon={<CalendarDays size={24} />}
                    title="Reservasi"
                    subtitle={formatDate(selectedDate, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                    actions={
                        <>
                            <div className="rsv-nav">
                                <button type="button" className="icon-btn" aria-label="Hari sebelumnya" onClick={() => goTo(shiftDate(selectedDate, -1))}>
                                    <ChevronLeft size={18} />
                                </button>
                                <button type="button" className="rsv-today" disabled={isToday} onClick={() => goTo(todayIso)}>
                                    Hari ini
                                </button>
                                <button type="button" className="icon-btn" aria-label="Hari berikutnya" onClick={() => goTo(shiftDate(selectedDate, 1))}>
                                    <ChevronRight size={18} />
                                </button>
                            </div>
                            <Button onClick={openCreate} leftIcon={<CalendarPlus size={18} />}>
                                Reservasi baru
                            </Button>
                        </>
                    }
                />
            }
        >
            <Head title="Reservasi" />

            <div className="rsv-strip" role="tablist" aria-label="Pilih tanggal">
                {strip.map((d) => (
                    <button
                        key={d.date}
                        type="button"
                        role="tab"
                        aria-selected={d.date === selectedDate}
                        className={cn('rsv-day', d.date === selectedDate && 'is-selected', d.is_today && 'is-today')}
                        onClick={() => goTo(d.date)}
                    >
                        <small>{d.day}</small>
                        <strong>{d.dom}</strong>
                        <span className={cn('rsv-dot', d.count === 0 && 'is-empty')}>{d.count > 0 ? d.count : ''}</span>
                    </button>
                ))}
            </div>

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Reservasi aktif" count={stats.today} icon={<CalendarDays size={22} />} iconColor="primary" />
                <StatCard label="Menunggu konfirmasi" count={stats.pending} icon={<Clock size={22} />} iconColor="warning" />
                <StatCard label="Dikonfirmasi" count={stats.confirmed} icon={<CheckCircle2 size={22} />} iconColor="success" />
                <StatCard label="Total tamu" count={stats.total_guests} icon={<Users size={22} />} iconColor="primary" />
            </Stagger>

            <Card className="mb-6">
                <CardHeader>
                    <CardTitle>Jadwal meja</CardTitle>
                    {tables.length > 0 && (
                        <button type="button" className="rsv-toggle" onClick={() => setShowAllTables((v) => !v)}>
                            {showAllTables ? 'Hanya meja terpesan' : `Tampilkan semua meja (${tables.length})`}
                        </button>
                    )}
                </CardHeader>
                <CardBody className="p-0">
                    {tables.length === 0 ? (
                        <EmptyState icon={<CalendarDays size={28} />} title="Belum ada meja" description="Tambahkan meja di menu Meja terlebih dahulu." />
                    ) : (
                        timelineRows.length === 0 ? (
                            <EmptyState icon={<CalendarDays size={28} />} title="Semua meja kosong" description="Belum ada reservasi aktif pada tanggal ini." />
                        ) : (
                        <div className="rsv-timeline-wrap">
                            <div className="rsv-timeline" style={{ ['--hours' as string]: hours.length } as React.CSSProperties}>
                                <div className="rsv-tl-head">
                                    <div className="rsv-tl-name" />
                                    <div className="rsv-tl-track">
                                        {hours.map((h) => (
                                            <span key={h}>{String(h).padStart(2, '0')}:00</span>
                                        ))}
                                    </div>
                                </div>
                                {timelineRows.map(({ table, items }) => (
                                    <div key={table.id} className="rsv-tl-row">
                                        <div className="rsv-tl-name">
                                            <strong>{table.name}</strong>
                                            <small>
                                                <Users size={11} /> {table.capacity}
                                            </small>
                                        </div>
                                        <div className="rsv-tl-track">
                                            {items.map((r) => {
                                                const start = Math.max(toMinutes(r.time), TL_START * 60);
                                                const end = Math.min(toMinutes(r.time) + (r.duration || 2) * 60, TL_END * 60);
                                                const left = ((start - TL_START * 60) / ((TL_END - TL_START) * 60)) * 100;
                                                const width = ((end - start) / ((TL_END - TL_START) * 60)) * 100;
                                                return (
                                                    <span
                                                        key={r.id}
                                                        className={cn('rsv-bar', `is-${r.status}`)}
                                                        style={{ left: `${left}%`, width: `${Math.max(width, 2)}%` }}
                                                        title={`${r.customer_name} · ${r.party_size} orang · ${r.time}–${r.end_time}`}
                                                    >
                                                        <b>{r.time}</b> {r.customer_name}
                                                    </span>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ))}
                                {nowPct !== null && (
                                    <div className="rsv-now" style={{ left: `calc(var(--tl-name, 110px) + (100% - var(--tl-name, 110px)) * ${nowPct / 100})` }}>
                                        <i />
                                    </div>
                                )}
                            </div>
                        </div>
                        )
                    )}
                </CardBody>
            </Card>

            <div className="flex items-center justify-between gap-4 flex-wrap mb-4">
                <h2 className="text-lg font-semibold">Daftar reservasi</h2>
                <FilterChips
                    value={filter}
                    onChange={setFilter}
                    options={[
                        { value: '', label: 'Semua', count: counts.all },
                        { value: 'active', label: 'Aktif', count: counts.active },
                        { value: 'completed', label: 'Selesai', count: counts.completed },
                        { value: 'cancelled', label: 'Batal', count: counts.closed },
                    ]}
                />
            </div>

            {visible.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={<CalendarDays size={30} />}
                        title="Tidak ada reservasi"
                        description={filter ? 'Tidak ada reservasi dengan status ini pada tanggal tersebut.' : 'Belum ada reservasi pada tanggal ini.'}
                        action={
                            <Button onClick={openCreate} leftIcon={<CalendarPlus size={18} />}>
                                Buat reservasi
                            </Button>
                        }
                    />
                </Card>
            ) : (
                <Stagger className="rsv-list" step={50}>
                    {visible.map((r) => {
                        const meta = statusMeta[r.status] ?? { label: r.status, variant: 'neutral' as const };
                        const actions = rowActions(r);
                        return (
                            <div key={r.id} className={cn('rsv-card', `is-${r.status}`)}>
                                <div className="rsv-time">
                                    <strong>{r.time}</strong>
                                    <small>s/d {r.end_time}</small>
                                </div>
                                <div className="rsv-main">
                                    <div className="rsv-title">
                                        <h3>{r.customer_name}</h3>
                                        <Badge variant={meta.variant} dot>
                                            {meta.label}
                                        </Badge>
                                    </div>
                                    <p className="rsv-meta">
                                        <span>
                                            <Users size={13} /> {r.party_size} orang
                                        </span>
                                        <span>
                                            <CalendarDays size={13} /> {r.table_name}
                                        </span>
                                        <a href={`tel:${r.customer_phone}`} onClick={(e) => e.stopPropagation()}>
                                            <Phone size={13} /> {r.customer_phone}
                                        </a>
                                    </p>
                                    {r.notes && <p className="rsv-notes">“{r.notes}”</p>}
                                </div>
                                <div className="rsv-actions">
                                    {r.status === 'pending' && (
                                        <Button size="sm" variant="secondary" leftIcon={<CheckCircle2 size={15} />} onClick={() => changeStatus(r, 'confirmed')}>
                                            Konfirmasi
                                        </Button>
                                    )}
                                    {r.status === 'confirmed' && (
                                        <Button size="sm" variant="secondary" leftIcon={<UserCheck size={15} />} onClick={() => changeStatus(r, 'completed')}>
                                            Hadir
                                        </Button>
                                    )}
                                    <Dropdown
                                        trigger={
                                            <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label="Aksi reservasi">
                                                <MoreVertical size={16} />
                                            </span>
                                        }
                                        items={actions}
                                    />
                                </div>
                            </div>
                        );
                    })}
                </Stagger>
            )}

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title="Reservasi baru"
                description="Pilih meja yang masih kosong pada jam tersebut."
                size="lg"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing} leftIcon={<CalendarPlus size={18} />}>
                            Simpan reservasi
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit} className="space-y-1">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="Nama pelanggan" value={form.data.customer_name} onChange={(e) => form.setData('customer_name', e.target.value)} error={form.errors.customer_name} autoFocus />
                        <Input label="No. telepon" type="tel" inputMode="tel" value={form.data.customer_phone} onChange={(e) => form.setData('customer_phone', e.target.value)} error={form.errors.customer_phone} placeholder="08xxxxxxxxxx" />
                    </div>
                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                        <Input
                            label="Tanggal"
                            type="date"
                            min={todayIso}
                            value={form.data.date}
                            onChange={(e) => {
                                form.setData('date', e.target.value);
                                if (e.target.value) goTo(e.target.value);
                            }}
                            error={form.errors.date}
                        />
                        <Select label="Jam" value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} error={form.errors.time} options={timeSlots.map((t) => ({ value: t, label: t }))} />
                        <Select
                            label="Durasi"
                            value={form.data.duration}
                            onChange={(e) => form.setData('duration', e.target.value)}
                            error={form.errors.duration}
                            options={[1, 2, 3, 4, 5].map((h) => ({ value: h, label: `${h} jam` }))}
                        />
                        <Input label="Jumlah tamu" type="number" min={1} max={30} value={form.data.party_size} onChange={(e) => form.setData('party_size', e.target.value)} error={form.errors.party_size} />
                    </div>
                    <Select label="Meja" value={form.data.table_id} onChange={(e) => form.setData('table_id', e.target.value)} error={form.errors.table_id} placeholder="Pilih meja">
                        {tables.map((t) => {
                            const clash = clashFor(t.id);
                            const small = Number(form.data.party_size) > t.capacity;
                            return (
                                <option key={t.id} value={t.id} disabled={!!clash || small}>
                                    {t.name} · {t.capacity} orang{clash ? ` — terisi (${clash.time})` : small ? ' — kurang muat' : ''}
                                </option>
                            );
                        })}
                    </Select>
                    <Textarea label="Catatan (opsional)" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={form.errors.notes} placeholder="Ulang tahun, kursi bayi, dll." />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
