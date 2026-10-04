import React from 'react';
import { Crown, Gem, Medal, Award } from 'lucide-react';
import { cn } from '@/Components/ui';

export type Tier = 'bronze' | 'silver' | 'gold' | 'platinum';

export const tierMeta: Record<Tier, { label: string; min: number; next: Tier | null; nextMin: number | null; icon: React.ComponentType<{ size?: number }> }> = {
    bronze: { label: 'Bronze', min: 0, next: 'silver', nextMin: 1000, icon: Award },
    silver: { label: 'Silver', min: 1000, next: 'gold', nextMin: 5000, icon: Medal },
    gold: { label: 'Gold', min: 5000, next: 'platinum', nextMin: 10000, icon: Crown },
    platinum: { label: 'Platinum', min: 10000, next: null, nextMin: null, icon: Gem },
};

export function tierOf(points: number): Tier {
    if (points >= 10000) return 'platinum';
    if (points >= 5000) return 'gold';
    if (points >= 1000) return 'silver';
    return 'bronze';
}

/** Loyalty tier pill (bronze / silver / gold / platinum). */
export const TierBadge: React.FC<{ tier: Tier; size?: 'sm' | 'md'; className?: string }> = ({ tier, size = 'sm', className }) => {
    const meta = tierMeta[tier];
    const Icon = meta.icon;
    return (
        <span className={cn('tier-badge', `tier-${tier}`, size === 'md' && 'tier-md', className)}>
            <Icon size={size === 'md' ? 15 : 12} />
            {meta.label}
        </span>
    );
};
