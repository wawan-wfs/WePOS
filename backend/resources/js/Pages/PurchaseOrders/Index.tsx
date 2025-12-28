import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody, Badge, Button, Select, Modal, Table, Input, useToast } from '@/Components/ui';
import { FileText, Clock, Check, Package, Plus, Eye, Truck, X, Trash2 } from 'lucide-react';

interface Product {
    id: number;
    name: string;
    sku: string;
    cost_price: number;
}

interface PurchaseOrder {
    id: number;
    po_number: string;
    supplier_id: number;
    supplier_name: string;
    status: string;
    total: number;
    items_count: number;
    order_date: string;
    expected_date: string;
    received_date?: string;
    notes?: string;
}

interface PurchaseOrdersIndexProps {
    purchaseOrders: PurchaseOrder[];
    suppliers: Array<{ id: number; name: string }>;
    products?: Product[];
    stats: {
        pending: number;
        ordered: number;
        received: number;
        total_value: number;
    };
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
};

const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};

interface POItem {
    product_id: number;
    product_name: string;
    quantity: number;
    unit_price: number;
}

export default function PurchaseOrdersIndex({ purchaseOrders, suppliers, products = [], stats }: PurchaseOrdersIndexProps) {
    const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
    const [selectedPO, setSelectedPO] = useState<PurchaseOrder | null>(null);
    const [poItems, setPoItems] = useState<POItem[]>([]);

    const { data, setData, post, processing, reset, errors } = useForm({
        supplier_id: '',
        expected_date: '',
        notes: '',
        items: [] as Array<{ product_id: number; quantity: number; unit_price: number }>,
    });

    const statusColors: Record<string, 'warning' | 'neutral' | 'success' | 'danger'> = {
        pending: 'warning',
        ordered: 'neutral',
        received: 'success',
        cancelled: 'danger',
    };

    const statusLabels: Record<string, string> = {
        pending: 'Pending',
        ordered: 'Dipesan',
        received: 'Diterima',
        cancelled: 'Dibatalkan',
    };

    const toast = useToast();

    const handleStatusUpdate = (id: number, status: string) => {
        router.post(`/purchase-orders/${id}/status`, { status }, {
            preserveScroll: true,
            onSuccess: () => toast.success('Status PO diperbarui'),
        });
    };

    const handleReceive = (id: number) => {
        router.post(`/purchase-orders/${id}/receive`, {}, {
            preserveScroll: true,
            onSuccess: () => toast.success('Barang berhasil diterima, stok diperbarui'),
            onError: () => toast.error('Gagal menerima barang'),
        });
    };

    const addItem = () => {
        setPoItems([...poItems, { product_id: 0, product_name: '', quantity: 1, unit_price: 0 }]);
    };

    const updateItem = (index: number, field: keyof POItem, value: any) => {
        const newItems = [...poItems];
        newItems[index] = { ...newItems[index], [field]: value };

        if (field === 'product_id' && products.length > 0) {
            const product = products.find(p => p.id === Number(value));
            if (product) {
                newItems[index].product_name = product.name;
                newItems[index].unit_price = product.cost_price || 0;
            }
        }

        setPoItems(newItems);
    };

    const removeItem = (index: number) => {
        setPoItems(poItems.filter((_, i) => i !== index));
    };

    const handleCreatePO = (e: React.FormEvent) => {
        e.preventDefault();

        if (poItems.length === 0) {
            toast.error('Tambahkan minimal 1 item');
            return;
        }

        // Set items before posting
        const formData = {
            supplier_id: data.supplier_id,
            expected_date: data.expected_date,
            notes: data.notes,
            items: poItems.map(item => ({
                product_id: item.product_id,
                quantity: item.quantity,
                unit_price: item.unit_price,
            })),
        };

        router.post('/purchase-orders', formData, {
            onSuccess: () => {
                setIsCreateModalOpen(false);
                reset();
                setPoItems([]);
                toast.success('Purchase Order berhasil dibuat');
            },
            onError: () => toast.error('Gagal membuat Purchase Order'),
        });
    };

    const openCreateModal = () => {
        reset();
        setPoItems([]);
        setIsCreateModalOpen(true);
    };

    const poTotal = poItems.reduce((sum, item) => sum + (item.quantity * item.unit_price), 0);

    const columns = [
        {
            key: 'po_number',
            header: 'No. PO',
            render: (po: PurchaseOrder) => (
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '40px',
                        height: '40px',
                        background: 'rgba(99, 102, 241, 0.15)',
                        borderRadius: '10px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center'
                    }}>
                        <FileText size={20} style={{ color: '#6366f1' }} />
                    </div>
                    <div>
                        <p className="font-medium">{po.po_number}</p>
                        <p className="text-xs text-muted">{po.items_count} items</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'supplier',
            header: 'Supplier',
            render: (po: PurchaseOrder) => <span>{po.supplier_name}</span>,
        },
        {
            key: 'dates',
            header: 'Tanggal',
            render: (po: PurchaseOrder) => (
                <div className="text-sm">
                    <p>Order: {formatDate(po.order_date)}</p>
                    <p className="text-muted">Target: {formatDate(po.expected_date)}</p>
                </div>
            ),
        },
        {
            key: 'total',
            header: 'Total',
            render: (po: PurchaseOrder) => (
                <span className="font-semibold">{formatCurrency(po.total)}</span>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (po: PurchaseOrder) => (
                <Badge variant={statusColors[po.status] || 'neutral'}>
                    {statusLabels[po.status] || po.status}
                </Badge>
            ),
        },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (po: PurchaseOrder) => (
                <div className="flex items-center justify-end gap-1">
                    <Button variant="ghost" size="sm" onClick={() => setSelectedPO(po)}>
                        <Eye size={16} />
                    </Button>
                    {po.status === 'pending' && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => handleStatusUpdate(po.id, 'ordered')}
                            title="Tandai Dipesan"
                        >
                            <Truck size={16} style={{ color: '#3b82f6' }} />
                        </Button>
                    )}
                    {po.status === 'ordered' && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => handleReceive(po.id)}
                            title="Terima Barang"
                        >
                            <Check size={16} style={{ color: '#10b981' }} />
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout
            title="Purchase Orders"
            header={
                <div className="flex justify-between items-center">
                    <div>
                        <h1 className="page-title">Purchase Orders</h1>
                        <p className="page-subtitle">Kelola pesanan ke supplier</p>
                    </div>
                    <Button leftIcon={<Plus size={18} />} onClick={openCreateModal}>
                        Buat PO Baru
                    </Button>
                </div>
            }
        >
            <Head title="Purchase Orders" />

            {/* Stats */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                <Card>
                    <CardBody className="text-center p-4">
                        <Clock size={24} style={{ color: '#f59e0b', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{stats.pending}</p>
                        <p className="text-sm text-muted">Pending</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <Truck size={24} style={{ color: '#3b82f6', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{stats.ordered}</p>
                        <p className="text-sm text-muted">Dipesan</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <Check size={24} style={{ color: '#10b981', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{stats.received}</p>
                        <p className="text-sm text-muted">Diterima</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <Package size={24} style={{ color: '#8b5cf6', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{formatCurrency(stats.total_value)}</p>
                        <p className="text-sm text-muted">Total Nilai</p>
                    </CardBody>
                </Card>
            </div>

            {/* Table */}
            <Card>
                <CardBody>
                    <Table
                        columns={columns}
                        data={purchaseOrders}
                        keyExtractor={(po) => po.id}
                        emptyMessage="Belum ada purchase order"
                    />
                </CardBody>
            </Card>

            {/* Create PO Modal */}
            <Modal
                isOpen={isCreateModalOpen}
                onClose={() => setIsCreateModalOpen(false)}
                title="Buat Purchase Order Baru"
                size="lg"
            >
                <form onSubmit={handleCreatePO} className="space-y-4">
                    <div className="grid grid-cols-2 gap-4">
                        <Select
                            label="Supplier"
                            value={data.supplier_id}
                            onChange={(e) => setData('supplier_id', e.target.value)}
                            required
                        >
                            <option value="">Pilih Supplier</option>
                            {suppliers.map((s) => (
                                <option key={s.id} value={s.id}>{s.name}</option>
                            ))}
                        </Select>
                        <Input
                            label="Tanggal Target Terima"
                            type="date"
                            value={data.expected_date}
                            onChange={(e) => setData('expected_date', e.target.value)}
                            required
                        />
                    </div>

                    {/* Items */}
                    <div>
                        <div className="flex justify-between items-center mb-2">
                            <label className="text-sm font-medium">Items</label>
                            <Button type="button" variant="secondary" size="sm" onClick={addItem}>
                                <Plus size={14} /> Tambah Item
                            </Button>
                        </div>

                        {poItems.length === 0 ? (
                            <div className="text-center py-8 border border-dashed rounded-lg" style={{ borderColor: 'var(--border-primary)' }}>
                                <Package size={32} style={{ color: 'var(--text-muted)', margin: '0 auto' }} />
                                <p className="text-muted mt-2">Klik "Tambah Item" untuk menambah produk</p>
                            </div>
                        ) : (
                            <div className="space-y-2">
                                {poItems.map((item, idx) => (
                                    <div key={idx} className="grid grid-cols-12 gap-2 items-end p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                        <div className="col-span-5">
                                            {products.length > 0 ? (
                                                <Select
                                                    label={idx === 0 ? 'Produk' : ''}
                                                    value={item.product_id}
                                                    onChange={(e) => updateItem(idx, 'product_id', e.target.value)}
                                                >
                                                    <option value="">Pilih Produk</option>
                                                    {products.map((p) => (
                                                        <option key={p.id} value={p.id}>{p.name}</option>
                                                    ))}
                                                </Select>
                                            ) : (
                                                <Input
                                                    label={idx === 0 ? 'Nama Produk' : ''}
                                                    value={item.product_name}
                                                    onChange={(e) => updateItem(idx, 'product_name', e.target.value)}
                                                    placeholder="Nama produk"
                                                />
                                            )}
                                        </div>
                                        <div className="col-span-2">
                                            <Input
                                                label={idx === 0 ? 'Qty' : ''}
                                                type="number"
                                                value={item.quantity}
                                                onChange={(e) => updateItem(idx, 'quantity', parseInt(e.target.value) || 0)}
                                                min={1}
                                            />
                                        </div>
                                        <div className="col-span-3">
                                            <Input
                                                label={idx === 0 ? 'Harga' : ''}
                                                type="number"
                                                value={item.unit_price}
                                                onChange={(e) => updateItem(idx, 'unit_price', parseInt(e.target.value) || 0)}
                                                min={0}
                                            />
                                        </div>
                                        <div className="col-span-2 flex items-center justify-between">
                                            <span className="text-sm font-medium">
                                                {formatCurrency(item.quantity * item.unit_price)}
                                            </span>
                                            <Button type="button" variant="ghost" size="sm" onClick={() => removeItem(idx)}>
                                                <X size={16} style={{ color: '#ef4444' }} />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                                <div className="flex justify-end pt-2">
                                    <div className="text-right">
                                        <p className="text-sm text-muted">Total</p>
                                        <p className="text-xl font-bold">{formatCurrency(poTotal)}</p>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>

                    <Input
                        label="Catatan"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        placeholder="Catatan tambahan (opsional)"
                    />

                    <div className="flex justify-end gap-3 pt-4">
                        <Button variant="secondary" type="button" onClick={() => setIsCreateModalOpen(false)}>
                            Batal
                        </Button>
                        <Button type="submit" isLoading={processing} disabled={poItems.length === 0}>
                            Buat PO
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Detail Modal */}
            <Modal
                isOpen={!!selectedPO}
                onClose={() => setSelectedPO(null)}
                title={`Detail ${selectedPO?.po_number}`}
            >
                {selectedPO && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted">Supplier</p>
                                <p className="font-medium">{selectedPO.supplier_name}</p>
                            </div>
                            <div className="p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted">Status</p>
                                <Badge variant={statusColors[selectedPO.status]}>
                                    {statusLabels[selectedPO.status]}
                                </Badge>
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div className="p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted">Tanggal Order</p>
                                <p className="font-medium">{formatDate(selectedPO.order_date)}</p>
                            </div>
                            <div className="p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted">Target Terima</p>
                                <p className="font-medium">{formatDate(selectedPO.expected_date)}</p>
                            </div>
                        </div>
                        <div className="p-4 rounded-lg" style={{ background: 'rgba(16, 185, 129, 0.1)' }}>
                            <p className="text-sm text-muted">Total</p>
                            <p className="text-2xl font-bold" style={{ color: '#10b981' }}>
                                {formatCurrency(selectedPO.total)}
                            </p>
                            <p className="text-sm text-muted">{selectedPO.items_count} items</p>
                        </div>
                        {selectedPO.notes && (
                            <div className="p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                                <p className="text-sm text-muted">Catatan</p>
                                <p>{selectedPO.notes}</p>
                            </div>
                        )}
                        <div className="flex justify-end gap-2 pt-4">
                            {selectedPO.status === 'pending' && (
                                <Button onClick={() => { handleStatusUpdate(selectedPO.id, 'ordered'); setSelectedPO(null); }}>
                                    <Truck size={16} /> Tandai Dipesan
                                </Button>
                            )}
                            {selectedPO.status === 'ordered' && (
                                <Button onClick={() => { handleReceive(selectedPO.id); setSelectedPO(null); }}>
                                    <Check size={16} /> Terima Barang
                                </Button>
                            )}
                            <Button variant="secondary" onClick={() => setSelectedPO(null)}>
                                Tutup
                            </Button>
                        </div>
                    </div>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
