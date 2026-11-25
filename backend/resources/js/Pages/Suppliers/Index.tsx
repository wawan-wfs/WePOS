import React, { useMemo, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Avatar, Badge, Button, Card, CardBody, Dropdown, EmptyState, FilterChips, Input, Modal, PageHeader, SearchInput, Stagger, StatCard, Switch, Textarea, useConfirm } from '@/Components/ui';
import { Building2, CircleDollarSign, Edit, FileText, Mail, MapPin, MoreVertical, Phone, Plus, ShoppingCart, Trash2, Truck } from 'lucide-react';
import { formatCurrency, formatDate } from '@/lib/format';

interface Supplier {
    id: number;
    name: string;
    contact_person: string;
    phone: string;
    email?: string | null;
    address?: string | null;
    category?: string | null;
    status: string;
    total_orders: number;
    total_value: number;
    open_po_count: number;
    last_order?: string | null;
}

interface SuppliersIndexProps {
    suppliers: Supplier[];
    stats: { total_suppliers: number; active_suppliers: number; total_orders: number; total_value: number; open_orders: number };
}

const isMobile = (phone: string) => /^(\+?62|0)8/.test(phone.replace(/[\s-]/g, ''));
const whatsapp = (phone: string) => {
    const digits = phone.replace(/\D/g, '');
    return `https://wa.me/${digits.startsWith('0') ? `62${digits.slice(1)}` : digits}`;
};

export default function SuppliersIndex({ suppliers, stats }: SuppliersIndexProps) {
    const confirm = useConfirm();
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('');
    const [onlyOpen,setOnlyOpen]=useState(false);
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Supplier | null>(null);
    const form = useForm({ name: '', contact_person: '', phone: '', email: '', address: '', category: '', status: 'active' });

    const categories = useMemo(() => [...new Set(suppliers.map((s) => s.category).filter(Boolean) as string[])], [suppliers]);

    const visible = useMemo(() => {
        const q = search.trim().toLowerCase();
        return suppliers.filter((s) => {
            if(onlyOpen&&s.open_po_count<=0)return false;
            if (filter === 'active' && s.status !== 'active') return false;
            if (filter === 'inactive' && s.status === 'active') return false;
            if (filter.startsWith('cat:') && s.category !== filter.slice(4)) return false;
            return !q || [s.name, s.contact_person, s.phone, s.category ?? ''].some((v) => (v??'').toLowerCase().includes(q));
        });
    }, [suppliers, search, filter, onlyOpen]);

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (s: Supplier) => {
        setEditing(s);
        form.clearErrors();
        form.setData({ name: s.name, contact_person: s.contact_person, phone: s.phone, email: s.email ?? '', address: s.address ?? '', category: s.category ?? '', status: s.status === 'active' ? 'active' : 'inactive' });
        setModalOpen(true);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                setEditing(null);
            },
        };
        if (editing) form.put(`/suppliers/${editing.id}`, options);
        else form.post('/suppliers', options);
    };

    const toggleStatus = (s: Supplier) => router.put(`/suppliers/${s.id}`, { name: s.name, contact_person: s.contact_person, phone: s.phone, status: s.status === 'active' ? 'inactive' : 'active' }, { preserveScroll: true });

    const remove = async (s: Supplier) => {
        const ok = await confirm({
            title: `Hapus ${s.name}?`,
            message: s.open_po_count > 0 ? 'Supplier masih punya PO berjalan, sistem akan menolak penghapusan.' : 'Data supplier akan dihapus permanen.',
            confirmText: 'Ya, hapus',
        });
        if (ok) router.delete(`/suppliers/${s.id}`, { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout
            title="Supplier"
            header={
                <PageHeader
                    icon={<Truck size={24} />}
                    title="Supplier"
                    subtitle="Pemasok bahan dan barang"
                    actions={
                        <>
                            <Link href="/purchase-orders">
                                <Button variant="secondary" leftIcon={<FileText size={18} />}>
                                    Purchase order
                                </Button>
                            </Link>
                            <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                                Tambah supplier
                            </Button>
                        </>
                    }
                />
            }
        >
            <Head title="Supplier" />
            <section className="rounded-2xl border p-4 mb-4 flex flex-wrap justify-between items-center gap-3" style={{borderColor:'var(--border-primary)'}}>
                <div><h2 className="font-semibold">Fokus pemasok</h2><p className="text-sm text-muted">Tampilkan pemasok dengan PO terbuka untuk tindak lanjut penerimaan.</p></div>
                <label className="flex items-center gap-2"><input type="checkbox" checked={onlyOpen} onChange={e=>setOnlyOpen(e.target.checked)}/>Hanya PO terbuka</label>
            </section>

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Supplier" count={stats.total_suppliers} icon={<Building2 size={22} />} iconColor="primary" hint={`${stats.active_suppliers} aktif`} />
                <StatCard label="PO berjalan" count={stats.open_orders} icon={<Truck size={22} />} iconColor="warning" hint="menunggu / dipesan" />
                <StatCard label="Total PO" count={stats.total_orders} icon={<ShoppingCart size={22} />} iconColor="success" hint="tidak termasuk batal" />
                <StatCard label="Nilai pembelian" count={stats.total_value} format={formatCurrency} icon={<CircleDollarSign size={22} />} iconColor="primary" hint="PO yang sudah diterima" />
            </Stagger>

            <Card className="mb-6">
                <CardBody>
                    <div className="flex items-center justify-between gap-4 flex-wrap">
                        <div style={{ flex: '1 1 260px', maxWidth: 420 }}>
                            <SearchInput placeholder="Cari nama, kontak, atau telepon…" value={search} onChange={(e) => setSearch(e.target.value)} onClear={() => setSearch('')} />
                        </div>
                        <FilterChips
                            value={filter}
                            onChange={setFilter}
                            options={[
                                { value: '', label: 'Semua', count: suppliers.length },
                                { value: 'active', label: 'Aktif' },
                                { value: 'inactive', label: 'Nonaktif' },
                                ...categories.map((c) => ({ value: `cat:${c}`, label: c })),
                            ]}
                        />
                    </div>
                </CardBody>
            </Card>

            {visible.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={<Truck size={30} />}
                        title={suppliers.length === 0 ? 'Belum ada supplier' : 'Tidak ada supplier yang cocok'}
                        description="Catat pemasok agar pembelian stok lebih terorganisir."
                        action={
                            <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                                Tambah supplier
                            </Button>
                        }
                    />
                </Card>
            ) : (
                <Stagger className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5" variant="scale" step={45}>
                    {visible.map((s) => (
                        <Card key={s.id} hover className={s.status !== 'active' ? 'sup-card is-inactive' : 'sup-card'}>
                            <CardBody>
                                <div className="sup-head">
                                    <Avatar fallback={s.name} size="lg" />
                                    <div style={{ flex: 1, minWidth: 0 }}>
                                        <h3>{s.name}</h3>
                                        <small>
                                            {s.contact_person}
                                            {s.category ? ` • ${s.category}` : ''}
                                        </small>
                                    </div>
                                    <Dropdown
                                        trigger={
                                            <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label={`Menu ${s.name}`}>
                                                <MoreVertical size={16} />
                                            </span>
                                        }
                                        items={[
                                            { label: 'Ubah', icon: <Edit size={16} />, onClick: () => openEdit(s) },
                                            { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(s), variant: 'danger' as const, divider: true },
                                        ]}
                                    />
                                </div>

                                <ul className="sup-contact">
                                    <li>
                                        <Phone size={14} />
                                        <a href={`tel:${s.phone}`}>{s.phone}</a>
                                        {isMobile(s.phone) && (
                                            <a href={whatsapp(s.phone)} target="_blank" rel="noreferrer" className="sup-wa">
                                                WhatsApp
                                            </a>
                                        )}
                                    </li>
                                    {s.email && (
                                        <li>
                                            <Mail size={14} />
                                            <a href={`mailto:${s.email}`}>{s.email}</a>
                                        </li>
                                    )}
                                    {s.address && (
                                        <li>
                                            <MapPin size={14} />
                                            <span>{s.address}</span>
                                        </li>
                                    )}
                                </ul>

                                <div className="sup-stats">
                                    <div>
                                        <small>PO</small>
                                        <strong>{s.total_orders}</strong>
                                    </div>
                                    <div>
                                        <small>Nilai diterima</small>
                                        <strong>{formatCurrency(s.total_value)}</strong>
                                    </div>
                                    <div>
                                        <small>Terakhir</small>
                                        <strong>{s.last_order ? formatDate(s.last_order, { day: 'numeric', month: 'short' }) : '—'}</strong>
                                    </div>
                                </div>

                                <div className="sup-foot">
                                    {s.open_po_count > 0 ? (
                                        <Badge variant="warning" dot>
                                            {s.open_po_count} PO berjalan
                                        </Badge>
                                    ) : (
                                        <span className="text-xs text-muted">Tidak ada PO berjalan</span>
                                    )}
                                    <Switch checked={s.status === 'active'} onChange={() => toggleStatus(s)} label={s.status === 'active' ? 'Aktif' : 'Nonaktif'} />
                                </div>
                            </CardBody>
                        </Card>
                    ))}
                </Stagger>
            )}

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah supplier' : 'Tambah supplier'}
                size="md"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing}>
                            {editing ? 'Simpan perubahan' : 'Tambah'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit}>
                    <Input label="Nama supplier" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} placeholder="mis. PT Sumber Pangan" autoFocus />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="Nama kontak" value={form.data.contact_person} onChange={(e) => form.setData('contact_person', e.target.value)} error={form.errors.contact_person} />
                        <Input label="Telepon" type="tel" inputMode="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} error={form.errors.phone} placeholder="08xxxxxxxxxx" />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="Email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                        <div>
                            <Input label="Kategori" list="supplier-categories" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} error={form.errors.category} placeholder="mis. Daging & Ayam" />
                            <datalist id="supplier-categories">
                                {categories.map((c) => (
                                    <option key={c} value={c} />
                                ))}
                            </datalist>
                        </div>
                    </div>
                    <Textarea label="Alamat" rows={2} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} error={form.errors.address} />
                    {editing && <Switch checked={form.data.status === 'active'} onChange={(v) => form.setData('status', v ? 'active' : 'inactive')} label="Supplier aktif" description="Supplier nonaktif tidak muncul saat membuat PO." />}
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
