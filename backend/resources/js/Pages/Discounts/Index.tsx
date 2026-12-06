import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, Dropdown, EmptyState, FilterChips, Input, Modal, PageHeader, Progress, Segmented, Stagger, StatCard, Switch, cn, toast, useConfirm } from '@/Components/ui';
import { CalendarDays, Clock, Copy, Dices, Edit, Gift, MoreVertical, Percent, Plus, Sparkles, Tag, Ticket, Trash2, TrendingDown } from 'lucide-react';
import { formatCompact, formatCurrency, formatDate, formatNumber } from '@/lib/format';

type Status = 'active' | 'inactive' | 'scheduled' | 'expired' | 'exhausted';

type RuleType = 'voucher' | 'auto_time' | 'bogo' | 'bundle';

interface Discount {
    id: number;
    name: string;
    code: string;
    type: 'percentage' | 'fixed';
    rule_type?: RuleType;
    auto_apply?: boolean;
    value: number | string;
    min_order: number | string;
    max_discount?: number | string | null;
    start_date?: string | null;
    end_date?: string | null;
    schedule_days?: number[] | null;
    start_time?: string | null;
    end_time?: string | null;
    buy_qty?: number | null;
    get_qty?: number | null;
    target_product_ids?: number[] | null;
    target_category_ids?: number[] | null;
    usage_count: number;
    usage_limit?: number | null;
    is_active: boolean;
    status: Status;
}

interface SimpleRef {
    id: number;
    name: string;
}

interface DiscountsIndexProps {
    discounts: Discount[];
    stats: { total_discounts: number; active_discounts: number; total_uses: number; discount_given: number };
    categories?: SimpleRef[];
    products?: SimpleRef[];
}

const statusMeta: Record<Status, { label: string; variant: 'success' | 'neutral' | 'info' | 'danger' | 'warning' }> = {
    active: { label: 'Berlaku', variant: 'success' },
    inactive: { label: 'Nonaktif', variant: 'neutral' },
    scheduled: { label: 'Terjadwal', variant: 'info' },
    expired: { label: 'Kedaluwarsa', variant: 'danger' },
    exhausted: { label: 'Kuota habis', variant: 'warning' },
};

const dateOnly = (v?: string | null) => (v ? v.slice(0, 10) : '');
const randomCode = () => `PROMO${Math.random().toString(36).slice(2, 6).toUpperCase()}`;

const dayLabels = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
const ruleLabel: Record<RuleType, string> = { voucher: 'Voucher', auto_time: 'Happy Hour', bogo: 'Beli X Gratis Y', bundle: 'Bundling' };

const describe = (d: Discount) => {
    if (d.rule_type === 'bogo' && d.buy_qty && d.get_qty) {
        return `Beli ${d.buy_qty} Gratis ${d.get_qty}${Number(d.min_order) > 0 ? ` (min. ${formatCurrency(Number(d.min_order))})` : ''}`;
    }
    const value = Number(d.value) || 0;
    const head = d.type === 'percentage' ? `Diskon ${value}%` : `Potongan ${formatCurrency(value)}`;
    const cap = d.type === 'percentage' && Number(d.max_discount) > 0 ? `, maks. ${formatCurrency(Number(d.max_discount))}` : '';
    const min = Number(d.min_order) > 0 ? ` untuk belanja min. ${formatCurrency(Number(d.min_order))}` : '';
    return `${head}${cap}${min}`;
};

export default function DiscountsIndex({ discounts, stats, categories = [] }: DiscountsIndexProps) {
    const confirm = useConfirm();
    const [filter, setFilter] = useState('');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Discount | null>(null);

    const form = useForm({
        name: '',
        code: '',
        type: 'percentage',
        rule_type: 'voucher' as RuleType,
        auto_apply: false,
        value: '',
        min_order: '0',
        max_discount: '',
        start_date: '',
        end_date: '',
        schedule_days: [] as number[],
        start_time: '',
        end_time: '',
        buy_qty: '',
        get_qty: '',
        target_category_ids: [] as number[],
        usage_limit: '',
    });
    const { data, setData, errors } = form;

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        setData('code', randomCode());
        setModalOpen(true);
    };

    const openEdit = (d: Discount) => {
        setEditing(d);
        form.clearErrors();
        form.setData({
            name: d.name,
            code: d.code,
            type: d.type,
            rule_type: d.rule_type ?? 'voucher',
            auto_apply: Boolean(d.auto_apply),
            value: String(Number(d.value)),
            min_order: String(Math.round(Number(d.min_order))),
            max_discount: d.max_discount ? String(Math.round(Number(d.max_discount))) : '',
            start_date: dateOnly(d.start_date),
            end_date: dateOnly(d.end_date),
            schedule_days: d.schedule_days ?? [],
            start_time: d.start_time ?? '',
            end_time: d.end_time ?? '',
            buy_qty: d.buy_qty ? String(d.buy_qty) : '',
            get_qty: d.get_qty ? String(d.get_qty) : '',
            target_category_ids: d.target_category_ids ?? [],
            usage_limit: d.usage_limit ? String(d.usage_limit) : '',
        });
        setModalOpen(true);
    };

    const toggleDay = (day: number) =>
        setData('schedule_days', data.schedule_days.includes(day) ? data.schedule_days.filter((x) => x !== day) : [...data.schedule_days, day]);

    const toggleCategoryTarget = (cid: number) =>
        setData('target_category_ids', data.target_category_ids.includes(cid) ? data.target_category_ids.filter((x) => x !== cid) : [...data.target_category_ids, cid]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            value: d.rule_type === 'bogo' && !d.value ? '0' : d.value,
            start_time: d.start_time || null,
            end_time: d.end_time || null,
            buy_qty: d.buy_qty ? Number(d.buy_qty) : null,
            get_qty: d.get_qty ? Number(d.get_qty) : null,
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                setEditing(null);
            },
        };
        if (editing) form.put(`/discounts/${editing.id}`, options);
        else form.post('/discounts', options);
    };

    const toggle = (d: Discount) => router.post(`/discounts/${d.id}/toggle`, {}, { preserveScroll: true });

    const remove = async (d: Discount) => {
        const ok = await confirm({ title: `Hapus voucher ${d.code}?`, message: `“${d.name}” sudah dipakai ${d.usage_count}×. Riwayat order tidak berubah.`, confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/discounts/${d.id}`, { preserveScroll: true });
    };

    const copy = async (code: string) => {
        try {
            await navigator.clipboard.writeText(code);
            toast.success(`Kode ${code} disalin`);
        } catch {
            toast.info(code);
        }
    };

    const counts = (s: string) => discounts.filter((d) => (s === 'active' ? d.status === 'active' : s === 'ended' ? d.status === 'expired' || d.status === 'exhausted' : d.status === s)).length;
    const visible = filter ? discounts.filter((d) => (filter === 'ended' ? d.status === 'expired' || d.status === 'exhausted' : d.status === filter)) : discounts;

    const previewBase = 100000;
    const previewDiscount = (() => {
        const v = Number(data.value) || 0;
        if (Number(data.min_order) > previewBase) return null;
        let amount = data.type === 'percentage' ? previewBase * (Math.min(v, 100) / 100) : v;
        if (data.type === 'percentage' && Number(data.max_discount) > 0) amount = Math.min(amount, Number(data.max_discount));
        return Math.min(Math.round(amount), previewBase);
    })();

    return (
        <AuthenticatedLayout
            title="Diskon & Voucher"
            header={
                <PageHeader
                    icon={<Ticket size={24} />}
                    title="Diskon & voucher"
                    subtitle="Kode promo yang bisa dipakai kasir saat pembayaran"
                    actions={
                        <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                            Buat voucher
                        </Button>
                    }
                />
            }
        >
            <Head title="Diskon & Voucher" />

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <StatCard label="Voucher" count={stats.total_discounts} icon={<Ticket size={22} />} iconColor="primary" />
                <StatCard label="Sedang berlaku" count={stats.active_discounts} icon={<Gift size={22} />} iconColor="success" />
                <StatCard label="Total pemakaian" count={stats.total_uses} icon={<Tag size={22} />} iconColor="warning" />
                <StatCard label="Diskon diberikan" count={stats.discount_given} format={formatCurrency} icon={<TrendingDown size={22} />} iconColor="danger" hint="dari order lunas" />
            </Stagger>

            <FilterChips
                className="mb-6"
                value={filter}
                onChange={setFilter}
                options={[
                    { value: '', label: 'Semua', count: discounts.length },
                    { value: 'active', label: 'Berlaku', count: counts('active') },
                    { value: 'scheduled', label: 'Terjadwal', count: counts('scheduled') },
                    { value: 'ended', label: 'Berakhir', count: counts('ended') },
                    { value: 'inactive', label: 'Nonaktif', count: counts('inactive') },
                ]}
            />

            {visible.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={<Ticket size={30} />}
                        title={discounts.length === 0 ? 'Belum ada voucher' : 'Tidak ada voucher pada filter ini'}
                        description="Buat kode promo (mis. HEMAT10) untuk menarik pelanggan."
                        action={
                            <Button leftIcon={<Plus size={18} />} onClick={openCreate}>
                                Buat voucher
                            </Button>
                        }
                    />
                </Card>
            ) : (
                <Stagger className="voucher-grid" variant="scale" step={45}>
                    {visible.map((d) => {
                        const meta = statusMeta[d.status];
                        const usage = d.usage_limit ? Math.min(100, (d.usage_count / d.usage_limit) * 100) : null;
                        return (
                            <div key={d.id} className={cn('voucher', `is-${d.status}`, d.type === 'fixed' && 'is-fixed')}>
                                <div className="voucher-value">
                                    {d.type === 'percentage' ? <Percent size={18} /> : <Tag size={18} />}
                                    <strong>{d.type === 'percentage' ? `${Number(d.value)}%` : formatCompact(Number(d.value))}</strong>
                                    <small>{d.type === 'percentage' ? 'OFF' : 'RUPIAH'}</small>
                                </div>
                                <div className="voucher-body">
                                    <div className="voucher-top">
                                        <div style={{ minWidth: 0 }}>
                                            <h3>{d.name}</h3>
                                            <button type="button" className="voucher-code" onClick={() => copy(d.code)} title="Salin kode">
                                                {d.code} <Copy size={12} />
                                            </button>
                                        </div>
                                        <Dropdown
                                            trigger={
                                                <span className="icon-btn" style={{ width: 32, height: 32 }} aria-label={`Menu ${d.code}`}>
                                                    <MoreVertical size={16} />
                                                </span>
                                            }
                                            items={[
                                                { label: 'Ubah', icon: <Edit size={16} />, onClick: () => openEdit(d) },
                                                { label: 'Salin kode', icon: <Copy size={16} />, onClick: () => copy(d.code) },
                                                { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(d), variant: 'danger' as const, divider: true },
                                            ]}
                                        />
                                    </div>
                                    <p className="voucher-desc">{describe(d)}</p>
                                    {(d.auto_apply || (d.rule_type && d.rule_type !== 'voucher')) && (
                                        <div className="flex flex-wrap gap-1.5 mt-1.5">
                                            {d.auto_apply && (
                                                <Badge variant="primary">
                                                    <Sparkles size={11} /> Auto-apply
                                                </Badge>
                                            )}
                                            {d.rule_type && d.rule_type !== 'voucher' && (
                                                <Badge variant="info">{ruleLabel[d.rule_type]}</Badge>
                                            )}
                                            {d.start_time && d.end_time && (
                                                <Badge variant="neutral">
                                                    <Clock size={11} /> {d.start_time}–{d.end_time}
                                                </Badge>
                                            )}
                                        </div>
                                    )}
                                    <div className="voucher-meta">
                                        <span>
                                            <CalendarDays size={13} />
                                            {d.start_date || d.end_date ? `${d.start_date ? formatDate(d.start_date, { day: 'numeric', month: 'short' }) : 'Sekarang'} – ${d.end_date ? formatDate(d.end_date, { day: 'numeric', month: 'short', year: 'numeric' }) : 'Tanpa batas'}` : 'Tanpa batas waktu'}
                                        </span>
                                    </div>
                                    <div className="voucher-usage">
                                        <div>
                                            <span>
                                                Dipakai <strong>{formatNumber(d.usage_count)}</strong>
                                                {d.usage_limit ? ` / ${formatNumber(d.usage_limit)}` : '×'}
                                            </span>
                                            <Badge variant={meta.variant} dot>
                                                {meta.label}
                                            </Badge>
                                        </div>
                                        {usage !== null && <Progress value={usage} variant={usage >= 100 ? 'danger' : usage >= 80 ? 'warning' : 'primary'} />}
                                    </div>
                                    <div className="voucher-switch">
                                        <Switch checked={d.is_active} onChange={() => toggle(d)} label={d.is_active ? 'Aktif' : 'Nonaktif'} />
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </Stagger>
            )}

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah voucher' : 'Buat voucher'}
                size="lg"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setModalOpen(false)}>
                            Batal
                        </Button>
                        <Button onClick={submit} isLoading={form.processing}>
                            {editing ? 'Simpan perubahan' : 'Buat voucher'}
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit}>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <Input label="Nama promo" value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} placeholder="mis. Diskon Gajian" autoFocus />
                        <Input
                            label="Kode voucher"
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value.toUpperCase().replace(/\s/g, ''))}
                            error={errors.code}
                            rightAddon={
                                <button type="button" className="input-clear" title="Acak kode" onClick={() => setData('code', randomCode())}>
                                    <Dices size={17} />
                                </button>
                            }
                        />
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                        <Segmented
                            value={data.rule_type}
                            onChange={(v) => setData((prev) => ({ ...prev, rule_type: v, auto_apply: v !== 'voucher' ? true : prev.auto_apply }))}
                            options={[
                                { value: 'voucher', label: 'Voucher' },
                                { value: 'auto_time', label: 'Happy Hour' },
                                { value: 'bogo', label: 'Beli X Gratis Y' },
                            ]}
                        />
                        <div className="flex items-center">
                            <Switch checked={data.auto_apply} onChange={(v) => setData('auto_apply', v)} label="Auto-apply di kasir" description="Diterapkan otomatis tanpa kode" />
                        </div>
                    </div>

                    {data.rule_type === 'bogo' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                            <Input label="Beli (qty)" type="number" min={1} value={data.buy_qty} onChange={(e) => setData('buy_qty', e.target.value)} placeholder="mis. 2" />
                            <Input label="Gratis (qty)" type="number" min={1} value={data.get_qty} onChange={(e) => setData('get_qty', e.target.value)} placeholder="mis. 1" />
                            <Input label="Maks. potongan (Rp)" type="number" min={0} value={data.max_discount} onChange={(e) => setData('max_discount', e.target.value)} placeholder="Tanpa batas" />
                        </div>
                    ) : (
                        <>
                            <Segmented
                                value={data.type as 'percentage' | 'fixed'}
                                onChange={(v) => setData('type', v)}
                                options={[
                                    { value: 'percentage', label: 'Persen (%)', icon: <Percent size={15} /> },
                                    { value: 'fixed', label: 'Nominal (Rp)', icon: <Tag size={15} /> },
                                ]}
                            />
                            <div style={{ height: 16 }} />

                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <Input label={data.type === 'percentage' ? 'Besar diskon (%)' : 'Potongan (Rp)'} type="number" min={0} max={data.type === 'percentage' ? 100 : undefined} value={data.value} onChange={(e) => setData('value', e.target.value)} error={errors.value} />
                                <Input label="Minimal belanja (Rp)" type="number" min={0} value={data.min_order} onChange={(e) => setData('min_order', e.target.value)} error={errors.min_order} />
                                {data.type === 'percentage' && <Input label="Maks. potongan (Rp)" type="number" min={0} value={data.max_discount} onChange={(e) => setData('max_discount', e.target.value)} error={errors.max_discount} placeholder="Tanpa batas" />}
                            </div>
                        </>
                    )}

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-2">
                        <Input label="Jam mulai (opsional)" type="time" value={data.start_time} onChange={(e) => setData('start_time', e.target.value)} error={errors.start_time} />
                        <Input label="Jam selesai (opsional)" type="time" value={data.end_time} onChange={(e) => setData('end_time', e.target.value)} error={errors.end_time} />
                    </div>

                    <div className="mt-2 mb-3">
                        <span className="block text-xs font-medium text-muted mb-1.5">Hari berlaku (kosongkan = setiap hari)</span>
                        <div className="flex flex-wrap gap-1.5">
                            {dayLabels.map((lbl, idx) => {
                                const on = data.schedule_days.includes(idx);
                                return (
                                    <Button key={lbl} type="button" size="sm" variant={on ? 'primary' : 'secondary'} onClick={() => toggleDay(idx)}>
                                        {lbl}
                                    </Button>
                                );
                            })}
                        </div>
                    </div>

                    {categories.length > 0 && (
                        <div className="mb-3">
                            <span className="block text-xs font-medium text-muted mb-1.5">Kategori target (kosongkan = semua produk)</span>
                            <div className="flex flex-wrap gap-1.5">
                                {categories.map((cat) => {
                                    const on = data.target_category_ids.includes(cat.id);
                                    return (
                                        <Button key={cat.id} type="button" size="sm" variant={on ? 'primary' : 'secondary'} onClick={() => toggleCategoryTarget(cat.id)}>
                                            {cat.name}
                                        </Button>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <Input label="Mulai" type="date" value={data.start_date} onChange={(e) => setData('start_date', e.target.value)} error={errors.start_date} />
                        <Input label="Berakhir" type="date" min={data.start_date || undefined} value={data.end_date} onChange={(e) => setData('end_date', e.target.value)} error={errors.end_date} />
                        <Input label="Kuota pemakaian" type="number" min={1} value={data.usage_limit} onChange={(e) => setData('usage_limit', e.target.value)} error={errors.usage_limit} placeholder="Tanpa batas" />
                    </div>

                    <div className="voucher-preview">
                        <small>Contoh untuk belanja {formatCurrency(previewBase)}</small>
                        {previewDiscount === null ? <strong>Belum memenuhi minimal belanja</strong> : <strong>Hemat {formatCurrency(previewDiscount)} → bayar {formatCurrency(previewBase - previewDiscount)}</strong>}
                    </div>
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
