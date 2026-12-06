import React from 'react';
import { Search, X } from 'lucide-react';
import { cn } from './cn';
import { usePrefersReducedMotion } from '@/hooks/useMotion';

/* ============================================
   Button
   ============================================ */
interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'success';
    size?: 'sm' | 'md' | 'lg';
    isLoading?: boolean;
    leftIcon?: React.ReactNode;
    rightIcon?: React.ReactNode;
}

export const Spinner: React.FC<{ size?: 'xs' | 'sm' | 'md' | 'lg'; className?: string }> = ({ size = 'md', className }) => {
    const sizes = { xs: 'h-3 w-3', sm: 'h-4 w-4', md: 'h-8 w-8', lg: 'h-12 w-12' };
    return (
        <svg className={cn('animate-spin', sizes[size], className)} viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
            <path
                className="opacity-75"
                fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
            />
        </svg>
    );
};

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
    (
        { className, variant = 'primary', size = 'md', isLoading = false, leftIcon, rightIcon, children, disabled, ...props },
        ref
    ) => {
        const variants = {
            primary: 'btn-primary',
            secondary: 'btn-secondary',
            ghost: 'btn-ghost',
            danger: 'btn-danger',
            success: 'btn-success',
        };
        const sizes = { sm: 'btn-sm', md: '', lg: 'btn-lg' };

        return (
            <button
                ref={ref}
                className={cn('btn', variants[variant], sizes[size], className)}
                disabled={disabled || isLoading}
                aria-busy={isLoading || undefined}
                {...props}
            >
                {isLoading ? <Spinner size="sm" /> : leftIcon}
                {children}
                {!isLoading && rightIcon}
            </button>
        );
    }
);
Button.displayName = 'Button';

/* ============================================
   Form controls
   ============================================ */
interface InputProps extends React.InputHTMLAttributes<HTMLInputElement> {
    label?: string;
    error?: string;
    hint?: string;
    leftAddon?: React.ReactNode;
    rightAddon?: React.ReactNode;
}

export const Input = React.forwardRef<HTMLInputElement, InputProps>(
    ({ className, label, error, hint, leftAddon, rightAddon, id, style, ...props }, ref) => {
        const autoId = React.useId();
        const inputId = id || `input-${autoId}`;
        const errorId = `${inputId}-error`;
        const hintId = `${inputId}-hint`;
        const describedBy = error ? errorId : hint ? hintId : props['aria-describedby'];

        return (
            <div className="form-group">
                {label && (
                    <label htmlFor={inputId} className="label">
                        {label}
                    </label>
                )}
                <div className="input-wrap">
                    {leftAddon && <div className="input-addon input-addon-left">{leftAddon}</div>}
                    <input
                        ref={ref}
                        id={inputId}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={describedBy}
                        className={cn('input', error && 'input-error', className)}
                        style={{
                            ...style,
                            paddingLeft: leftAddon ? '42px' : undefined,
                            paddingRight: rightAddon ? '42px' : undefined,
                        }}
                        {...props}
                    />
                    {rightAddon && <div className="input-addon input-addon-right">{rightAddon}</div>}
                </div>
                {error ? (
                    <p id={errorId} role="alert" className="form-error anim-fade-down">
                        {error}
                    </p>
                ) : hint ? (
                    <p id={hintId} className="form-hint">
                        {hint}
                    </p>
                ) : null}
            </div>
        );
    }
);
Input.displayName = 'Input';

interface TextareaProps extends React.TextareaHTMLAttributes<HTMLTextAreaElement> {
    label?: string;
    error?: string;
    hint?: string;
}

export const Textarea = React.forwardRef<HTMLTextAreaElement, TextareaProps>(
    ({ className, label, error, hint, id, ...props }, ref) => {
        const autoId = React.useId();
        const textareaId = id || `textarea-${autoId}`;
        const errorId = `${textareaId}-error`;
        const hintId = `${textareaId}-hint`;
        const describedBy = error ? errorId : hint ? hintId : props['aria-describedby'];

        return (
            <div className="form-group">
                {label && (
                    <label htmlFor={textareaId} className="label">
                        {label}
                    </label>
                )}
                <textarea
                    ref={ref}
                    id={textareaId}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                    className={cn('input', error && 'input-error', className)}
                    style={{ minHeight: '100px', resize: 'vertical' }}
                    {...props}
                />
                {error ? (
                    <p id={errorId} role="alert" className="form-error anim-fade-down">
                        {error}
                    </p>
                ) : hint ? (
                    <p id={hintId} className="form-hint">
                        {hint}
                    </p>
                ) : null}
            </div>
        );
    }
);
Textarea.displayName = 'Textarea';

interface SelectOption {
    value: string | number;
    label: string;
}

interface SelectProps extends React.SelectHTMLAttributes<HTMLSelectElement> {
    label?: string;
    error?: string;
    options?: SelectOption[];
    placeholder?: string;
    children?: React.ReactNode;
}

export const Select = React.forwardRef<HTMLSelectElement, SelectProps>(
    ({ className, label, error, options, placeholder, id, children, ...props }, ref) => {
        const autoId = React.useId();
        const selectId = id || `select-${autoId}`;
        const errorId = `${selectId}-error`;
        const describedBy = error ? errorId : props['aria-describedby'];

        return (
            <div className="form-group">
                {label && (
                    <label htmlFor={selectId} className="label">
                        {label}
                    </label>
                )}
                <select
                    ref={ref}
                    id={selectId}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                    className={cn('input select', error && 'input-error', className)}
                    {...props}
                >
                    {placeholder && <option value="">{placeholder}</option>}
                    {options
                        ? options.map((option) => (
                              <option key={option.value} value={option.value}>
                                  {option.label}
                              </option>
                          ))
                        : children}
                </select>
                {error && (
                    <p id={errorId} role="alert" className="form-error anim-fade-down">
                        {error}
                    </p>
                )}
            </div>
        );
    }
);
Select.displayName = 'Select';

interface CheckboxProps extends React.InputHTMLAttributes<HTMLInputElement> {
    label?: string;
}

export const Checkbox = React.forwardRef<HTMLInputElement, CheckboxProps>(({ className, label, id, ...props }, ref) => {
    const autoId = React.useId();
    const checkboxId = id || `checkbox-${autoId}`;

    return (
        <div className="flex items-center gap-2">
            <input ref={ref} type="checkbox" id={checkboxId} className={cn('checkbox', className)} {...props} />
            {label && (
                <label htmlFor={checkboxId} className="text-sm text-secondary cursor-pointer">
                    {label}
                </label>
            )}
        </div>
    );
});
Checkbox.displayName = 'Checkbox';

interface SwitchProps {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label?: React.ReactNode;
    description?: React.ReactNode;
    disabled?: boolean;
    className?: string;
    id?: string;
}

/** Accessible toggle switch with animated thumb. */
export const Switch: React.FC<SwitchProps> = ({ checked, onChange, label, description, disabled, className, id }) => {
    const autoId = React.useId();
    const switchId = id || `switch-${autoId}`;
    return (
        <div className={cn('switch-row', className)}>
            {(label || description) && (
                <label htmlFor={switchId} className="switch-text">
                    {label && <span className="switch-label">{label}</span>}
                    {description && <span className="switch-desc">{description}</span>}
                </label>
            )}
            <button
                id={switchId}
                type="button"
                role="switch"
                aria-checked={checked}
                disabled={disabled}
                onClick={() => onChange(!checked)}
                className={cn('switch', checked && 'is-on')}
            >
                <span className="switch-thumb" />
            </button>
        </div>
    );
};

interface SearchInputProps extends Omit<InputProps, 'leftAddon' | 'rightAddon'> {
    onSearch?: (value: string) => void;
    onClear?: () => void;
}

export const SearchInput: React.FC<SearchInputProps> = ({ onSearch, onChange, onClear, value, ...props }) => {
    const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        onChange?.(e);
        onSearch?.(e.target.value);
    };

    const hasValue = typeof value === 'string' ? value.length > 0 : false;

    return (
        <Input
            leftAddon={<Search size={18} />}
            rightAddon={
                hasValue && onClear ? (
                    <button type="button" className="input-clear" onClick={onClear} aria-label="Hapus pencarian">
                        <X size={16} />
                    </button>
                ) : undefined
            }
            placeholder="Cari..."
            value={value}
            onChange={handleChange}
            {...props}
        />
    );
};

/* ============================================
   Surfaces
   ============================================ */
interface CardProps extends React.HTMLAttributes<HTMLDivElement> {
    hover?: boolean;
    interactive?: boolean;
}

export const Card = React.forwardRef<HTMLDivElement, CardProps>(({ className, hover = false, interactive = false, ...props }, ref) => (
    <div ref={ref} className={cn('card', (hover || interactive) && 'cursor-pointer hover-lift press', className)} {...props} />
));
Card.displayName = 'Card';

export const CardHeader: React.FC<React.HTMLAttributes<HTMLDivElement>> = ({ className, ...props }) => (
    <div className={cn('card-header', className)} {...props} />
);

export const CardTitle: React.FC<React.HTMLAttributes<HTMLHeadingElement>> = ({ className, ...props }) => (
    <h3 className={cn('card-title', className)} {...props} />
);

export const CardBody: React.FC<React.HTMLAttributes<HTMLDivElement>> = ({ className, ...props }) => (
    <div className={cn('card-body', className)} {...props} />
);

/* ============================================
   Badge / Avatar / Kbd
   ============================================ */
interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement> {
    variant?: 'primary' | 'success' | 'warning' | 'danger' | 'info' | 'neutral';
    dot?: boolean;
}

export const Badge: React.FC<BadgeProps> = ({ className, variant = 'neutral', dot, children, ...props }) => {
    const variants = {
        primary: 'badge-primary',
        success: 'badge-success',
        warning: 'badge-warning',
        danger: 'badge-danger',
        info: 'badge-info',
        neutral: 'badge-neutral',
    };

    return (
        <span className={cn('badge', variants[variant], className)} {...props}>
            {dot && <span className="badge-dot" />}
            {children}
        </span>
    );
};

interface AvatarProps extends React.HTMLAttributes<HTMLDivElement> {
    src?: string | null;
    alt?: string;
    size?: 'sm' | 'md' | 'lg';
    fallback?: string;
}

export const Avatar: React.FC<AvatarProps> = ({ className, src, alt, size = 'md', fallback, ...props }) => {
    const sizes = { sm: 'avatar-sm', md: 'avatar-md', lg: 'avatar-lg' };
    const initials = fallback
        ? fallback
              .split(' ')
              .filter(Boolean)
              .map((n) => n[0])
              .join('')
              .toUpperCase()
              .slice(0, 2)
        : '?';

    return (
        <div className={cn('avatar', sizes[size], className)} {...props}>
            {src ? <img src={src} alt={alt ?? fallback ?? ''} /> : initials}
        </div>
    );
};

export const Kbd: React.FC<React.HTMLAttributes<HTMLElement>> = ({ className, ...props }) => (
    <kbd className={cn('kbd', className)} {...props} />
);

/* ============================================
   Loading + empty states
   ============================================ */
interface SkeletonProps {
    className?: string;
    width?: string | number;
    height?: string | number;
    rounded?: 'md' | 'lg' | 'full';
}

export const Skeleton: React.FC<SkeletonProps> = ({ className, width, height, rounded }) => (
    <div
        className={cn('skeleton', rounded === 'full' && 'rounded-full', rounded === 'lg' && 'rounded-lg', className)}
        style={{ width, height: height || '1rem' }}
        aria-hidden="true"
    />
);

export const SkeletonText: React.FC<{ lines?: number; className?: string }> = ({ lines = 3, className }) => (
    <div className={cn('space-y-2', className)}>
        {Array.from({ length: lines }).map((_, i) => (
            <Skeleton key={i} width={i === lines - 1 ? '60%' : '100%'} />
        ))}
    </div>
);

export const SkeletonCard: React.FC<{ className?: string }> = ({ className }) => (
    <div className={cn('card', className)}>
        <div className="flex items-center gap-4">
            <Skeleton width={48} height={48} rounded="lg" />
            <div style={{ flex: 1 }}>
                <Skeleton width="45%" height="0.8rem" />
                <div style={{ height: 10 }} />
                <Skeleton width="70%" height="1.4rem" />
            </div>
        </div>
    </div>
);

interface EmptyStateProps {
    icon?: React.ReactNode;
    title: string;
    description?: string;
    action?: React.ReactNode;
    className?: string;
}

export const EmptyState: React.FC<EmptyStateProps> = ({ icon, title, description, action, className }) => (
    <div className={cn('empty-state', className)}>
        {icon && (
            <div className="empty-state-icon anim-pop">
                <span className="empty-state-ring" />
                {icon}
            </div>
        )}
        <h3 className="empty-state-title">{title}</h3>
        {description && <p className="empty-state-desc">{description}</p>}
        {action && <div className="empty-state-action">{action}</div>}
    </div>
);

/* ============================================
   Progress
   ============================================ */
interface ProgressProps {
    value: number;
    max?: number;
    className?: string;
    variant?: 'primary' | 'success' | 'warning' | 'danger';
    showLabel?: boolean;
}

export const Progress: React.FC<ProgressProps> = ({ value, max = 100, className, variant = 'primary', showLabel }) => {
    const percentage = Math.min(100, Math.max(0, max > 0 ? (value / max) * 100 : 0));
    const [width, setWidth] = React.useState(0);

    // Animate from 0 on mount / whenever the value changes
    React.useEffect(() => {
        const id = requestAnimationFrame(() => setWidth(percentage));
        return () => cancelAnimationFrame(id);
    }, [percentage]);

    return (
        <div className={cn('progress', className)} role="progressbar" aria-valuenow={Math.round(percentage)} aria-valuemin={0} aria-valuemax={100}>
            <div className={cn('progress-bar', `progress-${variant}`)} style={{ width: `${width}%` }} />
            {showLabel && <span className="progress-label">{Math.round(percentage)}%</span>}
        </div>
    );
};

interface ProgressRingProps {
    value: number;
    max?: number;
    size?: number;
    stroke?: number;
    color?: string;
    children?: React.ReactNode;
}

/** Circular progress with animated stroke. */
export const ProgressRing: React.FC<ProgressRingProps> = ({ value, max = 100, size = 64, stroke = 6, color = 'var(--color-primary-500)', children }) => {
    const reduced = usePrefersReducedMotion();
    const radius = (size - stroke) / 2;
    const circumference = 2 * Math.PI * radius;
    const pct = Math.min(1, Math.max(0, max > 0 ? value / max : 0));
    const [offset, setOffset] = React.useState(circumference);

    React.useEffect(() => {
        const id = requestAnimationFrame(() => setOffset(circumference * (1 - pct)));
        return () => cancelAnimationFrame(id);
    }, [pct, circumference]);

    return (
        <div className="progress-ring" style={{ width: size, height: size }}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
                <circle cx={size / 2} cy={size / 2} r={radius} fill="none" stroke="var(--bg-tertiary)" strokeWidth={stroke} />
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={radius}
                    fill="none"
                    stroke={color}
                    strokeWidth={stroke}
                    strokeLinecap="round"
                    strokeDasharray={circumference}
                    strokeDashoffset={reduced ? circumference * (1 - pct) : offset}
                    transform={`rotate(-90 ${size / 2} ${size / 2})`}
                    style={{ transition: 'stroke-dashoffset 900ms var(--ease-out-expo)' }}
                />
            </svg>
            {children && <div className="progress-ring-content">{children}</div>}
        </div>
    );
};
