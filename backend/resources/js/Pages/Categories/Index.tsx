import React, { useEffect, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, Dropdown, EmptyState, Input, Modal, PageHeader, Select, Stagger, Switch, Textarea, cn, useConfirm } from '@/Components/ui';
import { ArrowDown, ArrowUp, CornerDownRight, Edit, Layers, MoreVertical, Plus, Trash2 } from 'lucide-react';
import type { Category } from '@/types';

type Cat = Category & { products_count?: number; children?: Cat[]; parent_id?: number | null };

interface CategoriesIndexProps {
    categories: Cat[];
    parentOptions: Array<{ id: number; name: string }>;
    intent: 'new' | null;
    editId: number | null;
}

export default function CategoriesIndex({ categories, parentOptions, intent, editId }: CategoriesIndexProps) {
    const confirm = useConfirm();
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<Cat | null>(null);
    const form = useForm({ name: '', description: '', parent_id: '', is_active: true });

    const flat = categories.flatMap((c) => [c, ...(c.children ?? [])]);
    const totalProducts = flat.reduce((s, c) => s + (c.products_count ?? 0), 0);

    const openCreate = (parentId = '') => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        form.setData('parent_id', parentId);
        setModalOpen(true);
    };

    const openEdit = (c: Cat) => {
        setEditing(c);
        form.clearErrors();
        form.setData({ name: c.name, description: c.description ?? '', parent_id: c.parent_id ? String(c.parent_id) : '', is_active: !!c.is_active });
        setModalOpen(true);
    };

    // Legacy URLs (/categories/create, /categories/{id}/edit) land here with a hint
    useEffect(() => {
        if (intent === 'new') openCreate();
        else if (editId) {
            const target = flat.find((c) => c.id === editId);
            if (target) openEdit(target);
        }
        if (intent || editId) window.history.replaceState({}, '', '/categories');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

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
        if (editing) form.put(`/categories/${editing.id}`, options);
        else form.post('/categories', options);
    };

    const toggle = (c: Cat) => router.post(`/categories/${c.id}/toggle`, {}, { preserveScroll: true });

    const move = (list: Cat[], index: number, dir: -1 | 1) => {
        const next = [...list];
        const target = index + dir;
        if (target < 0 || target >= next.length) return;
        [next[index], next[target]] = [next[target], next[index]];
        router.post('/categories/reorder', { ids: next.map((c) => c.id) }, { preserveScroll: true });
    };

    const remove = async (c: Cat) => {
        const ok = await confirm({
            title: `Hapus kategori ${c.name}?`,
            message: (c.products_count ?? 0) > 0 ? 'Kategori ini masih punya produk, sistem akan menolak penghapusan.' : 'Kategori akan dihapus permanen.',
            confirmText: 'Ya, hapus',
        });
        if (ok) router.delete(`/categories/${c.id}`, { preserveScroll: true });
    };

    const row = (c: Cat, list: Cat[], index: number, child = false) => (
        <div key={c.id} className={cn('cat-row', child && 'is-child', !c.is_active && 'is-inactive')}>
            {child && <CornerDownRight size={16} className="cat-branch" />}
            <div className="cat-order">
                <button type="button" aria-label="Naikkan" disabled={index === 0} onClick={() => move(list, index, -1)}>
                    <ArrowUp size={14} />
                </button>
                <button type="button" aria-label="Turunkan" disabled={index === list.length - 1} onClick={() => move(list, index, 1)}>
                    <ArrowDown size={14} />
                </button>
            </div>
            <div className="icon-tile icon-tile-primary" style={{ width: 40, height: 40 }}>
                <Layers size={18} />
            </div>
            <div className="cat-main">
                <p>{c.name}</p>
                {c.description && <small>{c.description}</small>}
            </div>
            <Badge variant="neutral">{c.products_count ?? 0} produk</Badge>
            <Switch checked={!!c.is_active} onChange={() => toggle(c)} />
            <Dropdown
                trigger={
                    <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label={`Menu ${c.name}`}>
                        <MoreVertical size={16} />
                    </span>
                }
                items={[
                    { label: 'Ubah', icon: <Edit size={16} />, onClick: () => openEdit(c) },
                    ...(!child ? [{ label: 'Tambah sub-kategori', icon: <Plus size={16} />, onClick: () => openCreate(String(c.id)) }] : []),
                    { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(c), variant: 'danger' as const, divider: true },
                ]}
            />
        </div>
    );

    return (
        <AuthenticatedLayout
            title="Kategori"
            header={
                <PageHeader
                    icon={<Layers size={24} />}
                    title="Kategori"
                    subtitle={`${flat.length} kategori • ${totalProducts} produk`}
                    actions={
                        <Button leftIcon={<Plus size={18} />} onClick={() => openCreate()}>
                            Tambah kategori
                        </Button>
                    }
                />
            }
        >
            <Head title="Kategori" />

            {categories.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={<Layers size={30} />}
                        title="Belum ada kategori"
                        description="Kelompokkan produk (mis. Kopi, Makanan Berat) agar mudah dicari di POS."
                        action={
                            <Button leftIcon={<Plus size={18} />} onClick={() => openCreate()}>
                                Buat kategori pertama
                            </Button>
                        }
                    />
                </Card>
            ) : (
                <Stagger className="cat-list" step={40}>
                    {categories.map((c, i) => (
                        <div key={c.id} className="cat-group">
                            {row(c, categories, i)}
                            {(c.children ?? []).map((child, ci) => row(child, c.children ?? [], ci, true))}
                        </div>
                    ))}
                </Stagger>
            )}
            <p className="text-xs text-muted" style={{ marginTop: 14 }}>
                Urutan di sini menentukan urutan tab kategori di POS. Kategori nonaktif tidak tampil di POS.
            </p>

            <Modal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                title={editing ? 'Ubah kategori' : 'Tambah kategori'}
                size="sm"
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
                    <Input label="Nama kategori" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} placeholder="mis. Minuman Dingin" autoFocus />
                    <Textarea label="Deskripsi" rows={2} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} />
                    <Select
                        label="Induk (opsional)"
                        value={form.data.parent_id}
                        onChange={(e) => form.setData('parent_id', e.target.value)}
                        error={form.errors.parent_id}
                        placeholder="Kategori utama"
                        options={parentOptions.filter((p) => p.id !== editing?.id).map((p) => ({ value: p.id, label: p.name }))}
                    />
                    <Switch checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} label="Aktif" description="Tampil di POS dan form produk." />
                    <button type="submit" hidden />
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
