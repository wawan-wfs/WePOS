import React, { useState } from 'react';
import { cn } from '@/Components/ui';
import { UtensilsCrossed, Coffee, Package } from 'lucide-react';

interface ProductImageProps {
    src?: string;
    name: string;
    className?: string;
    size?: 'sm' | 'md' | 'lg';
}

export const ProductImage: React.FC<ProductImageProps> = ({
    src,
    name,
    className,
    size = 'md'
}) => {
    const [error, setError] = useState(false);

    // Get icon based on keywords in name
    const getIcon = (name: string) => {
        const lowerName = name.toLowerCase();
        const sizes = { sm: 16, md: 24, lg: 32 };
        const iconSize = sizes[size];

        if (
            lowerName.includes('nasi') ||
            lowerName.includes('makan') ||
            lowerName.includes('ayam') ||
            lowerName.includes('sate') ||
            lowerName.includes('bakso') ||
            lowerName.includes('mie') ||
            lowerName.includes('soto') ||
            lowerName.includes('rendang') ||
            lowerName.includes('gado')
        ) {
            return <UtensilsCrossed size={iconSize} style={{ color: 'var(--text-muted)' }} />;
        }
        if (
            lowerName.includes('minum') ||
            lowerName.includes('es ') ||
            lowerName.includes('jus') ||
            lowerName.includes('kopi') ||
            lowerName.includes('teh') ||
            lowerName.includes('susu') ||
            lowerName.includes('air') ||
            lowerName.includes('cola') ||
            lowerName.includes('soda')
        ) {
            return <Coffee size={iconSize} style={{ color: 'var(--text-muted)' }} />;
        }
        return <Package size={iconSize} style={{ color: 'var(--text-muted)' }} />;
    };

    // Build the correct image URL
    const getImageUrl = (imagePath: string) => {
        if (!imagePath) return '';
        // If already a full URL, return as is
        if (imagePath.startsWith('http://') || imagePath.startsWith('https://')) {
            return imagePath;
        }
        // If already starts with /storage/, return as is
        if (imagePath.startsWith('/storage/')) {
            return imagePath;
        }
        // Add /storage/ prefix for Laravel storage paths
        return `/storage/${imagePath}`;
    };

    if (src && !error) {
        return (
            <img
                src={getImageUrl(src)}
                alt={name}
                loading="lazy"
                decoding="async"
                className={cn('w-full h-full object-cover', className)}
                onError={() => setError(true)}
            />
        );
    }

    return (
        <div
            className={cn('w-full h-full flex items-center justify-center', className)}
            style={{ background: 'var(--bg-tertiary)', color: 'var(--text-muted)' }}
        >
            {getIcon(name)}
        </div>
    );
};

export default ProductImage;
