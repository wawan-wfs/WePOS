import React, { useState } from 'react';
import { Head, useForm, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Input, Modal, Select, Badge } from '@/Components/ui';
import { Calculator, Plus, Edit, Trash2, ArrowLeft, Save } from 'lucide-react';
import type { Store, Tax } from '@/types';

interface TaxSettingsProps {
    store: Store;
    taxes: Tax[];
}

export default function TaxSettings({ store, taxes = [] }: TaxSettingsProps) {
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingTax, setEditingTax] = useState<Tax | null>(null);

    const { data, setData, post, put, reset, processing } = useForm({
        name: '',
        rate: '',
        type: 'exclusive' as 'inclusive' | 'exclusive',
        is_default: false,
    });

    const openCreateModal = () => {
        reset();
        setEditingTax(null);
        setIsModalOpen(true);
    };

    const openEditModal = (tax: Tax) => {
        setEditingTax(tax);
        setData({
            name: tax.name,
            rate: tax.rate.toString(),
            type: tax.type,
            is_default: tax.is_default,
        });
        setIsModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editingTax) {
            put(`/settings/tax/${editingTax.id}`, {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                },
            });
        } else {
            post('/settings/tax', {
                onSuccess: () => {
                    setIsModalOpen(false);
                    reset();
                },
            });
        }
    };

    const handleDelete = (tax: Tax) => {
        if (confirm(`Hapus pajak "${tax.name}"?`)) {
            router.delete(`/settings/tax/${tax.id}`);
        }
    };

    return (
        <AuthenticatedLayout
            title="Pengaturan Pajak"
            header={
                <div className="flex justify-between items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="ghost" size="sm" onClick={() => router.visit('/settings')}>
                            <ArrowLeft size={20} />
                        </Button>
                        <div>
                            <h1 className="page-title">Pengaturan Pajak</h1>
                            <p className="page-subtitle">Kelola pajak yang diterapkan pada transaksi</p>
                        </div>
                    </div>
                    <Button leftIcon={<Plus size={18} />} onClick={openCreateModal}>
                        Tambah Pajak
                    </Button>
                </div>
            }
        >
            <Head title="Pengaturan Pajak" />

            <div style={{ maxWidth: '48rem', margin: '0 auto' }}>
                <Card>
                    <CardHeader>
                        <div className="flex items-center gap-3">
                            <div
                                style={{
                                    width: '40px',
                                    height: '40px',
                                    borderRadius: '10px',
                                    background: 'rgba(245, 158, 11, 0.15)',
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                }}
                            >
                                <Calculator size={20} style={{ color: '#f59e0b' }} />
                            </div>
                            <CardTitle>Daftar Pajak</CardTitle>
                        </div>
                    </CardHeader>
                    <CardBody>
                        {taxes.length === 0 ? (
                            <div style={{ textAlign: 'center', padding: '3rem', color: '#9ca3af' }}>
                                <Calculator size={48} style={{ margin: '0 auto 1rem', opacity: 0.5 }} />
                                <p>Belum ada pajak yang dikonfigurasi</p>
                                <Button className="mt-4" onClick={openCreateModal}>
                                    Tambah Pajak Pertama
                                </Button>
                            </div>
                        ) : (
                            <div style={{ display: 'flex', flexDirection: 'column', gap: '0.75rem' }}>
                                {taxes.map((tax) => (
                                    <div
                                        key={tax.id}
                                        style={{
                                            display: 'flex',
                                            alignItems: 'center',
                                            justifyContent: 'space-between',
                                            padding: '1rem',
                                            background: 'var(--bg-tertiary)',
                                            borderRadius: '10px',
                                        }}
                                    >
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <span style={{ fontWeight: '600' }}>{tax.name}</span>
                                                {tax.is_default && (
                                                    <Badge variant="primary">Default</Badge>
                                                )}
                                                {!tax.is_active && (
                                                    <Badge variant="neutral">Nonaktif</Badge>
                                                )}
                                            </div>
                                            <p style={{ fontSize: '0.875rem', color: '#9ca3af' }}>
                                                {tax.rate}% - {tax.type === 'inclusive' ? 'Inklusif' : 'Eksklusif'}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Button variant="ghost" size="sm" onClick={() => openEditModal(tax)}>
                                                <Edit size={16} />
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => handleDelete(tax)}>
                                                <Trash2 size={16} style={{ color: '#ef4444' }} />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardBody>
                </Card>
            </div>

            {/* Modal */}
            <Modal
                isOpen={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                title={editingTax ? 'Edit Pajak' : 'Tambah Pajak'}
                size="md"
            >
                <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '1rem' }}>
                    <Input
                        label="Nama Pajak"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="Contoh: PPN, Service Charge"
                    />

                    <Input
                        label="Persentase (%)"
                        type="number"
                        step="0.01"
                        value={data.rate}
                        onChange={(e) => setData('rate', e.target.value)}
                        placeholder="11"
                    />

                    <Select
                        label="Tipe Pajak"
                        value={data.type}
                        onChange={(e) => setData('type', e.target.value as 'inclusive' | 'exclusive')}
                        options={[
                            { label: 'Eksklusif (ditambahkan ke harga)', value: 'exclusive' },
                            { label: 'Inklusif (sudah termasuk harga)', value: 'inclusive' },
                        ]}
                    />

                    <div className="flex justify-end gap-3 pt-4">
                        <Button variant="secondary" onClick={() => setIsModalOpen(false)}>
                            Batal
                        </Button>
                        <Button type="submit" isLoading={processing} leftIcon={<Save size={18} />}>
                            {editingTax ? 'Simpan' : 'Tambah'}
                        </Button>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
