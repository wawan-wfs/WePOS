import React, { useMemo, useState } from 'react';
import { Search, UserPlus, Users, Star, Check } from 'lucide-react';
import { Modal, Button, Input, cn } from '@/Components/ui';
import { apiRequest } from '@/lib/api';
import { toast } from '@/Components/ui';
import type { PosCustomer } from './types';

interface CustomerModalProps {
    isOpen: boolean;
    onClose: () => void;
    customers: PosCustomer[];
    selected: PosCustomer | null;
    onSelect: (c: PosCustomer | null) => void;
    onCreated: (c: PosCustomer) => void;
}

export const CustomerModal: React.FC<CustomerModalProps> = ({ isOpen, onClose, customers, selected, onSelect, onCreated }) => {
    const [query, setQuery] = useState('');
    const [remote, setRemote] = useState<PosCustomer[]>([]);
    const [creating, setCreating] = useState(false);
    const [form, setForm] = useState({ name: '', phone: '' });
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    React.useEffect(() => {
        if (!isOpen) {
            setQuery('');
            setRemote([]);
            setCreating(false);
            setForm({ name: '', phone: '' });
            setError('');
        }
    }, [isOpen]);

    // Local list first (instant), then a server search for anything beyond the preloaded 100
    React.useEffect(() => {
        const q = query.trim();
        if (q.length < 2) {
            setRemote([]);
            return;
        }
        const id = window.setTimeout(async () => {
            const res = await apiRequest<{ customers: PosCustomer[] }>(`/pos/search/customers?q=${encodeURIComponent(q)}`);
            if (res.ok) setRemote(res.data.customers ?? []);
        }, 250);
        return () => window.clearTimeout(id);
    }, [query]);

    const list = useMemo(() => {
        const q = query.trim().toLowerCase();
        const local = q ? customers.filter((c) => c.name.toLowerCase().includes(q) || (c.phone ?? '').toLowerCase().includes(q)) : customers;
        const seen = new Set(local.map((c) => c.id));
        return [...local, ...remote.filter((c) => !seen.has(c.id))].slice(0, 30);
    }, [customers, remote, query]);

    const create = async () => {
        if (!form.name.trim()) {
            setError('Nama wajib diisi');
            return;
        }
        setSaving(true);
        setError('');
        const res = await apiRequest<{ customer: PosCustomer }>('/pos/customers', 'POST', { name: form.name.trim(), phone: form.phone.trim() || null });
        setSaving(false);
        if (!res.ok) {
            setError(res.error ?? 'Gagal menambah pelanggan');
            return;
        }
        toast.success(`${res.data.customer.name} ditambahkan`);
        onCreated(res.data.customer);
        onSelect(res.data.customer);
        onClose();
    };

    return (
        <Modal isOpen={isOpen} onClose={onClose} title={creating ? 'Pelanggan Baru' : 'Pilih Pelanggan'} size="md">
            {creating ? (
                <div className="space-y-2">
                    <Input label="Nama" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} error={error} autoFocus placeholder="Nama pelanggan" />
                    <Input label="No. HP (opsional)" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} placeholder="08xxxxxxxxxx" inputMode="tel" />
                    <div className="flex gap-3" style={{ marginTop: 8 }}>
                        <Button variant="secondary" className="flex-1" onClick={() => setCreating(false)}>
                            Kembali
                        </Button>
                        <Button className="flex-1" onClick={create} isLoading={saving}>
                            Simpan & pilih
                        </Button>
                    </div>
                </div>
            ) : (
                <div className="space-y-3">
                    <div className="pos-search" style={{ width: '100%' }}>
                        <Search size={16} />
                        <input autoFocus value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Cari nama atau nomor HP…" aria-label="Cari pelanggan" />
                    </div>

                    <div className="pos-customer-list">
                        <button
                            type="button"
                            className={cn('pos-customer', !selected && 'is-selected')}
                            onClick={() => {
                                onSelect(null);
                                onClose();
                            }}
                        >
                            <span className="pos-customer-avatar is-guest"><Users size={18} /></span>
                            <span className="pos-customer-info">
                                <strong>Tamu / Walk-in</strong>
                                <small>Tanpa data pelanggan</small>
                            </span>
                            {!selected && <Check size={18} />}
                        </button>

                        {list.map((c) => (
                            <button
                                key={c.id}
                                type="button"
                                className={cn('pos-customer', selected?.id === c.id && 'is-selected')}
                                onClick={() => {
                                    onSelect(c);
                                    onClose();
                                }}
                            >
                                <span className="pos-customer-avatar">{c.name.charAt(0).toUpperCase()}</span>
                                <span className="pos-customer-info">
                                    <strong>{c.name}</strong>
                                    <small>{c.phone || 'Tanpa nomor HP'}</small>
                                </span>
                                {(c.loyalty_points ?? 0) > 0 && (
                                    <span className="pos-customer-points">
                                        <Star size={12} /> {c.loyalty_points}
                                    </span>
                                )}
                                {selected?.id === c.id && <Check size={18} />}
                            </button>
                        ))}

                        {list.length === 0 && query && <p className="pos-customer-none">Tidak ada pelanggan “{query}”.</p>}
                    </div>

                    <Button variant="secondary" className="w-full" leftIcon={<UserPlus size={18} />} onClick={() => { setCreating(true); setForm({ name: query.trim(), phone: '' }); }}>
                        Pelanggan baru
                    </Button>
                </div>
            )}
        </Modal>
    );
};
