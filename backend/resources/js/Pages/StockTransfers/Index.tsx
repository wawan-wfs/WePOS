import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, CardBody, Input, Modal, PageHeader, Select, Stagger, StatCard, Table, Textarea, toast } from '@/Components/ui';
import { ArrowLeftRight, Building2, CheckCircle2, PackageCheck, Plus, Trash2, Truck } from 'lucide-react';
import { formatDateTime, formatNumber } from '@/lib/format';
import type { PageProps } from '@/types';

interface TransferItemRow {
    id: number;
    product_name: string;
    sku: string | null;
    quantity: number;
}

interface TransferRecord {
    id: number;
    transfer_number: string;
    from_store_id: number;
    to_store_id: number;
    status: 'in_transit' | 'received';
    notes: string | null;
    created_at: string;
    received_at: string | null;
    from_store?: { id: number; name: string };
    to_store?: { id: number; name: string };
    user?: { id: number; name: string };
    receiver?: { id: number; name: string } | null;
    items: TransferItemRow[];
}

interface StockTransfersProps {
    transfers: TransferRecord[];
    otherStores: Array<{ id: number; name: string }>;
    products: Array<{ id: number; name: string; sku: string | null; unit: string; stock_quantity: number }>;
    currentStoreId: number;
}

interface DraftLine {
    product_id: string;
    quantity: string;
}

export default function StockTransfersIndex({ transfers, otherStores, products, currentStoreId }: StockTransfersProps) {
    const { props } = usePage<PageProps>();
    const [modalOpen, setModalOpen] = useState(false);
    const [toStoreId, setToStoreId] = useState<string>(otherStores[0] ? String(otherStores[0].id) : '');
    const [notes, setNotes] = useState('');
    const [lines, setLines] = useState<DraftLine[]>([{ product_id: products[0] ? String(products[0].id) : '', quantity: '1' }]);
    const [busy, setBusy] = useState(false);

    const openCreate = () => {
        setToStoreId(otherStores[0] ? String(otherStores[0].id) : '');
        setNotes('');
        setLines([{ product_id: products[0] ? String(products[0].id) : '', quantity: '1' }]);
        setModalOpen(true);
    };

    const addLine = () => {
        setLines((prev) => [...prev, { product_id: products[0] ? String(products[0].id) : '', quantity: '1' }]);
    };

    const removeLine = (idx: number) => {
        setLines((prev) => prev.filter((_, i) => i !== idx));
    };

    const updateLine = (idx: number, patch: Partial<DraftLine>) => {
        setLines((prev) => prev.map((row, i) => (i === idx ? { ...row, ...patch } : row)));
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!toStoreId || busy) return;
        const payloadItems = lines
            .map((l) => ({ product_id: Number(l.product_id), quantity: Math.trunc(Number(l.quantity)) }))
            .filter((l) => l.product_id > 0 && l.quantity > 0);
        if (payloadItems.length === 0) {
            toast.warning('Pilih minimal 1 produk dan jumlah yang valid.');
            return;
        }
        setBusy(true);
        router.post(
            '/stock-transfers',
            { to_store_id: Number(toStoreId), items: payloadItems, notes: notes.trim() || null },
            {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
                onFinish: () => setBusy(false),
            }
        );
    };

    const receive = (t: TransferRecord) => {
        router.post(`/stock-transfers/${t.id}/receive`, {}, { preserveScroll: true });
    };

    const inTransit = transfers.filter((t) => t.status === 'in_transit').length;
    const incomingPending = transfers.filter((t) => t.status === 'in_transit' && t.to_store_id === currentStoreId).length;
    const receivedCount = transfers.filter((t) => t.status === 'received').length;

    const columns = [
        {
            key: 'number',
            header: 'Nomor Transfer',
            render: (t: TransferRecord) => (
                <div>
                    <strong>{t.transfer_number}</strong>
                    <p className="text-xs text-muted">{formatDateTime(t.created_at)}</p>
                </div>
            ),
        },
        {
            key: 'route',
            header: 'Rute Outlet',
            render: (t: TransferRecord) => (
                <div className="text-sm">
                    <span className="font-medium">{t.from_store?.name ?? `#${t.from_store_id}`}</span>
                    <span className="mx-1.5 text-muted">→</span>
                    <span className="font-medium">{t.to_store?.name ?? `#${t.to_store_id}`}</span>
                </div>
            ),
        },
        {
            key: 'items',
            header: 'Item',
            render: (t: TransferRecord) => (
                <div className="text-xs space-y-0.5">
                    {t.items.map((it) => (
                        <div key={it.id}>
                            {it.product_name} × <strong>{formatNumber(it.quantity)}</strong>
                        </div>
                    ))}
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (t: TransferRecord) =>
                t.status === 'received' ? (
                    <Badge variant="success">
                        <CheckCircle2 size={12} /> Diterima
                    </Badge>
                ) : (
                    <Badge variant="warning">
                        <Truck size={12} /> Dalam Pengiriman
                    </Badge>
                ),
        },
        {
            key: 'action',
            header: '',
            render: (t: TransferRecord) =>
                t.status === 'in_transit' && t.to_store_id === currentStoreId ? (
                    <Button size="sm" variant="primary" leftIcon={<PackageCheck size={14} />} onClick={() => receive(t)}>
                        Terima Stok
                    </Button>
                ) : (
                    <span className="text-xs text-muted">{t.receiver?.name ? `Diterima: ${t.receiver.name}` : t.user?.name ?? ''}</span>
                ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Transfer Stok"
            header={
                <PageHeader
                    icon={<ArrowLeftRight size={24} />}
                    title="Transfer Stok Antar Outlet"
                    subtitle={`Outlet aktif: ${props.store?.name ?? '-'}`}
                    actions={
                        <Button leftIcon={<Plus size={18} />} onClick={openCreate} disabled={otherStores.length === 0 || products.length === 0}>
                            Buat Transfer
                        </Button>
                    }
                />
            }
        >
            <Head title="Transfer Stok" />

            <Stagger className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                <StatCard label="Dalam Pengiriman" count={inTransit} icon={<Truck size={22} />} iconColor="warning" />
                <StatCard label="Menunggu Diterima Disini" count={incomingPending} icon={<PackageCheck size={22} />} iconColor="primary" />
                <StatCard label="Selesai Diterima" count={receivedCount} icon={<CheckCircle2 size={22} />} iconColor="success" />
            </Stagger>

            {otherStores.length === 0 && (
                <Card className="mb-6">
                    <CardBody>
                        <div className="flex items-center gap-3 text-sm text-muted">
                            <Building2 size={18} />
                            <span>Tambahkan outlet cabang lain terlebih dahulu dari menu Outlet di header untuk melakukan transfer stok antar cabang.</span>
                        </div>
                    </CardBody>
                </Card>
            )}

            <Table columns={columns} data={transfers} keyExtractor={(t) => t.id} emptyMessage="Belum ada riwayat transfer stok" emptyIcon={<ArrowLeftRight size={30} />} />

            <Modal
                isOpen={modalOpen}
                onClose={() => !busy && setModalOpen(false)}
                title="Buat Transfer Stok"
                size="md"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setModalOpen(false)} disabled={busy}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={busy} disabled={!toStoreId || lines.length === 0}>
                            Kirim Transfer
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit} className="space-y-4">
                    <Select
                        label="Outlet Tujuan"
                        value={toStoreId}
                        onChange={(e) => setToStoreId(e.target.value)}
                        options={otherStores.map((s) => ({ value: String(s.id), label: s.name }))}
                    />

                    <div className="space-y-2">
                        <div className="flex items-center justify-between">
                            <span className="text-sm font-medium">Daftar Produk</span>
                            <Button type="button" size="sm" variant="ghost" leftIcon={<Plus size={14} />} onClick={addLine}>
                                Tambah Baris
                            </Button>
                        </div>
                        {lines.map((row, idx) => (
                            <div key={idx} className="grid grid-cols-12 gap-2 items-end">
                                <div className="col-span-7">
                                    <Select
                                        label={idx === 0 ? 'Produk' : undefined}
                                        value={row.product_id}
                                        onChange={(e) => updateLine(idx, { product_id: e.target.value })}
                                        options={products.map((p) => ({
                                            value: String(p.id),
                                            label: `${p.name} (stok: ${p.stock_quantity} ${p.unit})`,
                                        }))}
                                    />
                                </div>
                                <div className="col-span-4">
                                    <Input
                                        label={idx === 0 ? 'Qty' : undefined}
                                        type="number"
                                        min={1}
                                        value={row.quantity}
                                        onChange={(e) => updateLine(idx, { quantity: e.target.value })}
                                    />
                                </div>
                                <div className="col-span-1 flex justify-end pb-1">
                                    {lines.length > 1 && (
                                        <button type="button" className="icon-btn text-danger" onClick={() => removeLine(idx)} aria-label="Hapus baris">
                                            <Trash2 size={16} />
                                        </button>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>

                    <Textarea label="Catatan" rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Mis. Kirim stok mingguan via kurir toko" />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
