import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, BarRow, Button, Card, CardBody, CardHeader, CardTitle, DonutChart, Dropdown, FilterChips, Input, Modal, PageHeader, Pagination, SearchInput, Stagger, StatCard, Table, Textarea, useConfirm } from '@/Components/ui';
import type { DonutDatum } from '@/Components/ui/charts';
import { CalendarDays, Download, Edit, FilterX, MoreVertical, Plus, Receipt, Trash2, TrendingDown, Wallet } from 'lucide-react';
import { useFilters } from '@/hooks/useUtility';
import { formatCurrency, formatCurrencyCompact, formatDate, percentChange } from '@/lib/format';
import type { PaginatedData } from '@/types';

interface Expense {
    id: number;
    description: string;
    amount: number | string;
    category: string | null;
    date: string;
    reference: string | null;
    notes: string | null;
    user?: { id: number; name: string } | null;
}

interface ExpensesIndexProps {
    expenses: PaginatedData<Expense>;
    stats: { total_today: number; total_month: number; previous_month_to_date: number; count_month: number };
    breakdown: Array<{ category: string; total: number; count: number }>;
    daily: number[];
    categories: string[];
    filters: { search: string; category: string; from: string; to: string };
}

const palette = ['#ef4444', '#f59e0b', '#6366f1', '#10b981', '#06b6d4', '#ec4899', '#8b5cf6', '#94a3b8'];
/** Stable colour per category name so the pills, bars and donut always agree. */
const colorOf = (cat: string | null) => {
    const name = cat || 'Lainnya';
    let h = 0;
    for (let i = 0; i < name.length; i++) h = (h * 31 + name.charCodeAt(i)) >>> 0;
    return palette[h % palette.length];
};
const dateOnly = (iso: string) => iso.slice(0, 10);
const today = () => new Date().toISOString().slice(0, 10);

export default function ExpensesIndex({ expenses, stats, breakdown, daily, categories, filters: initial }: ExpensesIndexProps) {
    const confirm = useConfirm();
    const { filters, setFilter, setFilters } = useFilters('/expenses', initial, { only: ['expenses', 'filters'] });
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Expense | null>(null);
    const hasFilters = !!(filters.search || filters.category || filters.from || filters.to);

    const form = useForm({ description: '', amount: '', category: '', date: today(), reference: '', notes: '' });


    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (e: Expense) => {
        setEditing(e);
        form.clearErrors();
        form.setData({ description: e.description, amount: String(Math.round(Number(e.amount))), category: e.category || '', date: dateOnly(e.date), reference: e.reference || '', notes: e.notes || '' });
        setModalOpen(true);
    };

    const submit = (ev: React.FormEvent) => {
        ev.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                form.reset();
                setEditing(null);
            },
        };
        if (editing) form.put(`/expenses/${editing.id}`, options);
        else form.post('/expenses', options);
    };

    const remove = async (e: Expense) => {
        const ok = await confirm({ title: 'Hapus pengeluaran?', message: `“${e.description}” sebesar ${formatCurrency(Number(e.amount))} akan dihapus.`, confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/expenses/${e.id}`, { preserveScroll: true });
    };

    const monthDelta = percentChange(stats.total_month, stats.previous_month_to_date);
    const donut: DonutDatum[] = breakdown.map((b) => ({ label: b.category, value: b.total, color: colorOf(b.category) }));
    const maxCat = Math.max(1, ...breakdown.map((b) => b.total));

    const columns = [
        {
            key: 'description',
            header: 'Pengeluaran',
            render: (e: Expense) => (
                <div className="flex items-center gap-3">
                    <div className="icon-tile icon-tile-danger" style={{ width: 40, height: 40 }}>
                        <Receipt size={18} />
                    </div>
                    <div className="min-w-0">
                        <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                            {e.description}
                        </p>
                        <p className="text-xs text-muted">
                            {e.reference ? `Ref ${e.reference}` : 'Tanpa referensi'}
                            {e.user?.name ? ` • ${e.user.name}` : ''}
                        </p>
                    </div>
                </div>
            ),
        },
        {
            key: 'category',
            header: 'Kategori',
            render: (e: Expense) => (
                <span className="cat-pill" style={{ ['--c' as string]: colorOf(e.category) } as React.CSSProperties}>
                    {e.category || 'Lainnya'}
                </span>
            ),
        },
        { key: 'date', header: 'Tanggal', render: (e: Expense) => <span className="text-sm">{formatDate(e.date, { day: 'numeric', month: 'short', year: 'numeric' })}</span> },
        {
            key: 'amount',
            header: 'Jumlah',
            className: 'text-right',
            render: (e: Expense) => (
                <span className="font-bold tabular-nums" style={{ color: 'var(--color-danger-500)' }}>
                    −{formatCurrency(Number(e.amount))}
                </span>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (e: Expense) => (
                <div onClick={(ev) => ev.stopPropagation()}>
                    <Dropdown
                        trigger={
                            <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label="Aksi pengeluaran">
                                <MoreVertical size={16} />
                            </span>
                        }
                        items={[
                            { label: 'Ubah', icon: <Edit size={16} />, onClick: () => openEdit(e) },
                            { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(e), variant: 'danger' as const, divider: true },
                        ]}
                    />
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Pengeluaran"
            header={
                <PageHeader
                    icon={<Wallet size={24} />}
                    title="Pengeluaran"
                    subtitle="Catat dan pantau biaya operasional"
                    actions={
                        <>
                            <a href="/export/expenses">
                                <Button variant="secondary" leftIcon={<Download size={18} />}>
                                    Ekspor CSV
                                </Button>
                            </a>
                            <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                                Tambah pengeluaran
                            </Button>
                        </>
                    }
                />
            }
        >
            <Head title="Pengeluaran" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
                <StatCard label="Hari ini" count={stats.total_today} format={formatCurrency} icon={<CalendarDays size={22} />} iconColor="warning" sparkline={daily} />
                <StatCard
                    label="Bulan ini"
                    count={stats.total_month}
                    format={formatCurrency}
                    icon={<TrendingDown size={22} />}
                    iconColor="danger"
                    change={monthDelta === null ? null : { value: monthDelta, type: monthDelta > 0.05 ? 'up' : monthDelta < -0.05 ? 'down' : 'flat', suffix: 'vs bulan lalu' }}
                />
                <StatCard label="Transaksi bulan ini" count={stats.count_month} icon={<Receipt size={22} />} iconColor="primary" hint={stats.count_month ? `rata-rata ${formatCurrencyCompact(stats.total_month / stats.count_month)}` : undefined} />
            </Stagger>

            {breakdown.length > 0 && (
                <Card className="mb-6">
                    <CardHeader>
                        <CardTitle>Ke mana uang keluar bulan ini</CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="expense-split">
                            <DonutChart data={donut} size={170} thickness={20} centerLabel={formatCurrencyCompact(stats.total_month)} centerSub="bulan ini" />
                            <div className="space-y-3" style={{ flex: 1, minWidth: 220 }}>
                                {breakdown.slice(0, 6).map((b, i) => (
                                    <BarRow key={b.category} index={i} label={b.category} value={b.total} max={maxCat} color={colorOf(b.category)} sub={`${b.count} transaksi`} right={formatCurrency(b.total)} />
                                ))}
                            </div>
                        </div>
                    </CardBody>
                </Card>
            )}

            <Card className="mb-6">
                <CardBody>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4" style={{ alignItems: 'end' }}>
                        <SearchInput placeholder="Cari deskripsi atau referensi…" value={filters.search} onChange={(e) => setFilter('search', e.target.value)} onClear={() => setFilter('search', '')} />
                        <Input type="date" aria-label="Dari tanggal" value={filters.from} max={filters.to || undefined} onChange={(e) => setFilter('from', e.target.value)} />
                        <Input type="date" aria-label="Sampai tanggal" value={filters.to} min={filters.from || undefined} onChange={(e) => setFilter('to', e.target.value)} />
                    </div>
                    <div className="flex items-center justify-between gap-4 flex-wrap mt-4">
                        <FilterChips value={filters.category} onChange={(v) => setFilter('category', v)} options={[{ value: '', label: 'Semua' }, ...categories.map((c) => ({ value: c, label: c }))]} />
                        {hasFilters && (
                            <Button variant="ghost" size="sm" leftIcon={<FilterX size={16} />} onClick={() => setFilters({ search: '', category: '', from: '', to: '' })}>
                                Reset filter
                            </Button>
                        )}
                    </div>
                </CardBody>
            </Card>

            <Table
                columns={columns}
                data={expenses.data}
                keyExtractor={(e) => e.id}
                onRowClick={openEdit}
                emptyMessage={hasFilters ? 'Tidak ada pengeluaran yang cocok' : 'Belum ada pengeluaran'}
                emptyDescription={hasFilters ? 'Ubah atau reset filter.' : 'Catat belanja bahan, gaji, listrik, dan biaya lain di sini.'}
                emptyIcon={<Wallet size={30} />}
            />

            <Pagination links={expenses.links} from={expenses.from} to={expenses.to} total={expenses.total} noun="pengeluaran" />

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah pengeluaran' : 'Tambah pengeluaran'}
                size="md"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing}>
                            {editing ? 'Simpan perubahan' : 'Simpan'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit}>
                    <Input label="Deskripsi" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} placeholder="mis. Belanja bahan baku" autoFocus />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="Jumlah (Rp)" type="number" inputMode="numeric" min={0} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} error={form.errors.amount} leftAddon={<span className="text-sm">Rp</span>} />
                        <Input label="Tanggal" type="date" max={today()} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} error={form.errors.date} />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <Input label="Kategori" list="expense-categories" value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} error={form.errors.category} placeholder="Pilih / ketik baru" />
                            <datalist id="expense-categories">
                                {categories.map((c) => (
                                    <option key={c} value={c} />
                                ))}
                            </datalist>
                        </div>
                        <Input label="No. referensi" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} error={form.errors.reference} placeholder="Nota / invoice" />
                    </div>
                    <Textarea label="Catatan" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={form.errors.notes} />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
