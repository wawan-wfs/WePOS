import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    Button,
    Input,
    Modal,
    PageHeader,
    StatCard,
    FilterChips,
    Dropdown,
    Badge,
    EmptyState,
    Stagger,
    cn,
    useConfirm,
} from '@/Components/ui';
import { LayoutGrid, Users, Plus, MoreVertical, ShoppingCart, Eye, Sparkles, Clock, CalendarClock, BellRing, Trash2, CheckCircle2, Utensils, QrCode, Printer, ArrowLeft, ArrowRight, Save, Move } from 'lucide-react';
import QRCode from 'qrcode';
import { useNow } from '@/hooks/useMotion';
import { formatCurrency, timeAgo } from '@/lib/format';

interface TableRow {
    id: number;
    name: string;
    capacity: number;
    zone: string;
    status: 'available' | 'occupied' | 'ready' | 'reserved' | 'cleaning';
    stored_status: string;
    order_url: string | null;
    reservation: { name: string; time: string; party_size: number } | null;
}

interface ActiveOrder {
    id: number;
    order_number: string;
    total: number | string;
    status: string;
    payment_status: string;
    created_at: string;
    items: Array<{ id: number; name: string; quantity: number }>;
}

interface TablesProps {
    tables: TableRow[];
    activeOrders: Record<string, ActiveOrder[]>;
    canManage: boolean;
}

const statusMeta: Record<TableRow['status'], { label: string; tone: string; icon: React.ReactNode }> = {
    available: { label: 'Tersedia', tone: 'success', icon: <CheckCircle2 size={14} /> },
    occupied: { label: 'Terisi', tone: 'primary', icon: <Utensils size={14} /> },
    ready: { label: 'Siap diantar', tone: 'warning', icon: <BellRing size={14} /> },
    reserved: { label: 'Reservasi', tone: 'info', icon: <CalendarClock size={14} /> },
    cleaning: { label: 'Dibersihkan', tone: 'neutral', icon: <Sparkles size={14} /> },
};

function TableCard({ table, orders, canManage, index, onShowQr }: { table: TableRow; orders: ActiveOrder[]; canManage: boolean; index: number; onShowQr: (table: TableRow) => void }) {
    const confirm = useConfirm();
    const meta = statusMeta[table.status];
    const order = orders[0];
    const total = orders.reduce((s, o) => s + Number(o.total), 0);
    const itemCount = orders.reduce((s, o) => s + o.items.reduce((n, i) => n + i.quantity, 0), 0);

    const setStatus = (status: string) => router.post(`/tables/${table.id}/status`, { status }, { preserveScroll: true });

    const remove = async () => {
        const ok = await confirm({ title: `Hapus ${table.name}?`, message: 'Meja akan dihapus dari denah. Riwayat order tidak terpengaruh.', confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/tables/${table.id}`, { preserveScroll: true });
    };

    const menu = [
        ...(table.order_url
            ? [{ label: 'QR self-order', icon: <QrCode size={16} />, onClick: () => onShowQr(table) }]
            : []),
        ...(table.status !== 'available' && orders.length === 0
            ? [{ label: 'Tandai tersedia', icon: <CheckCircle2 size={16} />, onClick: () => setStatus('available') }]
            : []),
        ...(table.status !== 'cleaning' && orders.length === 0 ? [{ label: 'Tandai dibersihkan', icon: <Sparkles size={16} />, onClick: () => setStatus('cleaning') }] : []),
        ...(table.status !== 'reserved' && orders.length === 0 ? [{ label: 'Tandai reservasi', icon: <CalendarClock size={16} />, onClick: () => setStatus('reserved') }] : []),
        ...(canManage ? [{ label: 'Hapus meja', icon: <Trash2 size={16} />, onClick: remove, variant: 'danger' as const, divider: true }] : []),
    ];

    return (
        <div className={cn('table-card', `is-${table.status}`)} style={{ ['--i' as string]: index } as React.CSSProperties}>
            <div className="table-card-head">
                <Badge variant={meta.tone as 'success'} dot>
                    {meta.label}
                </Badge>
                {menu.length > 0 && (
                    <Dropdown
                        trigger={
                            <span className="icon-btn" style={{ width: 32, height: 32 }} aria-label={`Menu ${table.name}`}>
                                <MoreVertical size={16} />
                            </span>
                        }
                        items={menu}
                    />
                )}
            </div>

            <div className="table-card-body">
                <div className={cn('table-shape', table.capacity <= 2 && 'is-round')}>
                    <strong>{table.name.replace(/^Meja\s*/i, '') || table.name}</strong>
                    {table.status === 'ready' && <span className="table-ring" />}
                </div>
                <h3>{table.name}</h3>
                <p className="table-meta">
                    <Users size={13} /> {table.capacity} orang · {table.zone}
                </p>
            </div>

            {order ? (
                <div className="table-order">
                    <div className="table-order-row">
                        <span>#{order.order_number.split('-').slice(-1)[0]}</span>
                        <strong>{formatCurrency(total)}</strong>
                    </div>
                    <p>
                        {itemCount} item · <Clock size={11} style={{ display: 'inline', verticalAlign: '-1px' }} /> {timeAgo(order.created_at)}
                        {order.payment_status !== 'paid' && <em> · belum dibayar</em>}
                    </p>
                    <Link href={`/orders/${order.id}`} className="table-link">
                        <Eye size={14} /> Detail order
                    </Link>
                </div>
            ) : table.reservation ? (
                <div className="table-order is-reservation">
                    <div className="table-order-row">
                        <span>{table.reservation.name}</span>
                        <strong>{table.reservation.time}</strong>
                    </div>
                    <p>{table.reservation.party_size} orang</p>
                </div>
            ) : (
                <div className="table-actions">
                    {(table.status === 'available' || table.status === 'reserved') && (
                        <Link href={`/pos?table=${encodeURIComponent(table.name)}`} className="table-link is-primary">
                            <ShoppingCart size={14} /> Order baru
                        </Link>
                    )}
                </div>
            )}
        </div>
    );
}

export default function TablesIndex({ tables, activeOrders, canManage }: TablesProps) {
    const [zone, setZone] = useState('');
    const [addOpen, setAddOpen] = useState(false);
    const [qrTable, setQrTable] = useState<TableRow | null>(null);
    const [qrImage, setQrImage] = useState('');
    const [reordering, setReordering] = useState(false);
    const [orderedTables, setOrderedTables] = useState<TableRow[]>(tables);
    const [savingPositions, setSavingPositions] = useState(false);
    const now = useNow(60_000);

    useEffect(() => {
        setOrderedTables(tables);
    }, [tables]);

    useEffect(() => {
        if (!qrTable?.order_url) {
            setQrImage('');
            return;
        }
        // High error correction: the QR survives a greasy, scratched table sticker.
        QRCode.toDataURL(qrTable.order_url, { width: 480, margin: 2, errorCorrectionLevel: 'H' })
            .then(setQrImage)
            .catch(() => setQrImage(''));
    }, [qrTable?.order_url]);

    const printQr = () => {
        if (!qrTable || !qrImage) return;
        const win = window.open('', '_blank', 'width=420,height=560');
        if (!win) return;
        win.document.write(`<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>QR ${qrTable.name}</title><style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;height:100vh;margin:0;text-align:center}img{width:320px;height:320px}p{margin:6px 0 0;font-size:14px;color:#475569}</style></head><body><div><img src="${qrImage}" alt="QR ${qrTable.name}"><h2 style="margin:12px 0 0">${qrTable.name}</h2><p>Pindai untuk memesan</p></div></body></html>`);
        win.document.close();
        win.focus();
        win.print();
    };

    const activeList = reordering ? orderedTables : tables;
    const zones = useMemo(() => [...new Set(activeList.map((t) => t.zone))], [activeList]);
    const visible = zone ? activeList.filter((t) => t.zone === zone) : activeList;

    const shiftTable = (tableId: number, dir: -1 | 1) => {
        setOrderedTables((prev) => {
            const idx = prev.findIndex((t) => t.id === tableId);
            const target = idx + dir;
            if (idx < 0 || target < 0 || target >= prev.length) return prev;
            const copy = [...prev];
            const [item] = copy.splice(idx, 1);
            copy.splice(target, 0, item);
            return copy;
        });
    };

    const saveLayoutOrder = () => {
        setSavingPositions(true);
        router.post(
            '/tables/positions',
            {
                tables: orderedTables.map((t, index) => ({
                    id: t.id,
                    position_x: (index % 4) * 180,
                    position_y: Math.floor(index / 4) * 180,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => setReordering(false),
                onFinish: () => setSavingPositions(false),
            }
        );
    };

    const counts = useMemo(
        () => ({
            available: tables.filter((t) => t.status === 'available').length,
            occupied: tables.filter((t) => t.status === 'occupied').length,
            ready: tables.filter((t) => t.status === 'ready').length,
            other: tables.filter((t) => t.status === 'reserved' || t.status === 'cleaning').length,
        }),
        [tables]
    );

    const revenueOpen = Object.values(activeOrders).flat().reduce((s, o) => s + Number(o.total), 0);

    const form = useForm({ name: '', capacity: '4', zone: 'Indoor' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/tables', {
            preserveScroll: true,
            onSuccess: () => {
                setAddOpen(false);
                form.reset();
            },
        });
    };

    return (
        <AuthenticatedLayout
            title="Meja"
            header={
                <PageHeader
                    icon={<LayoutGrid size={24} />}
                    title="Denah Meja"
                    subtitle={`Status meja langsung • diperbarui ${now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}`}
                    actions={
                        <>
                            <Button variant="secondary" onClick={() => router.reload({ only: ['tables', 'activeOrders'] })} leftIcon={<Clock size={16} />}>
                                Segarkan
                            </Button>
                            {canManage && tables.length > 1 && (
                                reordering ? (
                                    <>
                                        <Button variant="secondary" onClick={() => { setOrderedTables(tables); setReordering(false); }}>
                                            Batal
                                        </Button>
                                        <Button onClick={saveLayoutOrder} isLoading={savingPositions} leftIcon={<Save size={16} />}>
                                            Simpan posisi
                                        </Button>
                                    </>
                                ) : (
                                    <Button variant="secondary" onClick={() => setReordering(true)} leftIcon={<Move size={16} />}>
                                        Atur denah
                                    </Button>
                                )
                            )}
                            {canManage && (
                                <Button onClick={() => setAddOpen(true)} leftIcon={<Plus size={18} />}>
                                    Tambah meja
                                </Button>
                            )}
                        </>
                    }
                />
            }
        >
            <Head title="Meja" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Tersedia" count={counts.available} icon={<CheckCircle2 size={22} />} iconColor="success" hint={`dari ${tables.length} meja`} />
                <StatCard label="Terisi" count={counts.occupied} icon={<Utensils size={22} />} iconColor="primary" hint={`${formatCurrency(revenueOpen)} order berjalan`} />
                <StatCard label="Siap diantar" count={counts.ready} icon={<BellRing size={22} />} iconColor="warning" />
                <StatCard label="Reservasi / bersih" count={counts.other} icon={<CalendarClock size={22} />} iconColor="danger" />
            </Stagger>

            {zones.length > 1 && (
                <FilterChips
                    className="mb-6"
                    value={zone}
                    onChange={setZone}
                    options={[{ value: '', label: 'Semua zona', count: tables.length }, ...zones.map((z) => ({ value: z, label: z, count: tables.filter((t) => t.zone === z).length }))]}
                />
            )}

            {visible.length === 0 ? (
                <EmptyState
                    icon={<LayoutGrid size={30} />}
                    title="Belum ada meja"
                    description="Tambahkan meja agar kasir bisa memilih nomor meja pada order dine-in."
                    action={canManage ? <Button onClick={() => setAddOpen(true)} leftIcon={<Plus size={18} />}>Tambah meja pertama</Button> : undefined}
                />
            ) : (
                <div className="table-floor">
                    {visible.map((table, i) => (
                        <div key={table.id} className="space-y-2">
                            <TableCard table={table} orders={activeOrders[table.name] ?? []} canManage={canManage} index={i} onShowQr={setQrTable} />
                            {reordering && (
                                <div className="flex items-center justify-center gap-2">
                                    <Button size="sm" variant="secondary" onClick={() => shiftTable(table.id, -1)} leftIcon={<ArrowLeft size={14} />}>
                                        Geser kiri
                                    </Button>
                                    <Button size="sm" variant="secondary" onClick={() => shiftTable(table.id, 1)} rightIcon={<ArrowRight size={14} />}>
                                        Geser kanan
                                    </Button>
                                </div>
                            )}
                        </div>
                    ))}
                </div>
            )}

            <div className="table-legend">
                {Object.entries(statusMeta).map(([key, m]) => (
                    <span key={key} className={`is-${key}`}>
                        <i /> {m.label}
                    </span>
                ))}
            </div>

            <Modal
                isOpen={addOpen}
                onClose={() => setAddOpen(false)}
                title="Tambah meja"
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setAddOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing}>
                            Simpan
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit}>
                    <Input label="Nama meja" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} placeholder="mis. Meja 16 atau VIP 3" autoFocus />
                    <div className="grid grid-cols-2 gap-4">
                        <Input label="Kapasitas" type="number" min={1} max={30} value={form.data.capacity} onChange={(e) => form.setData('capacity', e.target.value)} error={form.errors.capacity} />
                        <div>
                            <Input label="Zona" list="zone-options" value={form.data.zone} onChange={(e) => form.setData('zone', e.target.value)} error={form.errors.zone} />
                            <datalist id="zone-options">
                                {[...new Set(['Indoor', 'Outdoor', 'VIP', ...zones])].map((z) => (
                                    <option key={z} value={z} />
                                ))}
                            </datalist>
                        </div>
                    </div>
                    <button type="submit" hidden />
                </form>
            </Modal>

            <Modal
                isOpen={!!qrTable}
                onClose={() => setQrTable(null)}
                title={qrTable ? `QR self-order — ${qrTable.name}` : 'QR self-order'}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setQrTable(null)}>
                            Tutup
                        </Button>
                        <Button onClick={printQr} disabled={!qrImage} leftIcon={<Printer size={16} />}>
                            Cetak
                        </Button>
                    </>
                }
            >
                <div className="table-qr">
                    {qrImage ? <img src={qrImage} alt={`QR untuk ${qrTable?.name ?? 'meja'}`} width={240} height={240} /> : <div className="table-qr-loading">Menyiapkan QR…</div>}
                    <p className="text-sm text-muted">Pelanggan memindai QR ini untuk memesan dari meja. Pesanan masuk ke kasir sebagai belum dibayar.</p>
                    {qrTable?.order_url && (
                        <code className="table-qr-url">
                            <a href={qrTable.order_url} target="_blank" rel="noreferrer">
                                {qrTable.order_url}
                            </a>
                        </code>
                    )}
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
