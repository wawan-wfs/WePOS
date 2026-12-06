import React, { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import { Avatar, Badge, Button, Card, CardBody, Dropdown, FilterChips, Input, Modal, Pagination, SearchInput, Select, Stagger, StatCard, Switch, Table, useConfirm } from '@/Components/ui';
import { Edit, Eye, EyeOff, KeyRound, Lock, MoreVertical, Plus, ShieldCheck, Trash2, UserCheck, UserX, Users } from 'lucide-react';
import { useFilters } from '@/hooks/useUtility';
import { formatDate } from '@/lib/format';
import type { PageProps, PaginatedData, User } from '@/types';

interface RoleOption {
    id: number;
    name: string;
}

interface EmployeesIndexProps {
    employees: PaginatedData<User & { phone?: string | null }>;
    roles: RoleOption[];
    stats: { total: number; active: number; inactive: number; by_role: Record<string, number> };
    filters: { search: string; role: string; is_active: string };
    intent: 'new' | null;
    editId: number | null;
    canAssignOwner: boolean;
}

type Employee = EmployeesIndexProps['employees']['data'][number];

const roleLabel: Record<string, string> = { owner: 'Pemilik', manager: 'Manajer', cashier: 'Kasir', inventory: 'Inventori', finance: 'Keuangan', viewer: 'Pengamat' };
const roleTone: Record<string, 'primary' | 'success' | 'warning' | 'info' | 'neutral'> = { owner: 'primary', manager: 'success', cashier: 'warning', inventory: 'info', finance: 'info', viewer: 'neutral' };
const labelOf = (name: string) => roleLabel[name] ?? name.charAt(0).toUpperCase() + name.slice(1);

export default function EmployeesIndex({ employees, roles, stats, filters: initial, intent, editId, canAssignOwner }: EmployeesIndexProps) {
    const confirm = useConfirm();
    const meId = usePage<PageProps>().props.auth?.user?.id;
    const { filters, setFilter, setFilters } = useFilters('/employees', initial, { only: ['employees', 'filters', 'stats'] });
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Employee | null>(null);
    const [showPw, setShowPw] = useState(false);
    const [pinTarget, setPinTarget] = useState<Employee | null>(null);
    const [pinValue, setPinValue] = useState('');
    const [pinBusy, setPinBusy] = useState(false);

    const form = useForm({ name: '', email: '', phone: '', role: 'cashier', password: '', commission_rate: '0', is_active: true });
    const assignable = roles.filter((r) => canAssignOwner || r.name !== 'owner');

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        setShowPw(false);
        setModalOpen(true);
    };

    const openEdit = (e: Employee) => {
        setEditing(e);
        form.clearErrors();
        setShowPw(false);
        form.setData({
            name: e.name,
            email: e.email,
            phone: e.phone ?? '',
            role: e.roles?.[0]?.name ?? 'cashier',
            password: '',
            commission_rate: String(e.commission_rate ?? 0),
            is_active: e.is_active !== false,
        });
        setModalOpen(true);
    };

    // legacy /employees/create and /employees/{id}/edit land here with a hint
    useEffect(() => {
        if (intent === 'new') openCreate();
        else if (editId) {
            const target = employees.data.find((e) => e.id === editId);
            if (target) openEdit(target);
        }
        if (intent || editId) window.history.replaceState({}, '', '/employees');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                setEditing(null);
            },
        };
        if (editing) form.put(`/employees/${editing.id}`, options);
        else form.post('/employees', options);
    };

    const toggle = (e: Employee) => router.post(`/employees/${e.id}/toggle-status`, {}, { preserveScroll: true });

    const remove = async (e: Employee) => {
        const ok = await confirm({ title: `Hapus ${e.name}?`, message: 'Akun akan dihapus permanen dan tidak bisa login lagi. Riwayat transaksi tetap tersimpan.', confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/employees/${e.id}`, { preserveScroll: true });
    };

    const openPinModal = (e: Employee) => {
        setPinTarget(e);
        setPinValue('');
    };

    const submitPin = (ev: React.FormEvent) => {
        ev.preventDefault();
        if (!pinTarget) return;
        setPinBusy(true);
        router.post(
            `/employees/${pinTarget.id}/pin`,
            { pin: pinValue.trim() ? pinValue.trim() : null },
            {
                preserveScroll: true,
                onSuccess: () => setPinTarget(null),
                onFinish: () => setPinBusy(false),
            }
        );
    };

    const hasFilters = !!(filters.search || filters.role || filters.is_active);

    const columns = [
        {
            key: 'name',
            header: 'Karyawan',
            render: (e: Employee) => (
                <div className="flex items-center gap-3">
                    <Avatar fallback={e.name} />
                    <div className="min-w-0">
                        <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                            {e.name}
                        </p>
                        <p className="text-xs text-muted">{e.email}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'role',
            header: 'Peran',
            render: (e: Employee) => {
                const r = e.roles?.[0]?.name ?? '—';
                return (
                    <div className="flex items-center gap-1.5 flex-wrap">
                        <Badge variant={roleTone[r] ?? 'neutral'}>
                            <ShieldCheck size={12} /> {labelOf(r)}
                        </Badge>
                        {e.has_pin && (
                            <Badge variant="info">
                                <Lock size={11} /> PIN
                            </Badge>
                        )}
                        {Number(e.commission_rate ?? 0) > 0 && (
                            <Badge variant="success">Komisi {Number(e.commission_rate)}%</Badge>
                        )}
                    </div>
                );
            },
        },
        { key: 'phone', header: 'Telepon', render: (e: Employee) => <span className="text-sm">{e.phone || '—'}</span> },
        {
            key: 'status',
            header: 'Aktif',
            render: (e: Employee) => (
                <div onClick={(ev) => ev.stopPropagation()}>
                    <Switch checked={e.is_active !== false} onChange={() => toggle(e)} disabled={e.id === meId || (e.roles?.[0]?.name === 'owner' && !canAssignOwner)} />
                </div>
            ),
        },
        { key: 'joined', header: 'Bergabung', render: (e: Employee) => <span className="text-sm text-muted">{formatDate(e.created_at, { day: 'numeric', month: 'short', year: 'numeric' })}</span> },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (e: Employee) => (
                <div onClick={(ev) => ev.stopPropagation()}>
                    <Dropdown
                        trigger={
                            <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label={`Menu ${e.name}`}>
                                <MoreVertical size={16} />
                            </span>
                        }
                        items={[
                            { label: 'Ubah', icon: <Edit size={16} />, onClick: () => openEdit(e) },
                            { label: e.has_pin ? 'Ubah PIN' : 'Atur PIN', icon: <Lock size={16} />, onClick: () => openPinModal(e) },
                            { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(e), variant: 'danger' as const, divider: true, disabled: e.id === meId },
                        ]}
                    />
                </div>
            ),
        },
    ];

    return (
        <SettingsLayout
            title="Karyawan"
            subtitle="Akun pengguna dan hak aksesnya"
            icon={<Users size={24} />}
            actions={
                <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                    Tambah karyawan
                </Button>
            }
        >
            <Head title="Karyawan" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-3 gap-4">
                <StatCard label="Total akun" count={stats.total} icon={<Users size={22} />} iconColor="primary" />
                <StatCard label="Aktif" count={stats.active} icon={<UserCheck size={22} />} iconColor="success" />
                <StatCard label="Nonaktif" count={stats.inactive} icon={<UserX size={22} />} iconColor="danger" hint="tidak bisa login" />
            </Stagger>

            <Card>
                <CardBody>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4" style={{ alignItems: 'end' }}>
                        <div className="md:col-span-2">
                            <SearchInput placeholder="Cari nama atau email…" value={filters.search} onChange={(e) => setFilter('search', e.target.value)} onClear={() => setFilter('search', '')} />
                        </div>
                        <Select value={filters.role} onChange={(e) => setFilter('role', e.target.value)} options={[{ value: '', label: 'Semua peran' }, ...roles.map((r) => ({ value: r.name, label: `${labelOf(r.name)} (${stats.by_role[r.name] ?? 0})` }))]} />
                    </div>
                    <div className="flex items-center justify-between gap-4 flex-wrap mt-4">
                        <FilterChips
                            value={filters.is_active}
                            onChange={(v) => setFilter('is_active', v)}
                            options={[
                                { value: '', label: 'Semua', count: stats.total },
                                { value: 'true', label: 'Aktif', count: stats.active },
                                { value: 'false', label: 'Nonaktif', count: stats.inactive },
                            ]}
                        />
                        {hasFilters && (
                            <Button variant="ghost" size="sm" onClick={() => setFilters({ search: '', role: '', is_active: '' })}>
                                Reset filter
                            </Button>
                        )}
                    </div>
                </CardBody>
            </Card>

            <Table columns={columns} data={employees.data} keyExtractor={(e) => e.id} onRowClick={openEdit} emptyMessage={hasFilters ? 'Tidak ada karyawan yang cocok' : 'Belum ada karyawan'} emptyIcon={<Users size={30} />} />
            <Pagination links={employees.links} from={employees.from} to={employees.to} total={employees.total} noun="karyawan" />

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah karyawan' : 'Tambah karyawan'}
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
                    <Input label="Nama lengkap" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} autoFocus />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="Email (untuk login)" type="email" autoComplete="off" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                        <Input label="Telepon" type="tel" inputMode="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} error={form.errors.phone} />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Select label="Peran" value={form.data.role} onChange={(e) => form.setData('role', e.target.value)} error={form.errors.role} options={assignable.map((r) => ({ value: r.name, label: labelOf(r.name) }))} />
                        <Input
                            label="Komisi penjualan (%)"
                            type="number"
                            min={0}
                            max={100}
                            step="0.5"
                            value={form.data.commission_rate}
                            onChange={(e) => form.setData('commission_rate', e.target.value)}
                            error={form.errors.commission_rate}
                            rightAddon={<span className="text-xs text-muted">%</span>}
                        />
                    </div>
                    <Input
                        label={editing ? 'Password baru (kosongkan jika tidak diubah)' : 'Password'}
                        type={showPw ? 'text' : 'password'}
                        autoComplete="new-password"
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        error={form.errors.password}
                        leftAddon={<KeyRound size={16} />}
                        rightAddon={
                            <button type="button" className="input-clear" onClick={() => setShowPw((v) => !v)} aria-label={showPw ? 'Sembunyikan password' : 'Tampilkan password'}>
                                {showPw ? <EyeOff size={17} /> : <Eye size={17} />}
                            </button>
                        }
                    />
                    <Switch checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} label="Akun aktif" description="Akun nonaktif tidak bisa login." />
                    <button type="submit" hidden />
                </form>
            </Modal>

            <Modal
                isOpen={!!pinTarget}
                onClose={() => !pinBusy && setPinTarget(null)}
                title={`PIN Supervisor · ${pinTarget?.name ?? ''}`}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setPinTarget(null)} disabled={pinBusy}>
                            Batal
                        </Button>
                        <Button onClick={submitPin} isLoading={pinBusy} disabled={pinValue.length > 0 && pinValue.length !== 6}>
                            {pinValue.length === 0 && pinTarget?.has_pin ? 'Hapus PIN' : 'Simpan PIN'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submitPin} className="space-y-3">
                    <p className="text-xs text-muted">
                        Masukkan 6 digit angka PIN untuk otorisasi void/refund cepat di kasir. Kosongkan jika ingin menghapus PIN yang sudah tersimpan.
                    </p>
                    <Input
                        label="PIN 6 digit"
                        type="password"
                        inputMode="numeric"
                        maxLength={6}
                        placeholder="••••••"
                        value={pinValue}
                        onChange={(e) => setPinValue(e.target.value.replace(/\D/g, '').slice(0, 6))}
                        leftAddon={<Lock size={15} />}
                        autoFocus
                    />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </SettingsLayout>
    );
}
