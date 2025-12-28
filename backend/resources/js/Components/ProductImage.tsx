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

    // Get a consistent color based on product name
    const getPlaceholderColor = (name: string) => {
        const colors = [
            'from-indigo-500 to-purple-600',
            'from-emerald-500 to-teal-600',
            'from-orange-500 to-red-600',
            'from-blue-500 to-cyan-600',
            'from-pink-500 to-rose-600',
            'from-amber-500 to-yellow-600',
            'from-violet-500 to-fuchsia-600',
            'from-lime-500 to-green-600',
        ];
        let hash = 0;
        for (let i = 0; i < name.length; i++) {
            hash = name.charCodeAt(i) + ((hash << 5) - hash);
        }
        const index = Math.abs(hash) % colors.length;
        return colors[index];
    };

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
            return <UtensilsCrossed size={iconSize} className="text-white/80" />;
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
            return <Coffee size={iconSize} className="text-white/80" />;
        }
        return <Package size={iconSize} className="text-white/80" />;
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
                className={cn('w-full h-full object-cover', className)}
                onError={() => setError(true)}
            />
        );
    }

    return (
        <div className={cn(
            'w-full h-full flex items-center justify-center bg-gradient-to-br',
            getPlaceholderColor(name),
            className
        )}>
            {getIcon(name)}
        </div>
    );
};

export default ProductImage;
