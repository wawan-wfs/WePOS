import React, { useMemo } from 'react';
import { Users, Check } from 'lucide-react';
import { Modal, Button, cn } from '@/Components/ui';
import type { TableOption } from './types';

interface TableModalProps {
    isOpen: boolean;
    onClose: () => void;
    tables: TableOption[];
    selected: string;
    onSelect: (name: string) => void;
}

/** Visual table picker; occupied tables stay selectable (a second order for the same table is legitimate). */
export const TableModal: React.FC<TableModalProps> = ({ isOpen, onClose, tables, selected, onSelect }) => {
    const zones = useMemo(() => {
        const map = new Map<string, TableOption[]>();
        tables.forEach((t) => {
            const z = t.zone || 'Umum';
            map.set(z, [...(map.get(z) ?? []), t]);
        });
        return [...map.entries()];
    }, [tables]);

    return (
        <Modal
            isOpen={isOpen}
            onClose={onClose}
            title="Pilih Meja"
            size="lg"
            footer={
                <Button
                    variant="secondary"
                    onClick={() => {
                        onSelect('');
                        onClose();
                    }}
                >
                    Tanpa meja
                </Button>
            }
        >
            {tables.length === 0 ? (
                <p className="text-sm text-muted text-center" style={{ padding: 24 }}>
                    Belum ada meja. Tambahkan meja di menu Meja.
                </p>
            ) : (
                <div className="space-y-4">
                    {zones.map(([zone, list]) => (
                        <div key={zone}>
                            <p className="pos-table-zone">{zone}</p>
                            <div className="pos-table-grid">
                                {list.map((t, i) => (
                                    <button
                                        key={t.id}
                                        type="button"
                                        className={cn('pos-table', t.occupied && 'is-busy', selected === t.name && 'is-selected')}
                                        style={{ ['--i' as string]: i } as React.CSSProperties}
                                        onClick={() => {
                                            onSelect(t.name);
                                            onClose();
                                        }}
                                    >
                                        <strong>{t.name}</strong>
                                        <span>
                                            <Users size={12} /> {t.capacity}
                                        </span>
                                        <em>{t.occupied ? 'Terisi' : 'Kosong'}</em>
                                        {selected === t.name && <Check className="pos-table-check" size={14} />}
                                    </button>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </Modal>
    );
};
