import React from 'react';
import { cn } from './cn';
import { useCountUp, useInView } from '@/hooks/useMotion';
import { formatNumber } from '@/lib/format';

/* ============================================
   AnimatedNumber — counts up/down to `value`
   ============================================ */
interface AnimatedNumberProps {
    value: number;
    format?: (n: number) => string;
    duration?: number;
    className?: string;
    style?: React.CSSProperties;
}

export const AnimatedNumber: React.FC<AnimatedNumberProps> = ({ value, format = formatNumber, duration = 900, className, style }) => {
    const current = useCountUp(value, duration);
    // Keep the final value exact (avoids 1.9999 → "2" rounding differences at rest)
    const display = Math.abs(current - value) < 0.5 ? value : current;
    return (
        <span className={cn('tabular-nums', className)} style={style}>
            {format(Math.round(display))}
        </span>
    );
};

/* ============================================
   Stagger — children fade-up one after another
   ============================================ */
interface StaggerProps extends React.HTMLAttributes<HTMLDivElement> {
    variant?: 'up' | 'scale' | 'left';
    as?: 'div' | 'ul' | 'section' | 'tbody';
    step?: number;
}

export const Stagger: React.FC<StaggerProps> = ({ children, className, variant = 'up', step, style, ...rest }) => {
    const cls = variant === 'scale' ? 'stagger-scale' : variant === 'left' ? 'stagger-left' : 'stagger';
    return (
        <div className={cn(cls, className)} style={style} {...rest}>
            {React.Children.toArray(children).map((child, i) =>
                React.isValidElement<{ style?: React.CSSProperties }>(child)
                    ? React.cloneElement(child, {
                          style: { ...child.props.style, ['--i' as string]: i, ...(step ? { animationDelay: `${i * step}ms` } : {}) } as React.CSSProperties,
                      })
                    : child
            )}
        </div>
    );
};

/* ============================================
   Reveal — fades/slides in when scrolled into view
   ============================================ */
interface RevealProps extends React.HTMLAttributes<HTMLDivElement> {
    delay?: number;
}

export const Reveal: React.FC<RevealProps> = ({ children, className, delay = 0, style, ...rest }) => {
    const { ref, inView } = useInView<HTMLDivElement>({ threshold: 0.12 });
    return (
        <div
            ref={ref}
            className={cn('reveal', inView && 'is-visible', className)}
            style={{ ...style, ['--reveal-delay' as string]: `${delay}ms` } as React.CSSProperties}
            {...rest}
        >
            {children}
        </div>
    );
};

/* ============================================
   PageTransition — re-triggers a fade-up on route change
   ============================================ */
export const PageTransition: React.FC<{ routeKey: string; children: React.ReactNode; className?: string }> = ({ routeKey, children, className }) => (
    <div key={routeKey} className={cn('page-enter', className)}>
        {children}
    </div>
);
