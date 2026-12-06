import React from 'react';
import { SlidersHorizontal } from 'lucide-react';
import { cn } from '@/Components/ui';
import { ProductImage } from '@/Components/ProductImage';
import { formatCurrency } from '@/lib/format';
import type { PosProduct } from './types';

interface ProductCardProps {
    product: PosProduct;
    qty: number;
    index: number;
    onSelect: (product: PosProduct, origin: HTMLElement) => void;
}

export const ProductCard = React.memo(function ProductCard({ product, qty, index, onSelect }: ProductCardProps) {
    const tracked = product.track_stock;
    const stock = Number(product.stock_quantity);
    const out = tracked && stock <= 0;
    const remaining = tracked ? stock - qty : Number.POSITIVE_INFINITY;
    const low = tracked && stock > 0 && stock <= (product.low_stock_threshold ?? 10);
    const hasOptions = (product.modifiers?.length ?? 0) > 0 || (product.variants?.filter((v) => v.is_active !== false).length ?? 0) > 0;

    return (
        <button
            type="button"
            className={cn('pos-card', out && 'is-out', qty > 0 && 'in-cart')}
            style={{ ['--i' as string]: Math.min(index, 24) } as React.CSSProperties}
            disabled={out || remaining <= 0}
            onClick={(e) => onSelect(product, e.currentTarget)}
            aria-label={`${product.name}, ${formatCurrency(product.price)}${out ? ', habis' : ''}`}
        >
            <div className="pos-card-img">
                <ProductImage src={product.image} name={product.name} className="pos-card-photo" />
                {out && (
                    <div className="pos-card-sold">
                        <span>Habis</span>
                    </div>
                )}
                {qty > 0 && (
                    <span key={qty} className="pos-card-qty anim-bump">
                        {qty}
                    </span>
                )}
                {hasOptions && !out && (
                    <span className="pos-card-mod" title="Punya varian / opsi tambahan">
                        <SlidersHorizontal size={12} />
                    </span>
                )}
            </div>
            <div className="pos-card-body">
                <h3 className="pos-card-name">{product.name}</h3>
                <div className="pos-card-meta">
                    <span className="pos-card-price">{formatCurrency(product.price)}</span>
                    {tracked && <span className={cn('pos-card-stock', out ? 'is-out' : low ? 'is-low' : 'is-ok')}>{stock}</span>}
                </div>
            </div>
        </button>
    );
});
