import React, { useEffect, useMemo, useState } from 'react';
import { Check, Minus, Plus } from 'lucide-react';
import { Modal, Button, AnimatedNumber, cn } from '@/Components/ui';
import { ProductImage } from '@/Components/ProductImage';
import { formatCurrency } from '@/lib/format';
import type { PricedModifier } from '@/lib/pricing';
import type { PosProduct } from './types';

interface ModifierModalProps {
    product: PosProduct | null;
    onClose: () => void;
    onConfirm: (product: PosProduct, modifiers: PricedModifier[], quantity: number, notes?: string) => void;
}

/** Choose options for a product (required/min/max enforced) + quantity + note. */
export const ModifierModal: React.FC<ModifierModalProps> = ({ product, onClose, onConfirm }) => {
    const [selected, setSelected] = useState<Record<number, number[]>>({});
    const [quantity, setQuantity] = useState(1);
    const [notes, setNotes] = useState('');
    const [touched, setTouched] = useState(false);

    // Reset (and pre-select defaults) whenever a different product opens
    useEffect(() => {
        if (!product) return;
        const defaults: Record<number, number[]> = {};
        (product.modifiers ?? []).forEach((m) => {
            const picks = (m.options ?? []).filter((o) => o.is_default).map((o) => o.id);
            if (picks.length) defaults[m.id] = picks.slice(0, Math.max(1, m.max_selections || 1));
        });
        setSelected(defaults);
        setQuantity(1);
        setNotes('');
        setTouched(false);
    }, [product]);

    const modifiers = product?.modifiers ?? [];

    const toggle = (modifierId: number, optionId: number, max: number) => {
        setSelected((prev) => {
            const current = prev[modifierId] ?? [];
            if (current.includes(optionId)) return { ...prev, [modifierId]: current.filter((id) => id !== optionId) };
            if (max <= 1) return { ...prev, [modifierId]: [optionId] };
            if (current.length >= max) return prev;
            return { ...prev, [modifierId]: [...current, optionId] };
        });
    };

    const problems = useMemo(() => {
        const out: Record<number, string> = {};
        modifiers.forEach((m) => {
            const count = (selected[m.id] ?? []).length;
            const min = Math.max(Number(m.min_selections) || 0, m.is_required ? 1 : 0);
            if (count < min) out[m.id] = min === 1 ? 'Wajib pilih satu' : `Pilih minimal ${min}`;
        });
        return out;
    }, [modifiers, selected]);

    const picked: PricedModifier[] = useMemo(
        () =>
            modifiers.flatMap((m) =>
                (selected[m.id] ?? [])
                    .map((id) => (m.options ?? []).find((o) => o.id === id))
                    .filter(Boolean)
                    .map((o) => ({ modifier_option_id: o!.id, name: `${m.name}: ${o!.name}`, price: Number(o!.price) || 0 }))
            ),
        [modifiers, selected]
    );

    const unit = (Number(product?.price) || 0) + picked.reduce((s, m) => s + m.price, 0);
    const hasProblems = Object.keys(problems).length > 0;

    const submit = () => {
        if (!product) return;
        if (hasProblems) {
            setTouched(true);
            return;
        }
        onConfirm(product, picked, quantity, notes.trim() || undefined);
    };

    return (
        <Modal
            isOpen={!!product}
            onClose={onClose}
            title={product ? product.name : 'Pilih Opsi'}
            size="md"
            footer={
                <div className="pos-mod-footer">
                    <div className="pos-qty">
                        <button type="button" onClick={() => setQuantity((q) => Math.max(1, q - 1))} aria-label="Kurangi">
                            <Minus size={16} />
                        </button>
                        <span key={quantity} className="anim-bump">{quantity}</span>
                        <button type="button" onClick={() => setQuantity((q) => q + 1)} aria-label="Tambah">
                            <Plus size={16} />
                        </button>
                    </div>
                    <Button className="flex-1" size="lg" onClick={submit}>
                        Tambah · <AnimatedNumber value={unit * quantity} format={formatCurrency} duration={350} />
                    </Button>
                </div>
            }
        >
            {product && (
                <div className="space-y-4">
                    <div className="pos-mod-product">
                        <div className="pos-mod-thumb">
                            <ProductImage src={product.image} name={product.name} size="sm" />
                        </div>
                        <div style={{ minWidth: 0 }}>
                            <h4 className="font-semibold" style={{ color: 'var(--text-primary)' }}>{product.name}</h4>
                            <p className="text-sm" style={{ color: 'var(--color-primary-400)', fontWeight: 600 }}>{formatCurrency(product.price)}</p>
                            {product.description && <p className="text-xs text-muted line-clamp-2">{product.description}</p>}
                        </div>
                    </div>

                    {modifiers.map((modifier) => {
                        const max = modifier.max_selections || 1;
                        const error = touched ? problems[modifier.id] : undefined;
                        return (
                            <div key={modifier.id} className={cn('pos-mod-group', error && 'has-error')}>
                                <div className="pos-mod-head">
                                    <h5>{modifier.name}</h5>
                                    <div className="flex items-center gap-2">
                                        {modifier.is_required && <span className="pos-mod-required">Wajib</span>}
                                        <span className="text-xs text-muted">{max > 1 ? `Maks. ${max}` : 'Pilih 1'}</span>
                                    </div>
                                </div>
                                {error && <p className="form-error">{error}</p>}
                                <div className="pos-mod-options">
                                    {(modifier.options ?? []).map((option) => {
                                        const isSelected = (selected[modifier.id] ?? []).includes(option.id);
                                        return (
                                            <button
                                                key={option.id}
                                                type="button"
                                                className={cn('pos-mod-option', isSelected && 'is-selected')}
                                                onClick={() => toggle(modifier.id, option.id, max)}
                                            >
                                                <span className={cn('pos-mod-check', max > 1 && 'is-square')}>
                                                    {isSelected && <Check size={12} strokeWidth={3} />}
                                                </span>
                                                <span className="pos-mod-option-name">{option.name}</span>
                                                <span className={cn('pos-mod-option-price', Number(option.price) > 0 && 'has-price')}>
                                                    {Number(option.price) > 0 ? `+${formatCurrency(option.price)}` : 'Gratis'}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        );
                    })}

                    <div>
                        <label className="label" htmlFor="pos-item-note">Catatan item</label>
                        <input
                            id="pos-item-note"
                            className="input"
                            placeholder="mis. tanpa bawang, dipisah…"
                            value={notes}
                            maxLength={200}
                            onChange={(e) => setNotes(e.target.value)}
                        />
                    </div>
                </div>
            )}
        </Modal>
    );
};
