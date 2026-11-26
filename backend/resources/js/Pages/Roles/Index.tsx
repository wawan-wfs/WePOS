import React, { useEffect, useMemo, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import { Badge, Button, Card, CardBody, Dropdown, Input, Modal, Progress, Select, Stagger, cn, useConfirm } from '@/Components/ui';
import { Check, Copy, Edit, Lock, MoreVertical, Plus, Shield, Trash2, Users } from 'lucide-react';

interface Role {
    id: number;
    name: string;
    system: boolean;
    users_count: number;
    permissions: string[];
}

interface RolesIndexProps {
    roles: Role[];
    permissions: string[];
    intent: 'new' | null;
    editId: number | null;
    canGrantPrivileged: boolean;
    canManageGlobalRoles:boolean;
}

const roleLabel: Record<string, string> = { owner: 'Pemilik', manager: 'Manajer', cashier: 'Kasir', inventory: 'Inventori', finance: 'Keuangan', viewer: 'Pengamat' };
const labelOf = (name: string) => roleLabel[name] ?? name.charAt(0).toUpperCase() + name.slice(1);

/** Human-readable modules for the permission matrix. Unknown permissions fall into "Lainnya". */
const modules: Array<{ title: string; items: Record<string, string> }> = [
    { title: 'Dashboard', items: { view_dashboard: 'Melihat dashboard' } },
    { title: 'Kasir (POS)', items: { access_pos: 'Membuka POS, meja, dapur', create_order: 'Membuat pesanan', apply_discount: 'Memakai voucher / diskon', void_order: 'Membatalkan pesanan' } },
    {
        title: 'Produk & kategori',
        items: { view_products: 'Melihat produk', create_products: 'Menambah produk', edit_products: 'Mengubah produk & modifier', delete_products: 'Menghapus produk', view_categories: 'Melihat kategori', manage_categories: 'Mengelola kategori' },
    },
    { title: 'Inventori', items: { view_inventory: 'Melihat stok', manage_inventory: 'Supplier & purchase order', approve_supplier_returns: 'Menyetujui / menolak retur supplier', stock_adjustment: 'Menyesuaikan stok', stock_opname: 'Stock opname' } },
    { title: 'Pesanan', items: { view_orders: 'Melihat riwayat pesanan', manage_orders: 'Mengelola pesanan', refund_orders: 'Refund pesanan selesai' } },
    { title: 'Shift & kas', items: { manage_shifts: 'Buka / tutup shift', view_all_shifts: 'Melihat shift semua kasir' } },
    { title: 'Pelanggan', items: { view_customers: 'Melihat pelanggan', manage_customers: 'Mengelola pelanggan & poin' } },
    { title: 'Laporan', items: { view_reports: 'Laporan & analitik', export_reports: 'Ekspor CSV' } },
    { title: 'Keuangan', items: { view_finance: 'Melihat keuangan', manage_expenses: 'Mengelola pengeluaran' } },
    { title: 'Pengaturan & tim', items: { manage_settings: 'Pengaturan toko, backup, log', manage_store: 'Profil toko', view_users: 'Melihat karyawan', manage_users: 'Mengelola karyawan', manage_roles: 'Mengelola peran' } },
];
const PRIVILEGED = ['manage_users', 'manage_roles', 'approve_supplier_returns'];

export default function RolesIndex({ roles, permissions, intent, editId, canGrantPrivileged,canManageGlobalRoles }: RolesIndexProps) {
    const confirm = useConfirm();
    const [modalOpen, setModalOpen] = useState(false);
    const [left,setLeft]=useState(roles[0]?.id??0);
    const [right,setRight]=useState(roles[1]?.id??roles[0]?.id??0);
    const [differences,setDifferences]=useState(true);
    const [permissionSearch,setPermissionSearch]=useState('');
    const a=roles.find(r=>r.id===left), b=roles.find(r=>r.id===right);
    const comparison=permissions.filter(p=>(!differences||a?.permissions.includes(p)!==b?.permissions.includes(p))&&p.toLowerCase().includes(permissionSearch.toLowerCase()));
    const [editing, setEditing] = useState<Role | null>(null);
    const form = useForm({ name: '', permissions: [] as string[] });

    const grouped = useMemo(() => {
        const known = new Set(modules.flatMap((m) => Object.keys(m.items)));
        const extra = permissions.filter((p) => !known.has(p));
        return [...modules.map((m) => ({ title: m.title, items: Object.entries(m.items).filter(([k]) => permissions.includes(k)) })), { title: 'Lainnya', items: extra.map((k) => [k, k] as [string, string]) }].filter((g) => g.items.length > 0);
    }, [permissions]);

    const openCreate = (preset: string[] = []) => {
        setEditing(null);
        form.clearErrors();
        form.setData({ name: '', permissions: preset });
        setModalOpen(true);
    };

    const openEdit = (r: Role) => {
        setEditing(r);
        form.clearErrors();
        form.setData({ name: r.name, permissions: [...r.permissions] });
        setModalOpen(true);
    };

    useEffect(() => {
        if(!canManageGlobalRoles)return;
        if (intent === 'new') openCreate();
        else if (editId) {
            const target = roles.find((r) => r.id === editId);
            if (target && target.name !== 'owner') openEdit(target);
        }
        if (intent || editId) window.history.replaceState({}, '', '/roles');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const has = (p: string) => form.data.permissions.includes(p);
    const toggle = (p: string) => form.setData('permissions', has(p) ? form.data.permissions.filter((x) => x !== p) : [...form.data.permissions, p]);
    const locked = (p: string) => PRIVILEGED.includes(p) && !canGrantPrivileged;
    const toggleGroup = (keys: string[]) => {
        const free = keys.filter((k) => !locked(k));
        const allOn = free.every(has);
        form.setData('permissions', allOn ? form.data.permissions.filter((p) => !free.includes(p)) : [...new Set([...form.data.permissions, ...free])]);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setModalOpen(false) };
        if (editing) form.put(`/roles/${editing.id}`, options);
        else form.post('/roles', options);
    };

    const remove = async (r: Role) => {
        const ok = await confirm({ title: `Hapus peran ${labelOf(r.name)}?`, message: r.users_count > 0 ? 'Peran masih dipakai pengguna dan tidak bisa dihapus.' : 'Peran akan dihapus permanen.', confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/roles/${r.id}`, { preserveScroll: true });
    };

    const nameLocked = !!editing && ['manager', 'cashier'].includes(editing.name);

    return (
        <SettingsLayout
            title="Peran & izin"
            subtitle="Tentukan apa yang boleh dilakukan tiap peran"
            icon={<Shield size={24} />}
            actions={
                <Button disabled={!canManageGlobalRoles} leftIcon={<Plus size={18} />} onClick={() => openCreate()}>
                    Peran baru
                </Button>
            }
        >
            <Head title="Peran & izin" />
            {!canManageGlobalRoles&&<p role="status" className="border rounded-xl p-4 text-sm">Definisi role global hanya dapat dilihat pada instalasi multi-toko. Administrasi server harus dilakukan di luar akun tenant.</p>}
            <Card><CardBody>
                <h2 className="text-lg font-semibold">Pembanding izin peran</h2>
                <p className="text-sm text-muted mt-1">Bandingkan izin yang tercatat pada dua definisi role. Jumlah pengguna pada kartu adalah cakupan toko ini. Definisi role tetap global; izin langsung per akun tidak termasuk.</p>
                <div className="grid sm:grid-cols-2 gap-3 mt-4">
                    <label>Peran A<select className="w-full border rounded-xl p-3 bg-transparent" value={left} onChange={e=>setLeft(Number(e.target.value))}>{roles.map(r=><option key={r.id} value={r.id}>{labelOf(r.name)}</option>)}</select></label>
                    <label>Peran B<select className="w-full border rounded-xl p-3 bg-transparent" value={right} onChange={e=>setRight(Number(e.target.value))}>{roles.map(r=><option key={r.id} value={r.id}>{labelOf(r.name)}</option>)}</select></label>
                </div>
                <div className="flex flex-wrap items-center gap-4 my-4"><label className="flex items-center gap-2"><input type="checkbox" checked={differences} onChange={e=>setDifferences(e.target.checked)}/>Hanya perbedaan</label>
                    <input aria-label="Cari kode izin" className="rounded-xl border p-2 bg-transparent" placeholder="Cari kode izin" value={permissionSearch} onChange={e=>setPermissionSearch(e.target.value)}/></div>
                <div className="overflow-auto max-h-96" tabIndex={0} aria-label="Matriks perbandingan izin"><table className="w-full text-sm text-left"><thead><tr><th scope="col" className="p-2">Izin</th><th scope="col" className="p-2">{a?labelOf(a.name):'—'}</th><th scope="col" className="p-2">{b?labelOf(b.name):'—'}</th></tr></thead>
                    <tbody>{comparison.map(p=><tr key={p} className="border-t"><td className="p-2 break-all">{p}</td><td className="p-2">{a?.permissions.includes(p)?'Ada':'Tidak'}</td><td className="p-2">{b?.permissions.includes(p)?'Ada':'Tidak'}</td></tr>)}</tbody></table>
                    {!comparison.length&&<p className="p-4 text-muted">Tidak ada izin yang sesuai filter.</p>}
                </div>
            </CardBody></Card>

            <Stagger className="grid grid-cols-1 md:grid-cols-2 gap-5" variant="scale" step={50}>
                {roles.map((r) => {
                    const pct = permissions.length ? (r.permissions.length / permissions.length) * 100 : 0;
                    const isOwner = r.name === 'owner';
                    return (
                        <Card key={r.id} hover className="role-card">
                            <CardBody>
                                <div className="role-head">
                                    <div className="icon-tile icon-tile-primary" style={{ width: 44, height: 44 }}>
                                        {isOwner ? <Lock size={19} /> : <Shield size={19} />}
                                    </div>
                                    <div style={{ flex: 1, minWidth: 0 }}>
                                        <h3>{labelOf(r.name)}</h3>
                                        <small>
                                            <Users size={12} /> {r.users_count} pengguna toko
                                        </small>
                                    </div>
                                    {r.system && <Badge variant="neutral">Bawaan</Badge>}
                                    {canManageGlobalRoles&&!isOwner && (
                                        <Dropdown
                                            trigger={
                                                <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label={`Menu ${r.name}`}>
                                                    <MoreVertical size={16} />
                                                </span>
                                            }
                                            items={[
                                                { label: 'Ubah izin', icon: <Edit size={16} />, onClick: () => openEdit(r) },
                                                { label: 'Gandakan', icon: <Copy size={16} />, onClick: () => openCreate(r.permissions.filter((p) => canGrantPrivileged || !PRIVILEGED.includes(p))) },
                                                ...(r.system ? [] : [{ label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(r), variant: 'danger' as const, divider: true }]),
                                            ]}
                                        />
                                    )}
                                </div>
                                <div className="role-meter">
                                    <span>
                                        {`${r.permissions.length} dari ${permissions.length} izin tercatat`}
                                    </span>
                                    <Progress value={Math.min(100,pct)} variant="primary" />
                                </div>
                                <div className="role-modules">
                                    {grouped.map((g) => {
                                        const on = g.items.filter(([k]) => r.permissions.includes(k)).length;
                                        if (on === 0) return null;
                                        return (
                                            <span key={g.title} className={cn('role-module', on === g.items.length && 'is-full')} title={`${on} dari ${g.items.length} izin`}>
                                                {g.title}
                                            </span>
                                        );
                                    })}
                                    {r.permissions.length === 0 && <span className="text-xs text-muted">Belum ada izin</span>}
                                </div>
                            </CardBody>
                        </Card>
                    );
                })}
            </Stagger>

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? `Ubah peran ${labelOf(editing.name)}` : 'Peran baru'}
                size="xl"
                footer={
                    <>
                        <span className="text-sm text-muted" style={{ marginRight: 'auto' }}>
                            {form.data.permissions.length} izin dipilih
                        </span>
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing}>
                            {editing ? 'Simpan perubahan' : 'Buat peran'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit}>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4" style={{ alignItems: 'start' }}>
                        <Input label="Nama peran" value={form.data.name} onChange={(e) => form.setData('name', e.target.value.toLowerCase())} error={form.errors.name} disabled={nameLocked} placeholder="mis. supervisor" autoFocus={!editing} />
                        {!editing && (
                            <Select
                                label="Mulai dari peran lain"
                                value=""
                                onChange={(e) => {
                                    const src = roles.find((r) => r.name === e.target.value);
                                    if (src) form.setData('permissions', src.permissions.filter((p) => canGrantPrivileged || !PRIVILEGED.includes(p)));
                                }}
                                placeholder="Salin izin…"
                                options={roles.map((r) => ({ value: r.name, label: labelOf(r.name) }))}
                            />
                        )}
                    </div>
                    {form.errors.permissions && <p className="form-error">{form.errors.permissions}</p>}

                    <div className="perm-matrix">
                        {grouped.map((g) => {
                            const keys = g.items.map(([k]) => k);
                            const free = keys.filter((k) => !locked(k));
                            const allOn = free.length > 0 && free.every(has);
                            return (
                                <section key={g.title} className="perm-group">
                                    <header>
                                        <strong>{g.title}</strong>
                                        <button type="button" onClick={() => toggleGroup(keys)} disabled={free.length === 0}>
                                            {allOn ? 'Kosongkan' : 'Pilih semua'}
                                        </button>
                                    </header>
                                    <div>
                                        {g.items.map(([key, label]) => (
                                            <button key={key} type="button" className={cn('perm-item', has(key) && 'is-on')} onClick={() => toggle(key)} disabled={locked(key)} aria-pressed={has(key)} title={locked(key) ? 'Hanya pemilik yang dapat memberikan izin ini' : undefined}>
                                                <span className="perm-check">{locked(key) ? <Lock size={11} /> : has(key) && <Check size={12} />}</span>
                                                {label}
                                            </button>
                                        ))}
                                    </div>
                                </section>
                            );
                        })}
                    </div>
                    <button type="submit" hidden />
                </form>
            </Modal>
        </SettingsLayout>
    );
}
