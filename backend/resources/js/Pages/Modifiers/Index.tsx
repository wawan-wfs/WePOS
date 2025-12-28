import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button, Input, Checkbox, Modal, useToast } from '@/Components/ui';
import { Settings, Plus, Edit, Trash2, X } from 'lucide-react';

interface ModifierOption {
    id?: number;
    name: string;
    price: number;
    is_default: boolean;
}

interface Modifier {
    id: number;
    name: string;
    is_required: boolean;
    min_selections: number;
    max_selections: number;
    options: ModifierOption[];
    products_count: number;
}

interface ModifiersIndexProps {
    modifiers: Modifier[];
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

export default function ModifiersIndex({ modifiers }: ModifiersIndexProps) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [modifierToDelete, setModifierToDelete] = useState<Modifier | null>(null);
    const [editingModifier, setEditingModifier] = useState<Modifier | null>(null);

    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: '',
        is_required: false,
        min_selections: 0,
        max_selections: 1,
        options: [{ name: '', price: 0, is_default: false }] as ModifierOption[],
    });

    const toast = useToast();

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editingModifier) {
            put(`/modifiers/${editingModifier.id}`, {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    setEditingModifier(null);
                    toast.success('Modifier berhasil diperbarui');
                },
                onError: () => toast.error('Gagal memperbarui modifier'),
            });
        } else {
            post('/modifiers', {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                    toast.success('Modifier berhasil ditambahkan');
                },
                onError: () => toast.error('Gagal menambahkan modifier'),
            });
        }
    };

    const handleEdit = (modifier: Modifier) => {
        setEditingModifier(modifier);
        setData({
            name: modifier.name,
            is_required: modifier.is_required,
            min_selections: modifier.min_selections,
            max_selections: modifier.max_selections,
            options: modifier.options.map(o => ({
                id: o.id,
                name: o.name,
                price: o.price,
                is_default: o.is_default,
            })),
        });
        setIsModalOpen(true);
    };

    const handleDelete = () => {
        if (!modifierToDelete) return;
        router.delete(`/modifiers/${modifierToDelete.id}`, {
            onSuccess: () => {
                setIsDeleteModalOpen(false);
                setModifierToDelete(null);
            },
        });
    };

    const openCreateModal = () => {
        setEditingModifier(null);
        setData({
            name: '',
            is_required: false,
            min_selections: 0,
            max_selections: 1,
            options: [{ name: '', price: 0, is_default: false }],
        });
        setIsModalOpen(true);
    };

    const addOption = () => {
        setData('options', [...data.options, { name: '', price: 0, is_default: false }]);
    };

    const removeOption = (index: number) => {
        if (data.options.length <= 1) return;
        setData('options', data.options.filter((_, i) => i !== index));
    };

    const updateOption = (index: number, field: keyof ModifierOption, value: any) => {
        const newOptions = [...data.options];
        newOptions[index] = { ...newOptions[index], [field]: value };
        setData('options', newOptions);
    };

    return (
        <AuthenticatedLayout
            title="Modifiers"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Modifiers</h1>
                        <p className="page-subtitle">Kelola opsi tambahan untuk produk</p>
                    </div>
                    <Button leftIcon={<Plus size={18} />} onClick={openCreateModal}>
                        Tambah Modifier
                    </Button>
                </div>
            }
        >
            <Head title="Modifiers" />

            {/* Modifiers Grid */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                {modifiers.length > 0 ? (
                    modifiers.map((modifier) => (
                        <Card key={modifier.id}>
                            <CardHeader>
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-3">
                                        <div style={{
                                            width: '40px',
                                            height: '40px',
                                            background: 'rgba(139, 92, 246, 0.15)',
                                            borderRadius: '10px',
                                            display: 'flex',
                                            alignItems: 'center',
                                            justifyContent: 'center'
                                        }}>
                                            <Settings size={20} style={{ color: '#8b5cf6' }} />
                                        </div>
                                        <div>
                                            <h3 className="font-semibold">{modifier.name}</h3>
                                            <p className="text-xs text-muted">
                                                {modifier.products_count} produk
                                            </p>
                                        </div>
                                    </div>
                                    {modifier.is_required && (
                                        <Badge variant="warning">Wajib</Badge>
                                    )}
                                </div>
                            </CardHeader>
                            <CardBody>
                                <div className="space-y-2 mb-4">
                                    {modifier.options.map((option) => (
                                        <div
                                            key={option.id}
                                            className="flex items-center justify-between p-2 rounded-lg"
                                            style={{ background: 'var(--bg-tertiary)' }}
                                        >
                                            <div className="flex items-center gap-2">
                                                {option.is_default && (
                                                    <div style={{
                                                        width: '6px',
                                                        height: '6px',
                                                        borderRadius: '50%',
                                                        background: '#10b981'
                                                    }} />
                                                )}
                                                <span className="text-sm">{option.name}</span>
                                            </div>
                                            <span className="text-sm font-medium" style={{ color: '#818cf8' }}>
                                                +{formatCurrency(option.price)}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        className="flex-1"
                                        onClick={() => handleEdit(modifier)}
                                    >
                                        <Edit size={16} />
                                        Edit
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            setModifierToDelete(modifier);
                                            setIsDeleteModalOpen(true);
                                        }}
                                    >
                                        <Trash2 size={16} style={{ color: '#ef4444' }} />
                                    </Button>
                                </div>
                            </CardBody>
                        </Card>
                    ))
                ) : (
                    <Card className="col-span-full">
                        <CardBody className="py-16 text-center">
                            <Settings size={64} className="mx-auto mb-4 opacity-30" />
                            <p className="text-muted">Belum ada modifier</p>
                            <Button className="mt-4" onClick={openCreateModal}>
                                <Plus size={18} />
                                Tambah Modifier Pertama
                            </Button>
                        </CardBody>
                    </Card>
                )}
            </div>

            {/* Add/Edit Modal */}
            <Modal
                isOpen={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                title={editingModifier ? 'Edit Modifier' : 'Tambah Modifier'}
                size="lg"
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <Input
                        label="Nama Modifier"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        error={errors.name}
                        placeholder="Contoh: Level Pedas, Topping"
                        required
                    />

                    <div className="grid grid-cols-2 gap-4">
                        <Input
                            label="Min Pilihan"
                            type="number"
                            value={data.min_selections.toString()}
                            onChange={(e) => setData('min_selections', parseInt(e.target.value) || 0)}
                            min="0"
                        />
                        <Input
                            label="Max Pilihan"
                            type="number"
                            value={data.max_selections.toString()}
                            onChange={(e) => setData('max_selections', parseInt(e.target.value) || 1)}
                            min="1"
                        />
                    </div>

                    <Checkbox
                        label="Wajib dipilih"
                        checked={data.is_required}
                        onChange={(e) => setData('is_required', e.target.checked)}
                    />

                    <div>
                        <label className="block text-sm font-medium mb-2">Opsi</label>
                        <div className="space-y-2">
                            {data.options.map((option, index) => (
                                <div key={index} className="flex items-center gap-2">
                                    <Input
                                        placeholder="Nama opsi"
                                        value={option.name}
                                        onChange={(e) => updateOption(index, 'name', e.target.value)}
                                        className="flex-1"
                                    />
                                    <Input
                                        type="number"
                                        placeholder="Harga"
                                        value={option.price.toString()}
                                        onChange={(e) => updateOption(index, 'price', parseFloat(e.target.value) || 0)}
                                        style={{ width: '120px' }}
                                    />
                                    <Checkbox
                                        label="Default"
                                        checked={option.is_default}
                                        onChange={(e) => updateOption(index, 'is_default', e.target.checked)}
                                    />
                                    {data.options.length > 1 && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            type="button"
                                            onClick={() => removeOption(index)}
                                        >
                                            <X size={16} style={{ color: '#ef4444' }} />
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>
                        <Button
                            variant="ghost"
                            size="sm"
                            type="button"
                            onClick={addOption}
                            className="mt-2"
                        >
                            <Plus size={16} /> Tambah Opsi
                        </Button>
                    </div>

                    <div className="flex gap-3 justify-end pt-4">
                        <Button variant="secondary" type="button" onClick={() => setIsModalOpen(false)}>
                            Batal
                        </Button>
                        <Button type="submit" isLoading={processing}>
                            {editingModifier ? 'Simpan' : 'Tambah'}
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Delete Modal */}
            <Modal
                isOpen={isDeleteModalOpen}
                onClose={() => setIsDeleteModalOpen(false)}
                title="Hapus Modifier"
            >
                <div className="space-y-4">
                    <p>
                        Hapus modifier <strong>{modifierToDelete?.name}</strong>?
                        Semua opsi akan ikut terhapus.
                    </p>
                    <div className="flex gap-3 justify-end">
                        <Button variant="secondary" onClick={() => setIsDeleteModalOpen(false)}>
                            Batal
                        </Button>
                        <Button variant="danger" onClick={handleDelete}>
                            Hapus
                        </Button>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
