import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Avatar, Button, Card, CardBody, Dropdown, FilterChips, Input, Modal, PageHeader, Pagination, SearchInput, Select, Stagger, StatCard, Table, Textarea, useConfirm } from '@/Components/ui';
import { Cake, Crown, Edit, Eye, FilterX, Mail, MoreVertical, Phone, Plus, Repeat, Star, Trash2, UserPlus, Users } from 'lucide-react';
import { TierBadge, tierOf } from '@/Components/TierBadge';
import { useFilters } from '@/hooks/useUtility';
import { formatCurrency, formatNumber } from '@/lib/format';
import type { Customer, PaginatedData } from '@/types';

interface CustomersIndexProps {
    customers: PaginatedData<Customer>;
    tierCounts: Record<'bronze' | 'silver' | 'gold' | 'platinum', number>;
    stats: { total: number; new_this_month: number; total_points: number; top_spender: string; repeat_rate: number };
    filters: { search: string; tier: string; sort: string; dir: string };
}

const sortOptions = [
    { value: 'name:asc', label: 'Nama A–Z' },
    { value: 'total_spent:desc', label: 'Belanja terbesar' },
    { value: 'loyalty_points:desc', label: 'Poin terbanyak' },
    { value: 'total_transactions:desc', label: 'Paling sering datang' },
    { value: 'created_at:desc', label: 'Terbaru' },
];

export default function CustomersIndex({ customers, tierCounts, stats, filters: initial }: CustomersIndexProps) {
    const confirm = useConfirm();
    const { filters, setFilter, setFilters } = useFilters('/customers', initial, { only: ['customers', 'filters', 'tierCounts', 'stats'] });
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Customer | null>(null);
    const hasFilters = !!(filters.search || filters.tier);

    const form = useForm({ name: '', phone: '', email: '', address: '', notes: '', birthday: '' });

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (c: Customer) => {
        setEditing(c);
        form.clearErrors();
        form.setData({ name: c.name, phone: c.phone || '', email: c.email || '', address: c.address || '', notes: c.notes || '', birthday: c.birthday || '' });
        setModalOpen(true);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                form.reset();
                setEditing(null);
            },
        };
        if (editing) form.put(`/customers/${editing.id}`, options);
        else form.post('/customers', options);
    };

    const remove = async (c: Customer) => {
        const ok = await confirm({
            title: `Hapus ${c.name}?`,
            message: 'Data pelanggan dan poin loyalitasnya akan dihapus. Riwayat order tetap tersimpan.',
            confirmText: 'Ya, hapus',
        });
        if (ok) router.delete(`/customers/${c.id}`, { preserveScroll: true });
    };

    const columns = [
        {
            key: 'name',
            header: 'Pelanggan',
            render: (c: Customer) => (
                <div className="flex items-center gap-3">
                    <Avatar fallback={c.name} />
                    <div className="min-w-0">
                        <div className="cust-name">
                            <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                                {c.name}
                            </p>
                            <TierBadge tier={c.tier ?? tierOf(c.loyalty_points)} />
                        </div>
                        <div className="cust-contact">
                            {c.phone && (
                                <span>
                                    <Phone size={12} /> {c.phone}
                                </span>
                            )}
                            {c.email && (
                                <span>
                                    <Mail size={12} /> {c.email}
                                </span>
                            )}
                            {c.birthday && (
                                <span>
                                    <Cake size={12} /> {new Date(c.birthday).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })}
                                </span>
                            )}
                        </div>
                    </div>
                </div>
            ),
        },
        {
            key: 'points',
            header: 'Poin',
            render: (c: Customer) => (
                <span className="inline-flex items-center gap-2 font-semibold tabular-nums">
                    <Star size={15} style={{ color: 'var(--color-warning-500)' }} />
                    {formatNumber(c.loyalty_points)}
                </span>
            ),
        },
        { key: 'transactions', header: 'Kunjungan', render: (c: Customer) => <span className="tabular-nums">{c.total_transactions}×</span> },
        {
            key: 'total_spent',
            header: 'Total belanja',
            render: (c: Customer) => (
                <span className="font-bold tabular-nums" style={{ color: 'var(--color-success-500)' }}>
                    {formatCurrency(c.total_spent)}
                </span>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (c: Customer) => (
                <div className="flex items-center justify-end gap-1" onClick={(e) => e.stopPropagation()}>
                    <Link href={`/customers/${c.id}`}>
                        <Button variant="ghost" size="sm" className="btn-icon" aria-label={`Detail ${c.name}`}>
                            <Eye size={16} />
                        </Button>
                    </Link>
                    <Dropdown
                        trigger={
                            <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label={`Menu ${c.name}`}>
                                <MoreVertical size={16} />
                            </span>
                        }
                        items={[
                            { label: 'Ubah data', icon: <Edit size={16} />, onClick: () => openEdit(c) },
                            { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(c), variant: 'danger' as const, divider: true },
                        ]}
                    />
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Pelanggan"
            header={
                <PageHeader
                    icon={<Users size={24} />}
                    title="Pelanggan"
                    subtitle="Data pelanggan dan program loyalitas"
                    actions={
                        <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                            Tambah pelanggan
                        </Button>
                    }
                />
            }
        >
            <Head title="Pelanggan" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Total pelanggan" count={stats.total} icon={<Users size={22} />} iconColor="primary" hint={`${stats.new_this_month} baru bulan ini`} />
                <StatCard label="Pelanggan setia" count={stats.repeat_rate} format={(n) => `${n}%`} icon={<Repeat size={22} />} iconColor="success" hint="datang lebih dari sekali" />
                <StatCard label="Total poin beredar" count={stats.total_points} icon={<Star size={22} />} iconColor="warning" />
                <StatCard label="Pelanggan terbaik" value={stats.top_spender} icon={<Crown size={22} />} iconColor="primary" hint="belanja terbesar" />
            </Stagger>

            <Card className="mb-6">
                <CardBody>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4" style={{ alignItems: 'end' }}>
                        <div className="md:col-span-2">
                            <SearchInput placeholder="Cari nama, telepon, atau email…" value={filters.search} onChange={(e) => setFilter('search', e.target.value)} onClear={() => setFilter('search', '')} />
                        </div>
                        <Select
                            value={`${filters.sort}:${filters.dir}`}
                            onChange={(e) => {
                                const [sort, dir] = e.target.value.split(':');
                                setFilters({ ...filters, sort, dir });
                            }}
                            options={sortOptions}
                        />
                    </div>
                    <div className="flex items-center justify-between gap-4 flex-wrap mt-4">
                        <FilterChips
                            value={filters.tier}
                            onChange={(v) => setFilter('tier', v)}
                            options={[
                                { value: '', label: 'Semua tier' },
                                { value: 'platinum', label: 'Platinum', count: tierCounts.platinum },
                                { value: 'gold', label: 'Gold', count: tierCounts.gold },
                                { value: 'silver', label: 'Silver', count: tierCounts.silver },
                                { value: 'bronze', label: 'Bronze', count: tierCounts.bronze },
                            ]}
                        />
                        {hasFilters && (
                            <Button variant="ghost" size="sm" leftIcon={<FilterX size={16} />} onClick={() => setFilters({ ...filters, search: '', tier: '' })}>
                                Reset filter
                            </Button>
                        )}
                    </div>
                </CardBody>
            </Card>

            <Table
                columns={columns}
                data={customers.data}
                keyExtractor={(c) => c.id}
                onRowClick={(c) => router.visit(`/customers/${c.id}`)}
                emptyMessage={hasFilters ? 'Tidak ada pelanggan yang cocok' : 'Belum ada pelanggan'}
                emptyDescription={hasFilters ? 'Ubah atau reset filter pencarian.' : 'Tambahkan pelanggan agar poin loyalitas bisa terkumpul.'}
                emptyIcon={<UserPlus size={30} />}
            />

            <Pagination links={customers.links} from={customers.from} to={customers.to} total={customers.total} noun="pelanggan" />

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah pelanggan' : 'Tambah pelanggan'}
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
                    <Input label="Nama" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} autoFocus />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="Telepon" type="tel" inputMode="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} error={form.errors.phone} />
                        <Input label="Tanggal lahir" type="date" max={new Date().toISOString().slice(0, 10)} value={form.data.birthday} onChange={(e) => form.setData('birthday', e.target.value)} error={form.errors.birthday} />
                    </div>
                    <Input label="Email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                    <Input label="Alamat" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} error={form.errors.address} />
                    <Textarea label="Catatan" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={form.errors.notes} placeholder="Alergi, preferensi, dll." />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
