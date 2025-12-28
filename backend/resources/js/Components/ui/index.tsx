import React from 'react';
import { clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

// Utility function to merge class names
export function cn(...inputs: (string | undefined | null | false)[]) {
    return twMerge(clsx(inputs));
}

// Button Component
interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'success';
    size?: 'sm' | 'md' | 'lg';
    isLoading?: boolean;
    leftIcon?: React.ReactNode;
    rightIcon?: React.ReactNode;
}

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
    ({
        className,
        variant = 'primary',
        size = 'md',
        isLoading = false,
        leftIcon,
        rightIcon,
        children,
        disabled,
        ...props
    }, ref) => {
        const variants = {
            primary: 'btn-primary',
            secondary: 'btn-secondary',
            ghost: 'btn-ghost',
            danger: 'btn-danger',
            success: 'btn-success',
        };

        const sizes = {
            sm: 'btn-sm',
            md: '',
            lg: 'btn-lg',
        };

        return (
            <button
                ref={ref}
                className={cn('btn', variants[variant], sizes[size], className)}
                disabled={disabled || isLoading}
                {...props}
            >
                {isLoading ? (
                    <svg className="animate-spin h-4 w-4" viewBox="0 0 24 24">
                        <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" fill="none" />
                        <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                    </svg>
                ) : leftIcon}
                {children}
                {!isLoading && rightIcon}
            </button>
        );
    }
);
Button.displayName = 'Button';

// Input Component
interface InputProps extends React.InputHTMLAttributes<HTMLInputElement> {
    label?: string;
    error?: string;
    leftAddon?: React.ReactNode;
    rightAddon?: React.ReactNode;
}

export const Input = React.forwardRef<HTMLInputElement, InputProps>(
    ({ className, label, error, leftAddon, rightAddon, id, style, ...props }, ref) => {
        const inputId = id || `input-${Math.random().toString(36).substr(2, 9)}`;

        return (
            <div className="form-group">
                {label && <label htmlFor={inputId} className="label">{label}</label>}
                <div style={{ position: 'relative', display: 'flex', alignItems: 'center' }}>
                    {leftAddon && (
                        <div style={{
                            position: 'absolute',
                            left: '12px',
                            color: '#9ca3af',
                            display: 'flex',
                            alignItems: 'center',
                            pointerEvents: 'none',
                            zIndex: 1,
                        }}>
                            {leftAddon}
                        </div>
                    )}
                    <input
                        ref={ref}
                        id={inputId}
                        className={cn('input', error && 'input-error', className)}
                        style={{
                            ...style,
                            paddingLeft: leftAddon ? '40px' : undefined,
                            paddingRight: rightAddon ? '40px' : undefined,
                        }}
                        {...props}
                    />
                    {rightAddon && (
                        <div style={{
                            position: 'absolute',
                            right: '12px',
                            color: '#9ca3af',
                            display: 'flex',
                            alignItems: 'center',
                            zIndex: 1,
                        }}>
                            {rightAddon}
                        </div>
                    )}
                </div>
                {error && <p className="form-error">{error}</p>}
            </div>
        );
    }
);
Input.displayName = 'Input';

// Textarea Component
interface TextareaProps extends React.TextareaHTMLAttributes<HTMLTextAreaElement> {
    label?: string;
    error?: string;
}

export const Textarea = React.forwardRef<HTMLTextAreaElement, TextareaProps>(
    ({ className, label, error, id, ...props }, ref) => {
        const textareaId = id || `textarea-${Math.random().toString(36).substr(2, 9)}`;

        return (
            <div className="form-group">
                {label && <label htmlFor={textareaId} className="label">{label}</label>}
                <textarea
                    ref={ref}
                    id={textareaId}
                    className={cn('input', error && 'input-error', className)}
                    style={{ minHeight: '100px', resize: 'vertical' }}
                    {...props}
                />
                {error && <p className="form-error">{error}</p>}
            </div>
        );
    }
);
Textarea.displayName = 'Textarea';

// Select Component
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
        const selectId = id || `select-${Math.random().toString(36).substr(2, 9)}`;

        return (
            <div className="form-group">
                {label && <label htmlFor={selectId} className="label">{label}</label>}
                <select
                    ref={ref}
                    id={selectId}
                    className={cn('input select', error && 'input-error', className)}
                    {...props}
                >
                    {placeholder && <option value="">{placeholder}</option>}
                    {options ? options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    )) : children}
                </select>
                {error && <p className="form-error">{error}</p>}
            </div>
        );
    }
);
Select.displayName = 'Select';

// Checkbox Component
interface CheckboxProps extends React.InputHTMLAttributes<HTMLInputElement> {
    label?: string;
}

export const Checkbox = React.forwardRef<HTMLInputElement, CheckboxProps>(
    ({ className, label, id, ...props }, ref) => {
        const checkboxId = id || `checkbox-${Math.random().toString(36).substr(2, 9)}`;

        return (
            <div className="flex items-center gap-2">
                <input
                    ref={ref}
                    type="checkbox"
                    id={checkboxId}
                    className={cn('checkbox', className)}
                    {...props}
                />
                {label && (
                    <label htmlFor={checkboxId} className="text-sm text-secondary cursor-pointer">
                        {label}
                    </label>
                )}
            </div>
        );
    }
);
Checkbox.displayName = 'Checkbox';

// Card Component
interface CardProps extends React.HTMLAttributes<HTMLDivElement> {
    hover?: boolean;
}

export const Card = React.forwardRef<HTMLDivElement, CardProps>(
    ({ className, hover = false, ...props }, ref) => (
        <div
            ref={ref}
            className={cn('card', hover && 'cursor-pointer', className)}
            {...props}
        />
    )
);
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

// Badge Component
interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement> {
    variant?: 'primary' | 'success' | 'warning' | 'danger' | 'info' | 'neutral';
}

export const Badge: React.FC<BadgeProps> = ({ className, variant = 'neutral', ...props }) => {
    const variants = {
        primary: 'badge-primary',
        success: 'badge-success',
        warning: 'badge-warning',
        danger: 'badge-danger',
        info: 'badge-info',
        neutral: 'badge-neutral',
    };

    return <span className={cn('badge', variants[variant], className)} {...props} />;
};

// Avatar Component
interface AvatarProps extends React.HTMLAttributes<HTMLDivElement> {
    src?: string;
    alt?: string;
    size?: 'sm' | 'md' | 'lg';
    fallback?: string;
}

export const Avatar: React.FC<AvatarProps> = ({ className, src, alt, size = 'md', fallback, ...props }) => {
    const sizes = {
        sm: 'avatar-sm',
        md: 'avatar-md',
        lg: 'avatar-lg',
    };

    const initials = fallback
        ? fallback.split(' ').map(n => n[0]).join('').toUpperCase().slice(0, 2)
        : '?';

    return (
        <div className={cn('avatar', sizes[size], className)} {...props}>
            {src ? <img src={src} alt={alt} /> : initials}
        </div>
    );
};

// Modal Component
interface ModalProps {
    isOpen: boolean;
    onClose: () => void;
    title?: string;
    size?: 'sm' | 'md' | 'lg' | 'xl';
    children: React.ReactNode;
}

export const Modal: React.FC<ModalProps> = ({ isOpen, onClose, title, size = 'md', children }) => {
    if (!isOpen) return null;

    const sizeStyles: Record<string, string> = {
        sm: '400px',
        md: '500px',
        lg: '600px',
        xl: '800px',
    };

    return (
        <div className="modal-backdrop" onClick={onClose}>
            <div
                className="modal"
                style={{ maxWidth: sizeStyles[size] }}
                onClick={(e) => e.stopPropagation()}
            >
                {title && (
                    <div className="modal-header">
                        <h3 className="modal-title">{title}</h3>
                        <Button variant="ghost" size="sm" onClick={onClose} className="btn-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                <path d="M18 6L6 18M6 6l12 12" />
                            </svg>
                        </Button>
                    </div>
                )}
                <div className="modal-body">{children}</div>
            </div>
        </div>
    );
};

// Dropdown Component
interface DropdownItem {
    label: string;
    onClick: () => void;
    icon?: React.ReactNode;
    variant?: 'default' | 'danger';
    divider?: boolean;
}

interface DropdownProps {
    trigger: React.ReactNode;
    items: DropdownItem[];
    align?: 'left' | 'right';
}

export const Dropdown: React.FC<DropdownProps> = ({ trigger, items, align = 'right' }) => {
    const [isOpen, setIsOpen] = React.useState(false);
    const dropdownRef = React.useRef<HTMLDivElement>(null);

    React.useEffect(() => {
        const handleClickOutside = (event: MouseEvent) => {
            if (dropdownRef.current && !dropdownRef.current.contains(event.target as Node)) {
                setIsOpen(false);
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, []);

    return (
        <div className="dropdown" ref={dropdownRef}>
            <div onClick={() => setIsOpen(!isOpen)}>{trigger}</div>
            {isOpen && (
                <div className="dropdown-menu" style={{ [align === 'left' ? 'left' : 'right']: 0 }}>
                    {items.map((item, index) => (
                        <React.Fragment key={index}>
                            {item.divider && <div className="dropdown-divider" />}
                            <div
                                className={cn(
                                    'dropdown-item',
                                    item.variant === 'danger' && 'dropdown-item-danger'
                                )}
                                onClick={() => {
                                    item.onClick();
                                    setIsOpen(false);
                                }}
                            >
                                {item.icon}
                                {item.label}
                            </div>
                        </React.Fragment>
                    ))}
                </div>
            )}
        </div>
    );
};

// Loading Spinner
interface SpinnerProps {
    size?: 'sm' | 'md' | 'lg';
    className?: string;
}

export const Spinner: React.FC<SpinnerProps> = ({ size = 'md', className }) => {
    const sizes = {
        sm: 'h-4 w-4',
        md: 'h-8 w-8',
        lg: 'h-12 w-12',
    };

    return (
        <svg
            className={cn('animate-spin', sizes[size], className)}
            viewBox="0 0 24 24"
            fill="none"
        >
            <circle
                className="opacity-25"
                cx="12"
                cy="12"
                r="10"
                stroke="currentColor"
                strokeWidth="4"
            />
            <path
                className="opacity-75"
                fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
            />
        </svg>
    );
};

// Empty State
interface EmptyStateProps {
    icon?: React.ReactNode;
    title: string;
    description?: string;
    action?: React.ReactNode;
}

export const EmptyState: React.FC<EmptyStateProps> = ({ icon, title, description, action }) => (
    <div className="flex flex-col items-center justify-center py-12 text-center">
        {icon && <div className="mb-4 text-muted">{icon}</div>}
        <h3 className="text-lg font-semibold mb-2">{title}</h3>
        {description && <p className="text-sm text-muted mb-4 max-w-sm">{description}</p>}
        {action}
    </div>
);

// Skeleton Loader
interface SkeletonProps {
    className?: string;
    width?: string | number;
    height?: string | number;
}

export const Skeleton: React.FC<SkeletonProps> = ({ className, width, height }) => (
    <div
        className={cn('skeleton', className)}
        style={{ width, height: height || '1rem' }}
    />
);

// Stats Card
interface StatCardProps {
    label: string;
    value: string | number;
    change?: {
        value: number;
        type: 'up' | 'down';
    };
    icon?: React.ReactNode;
    iconColor?: 'primary' | 'success' | 'warning' | 'danger';
}

export const StatCard: React.FC<StatCardProps> = ({
    label,
    value,
    change,
    icon,
    iconColor = 'primary'
}) => {
    const iconColors = {
        primary: 'stat-icon-primary',
        success: 'stat-icon-success',
        warning: 'stat-icon-warning',
        danger: 'stat-icon-danger',
    };

    return (
        <div className="stat-card">
            {icon && (
                <div className={cn('stat-icon', iconColors[iconColor])}>
                    {icon}
                </div>
            )}
            <div className="stat-content">
                <p className="stat-label">{label}</p>
                <p className="stat-value">{value}</p>
                {change && (
                    <span className={cn('stat-change', change.type === 'up' ? 'stat-change-up' : 'stat-change-down')}>
                        {change.type === 'up' ? '↑' : '↓'} {Math.abs(change.value)}%
                    </span>
                )}
            </div>
        </div>
    );
};

// Table Components
interface TableColumn<T> {
    key: string;
    header: string;
    render?: (item: T) => React.ReactNode;
    className?: string;
}

interface TableProps<T> {
    columns: TableColumn<T>[];
    data: T[];
    keyExtractor: (item: T) => string | number;
    isLoading?: boolean;
    emptyMessage?: string;
    onRowClick?: (item: T) => void;
}

export function Table<T>({
    columns,
    data,
    keyExtractor,
    isLoading,
    emptyMessage = 'No data found',
    onRowClick
}: TableProps<T>) {
    if (isLoading) {
        return (
            <div className="table-container">
                <table className="table">
                    <thead>
                        <tr>
                            {columns.map((col) => (
                                <th key={col.key}>{col.header}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {[1, 2, 3].map((i) => (
                            <tr key={i}>
                                {columns.map((col) => (
                                    <td key={col.key}>
                                        <Skeleton width="80%" />
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        );
    }

    if (data.length === 0) {
        return (
            <div className="table-container p-8">
                <EmptyState title={emptyMessage} />
            </div>
        );
    }

    return (
        <div className="table-container">
            <table className="table">
                <thead>
                    <tr>
                        {columns.map((col) => (
                            <th key={col.key} className={col.className}>{col.header}</th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {data.map((item) => (
                        <tr
                            key={keyExtractor(item)}
                            onClick={() => onRowClick?.(item)}
                            className={onRowClick ? 'cursor-pointer' : ''}
                        >
                            {columns.map((col) => (
                                <td key={col.key} className={col.className}>
                                    {col.render
                                        ? col.render(item)
                                        : (item as Record<string, unknown>)[col.key] as React.ReactNode}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

// Tabs Component
interface Tab {
    id: string;
    label: string;
    content: React.ReactNode;
    badge?: number;
}

interface TabsProps {
    tabs: Tab[];
    defaultTab?: string;
    onChange?: (tabId: string) => void;
}

export const Tabs: React.FC<TabsProps> = ({ tabs, defaultTab, onChange }) => {
    const [activeTab, setActiveTab] = React.useState(defaultTab || tabs[0]?.id);

    const handleTabChange = (tabId: string) => {
        setActiveTab(tabId);
        onChange?.(tabId);
    };

    const activeContent = tabs.find((t) => t.id === activeTab)?.content;

    return (
        <div>
            <div className="tabs">
                {tabs.map((tab) => (
                    <div
                        key={tab.id}
                        className={cn('tab', activeTab === tab.id && 'active')}
                        onClick={() => handleTabChange(tab.id)}
                    >
                        {tab.label}
                        {tab.badge !== undefined && tab.badge > 0 && (
                            <span className="ml-2 badge badge-danger" style={{ fontSize: '0.65rem', padding: '2px 6px' }}>
                                {tab.badge}
                            </span>
                        )}
                    </div>
                ))}
            </div>
            <div className="animate-fadeIn">{activeContent}</div>
        </div>
    );
};

// Progress Bar
interface ProgressProps {
    value: number;
    max?: number;
    className?: string;
}

export const Progress: React.FC<ProgressProps> = ({ value, max = 100, className }) => {
    const percentage = Math.min(100, Math.max(0, (value / max) * 100));

    return (
        <div className={cn('progress', className)}>
            <div className="progress-bar" style={{ width: `${percentage}%` }} />
        </div>
    );
};

// Toast Notification System
type ToastType = 'success' | 'error' | 'warning' | 'info';

interface ToastMessage {
    id: string;
    type: ToastType;
    message: string;
}

interface ToastContextType {
    toasts: ToastMessage[];
    addToast: (type: ToastType, message: string) => void;
    removeToast: (id: string) => void;
}

interface UseToastReturn extends ToastContextType {
    success: (message: string) => void;
    error: (message: string) => void;
    warning: (message: string) => void;
    info: (message: string) => void;
}

const ToastContext = React.createContext<ToastContextType | undefined>(undefined);

export const useToast = (): UseToastReturn => {
    const context = React.useContext(ToastContext);
    if (!context) {
        // Return a no-op if not inside provider
        return {
            toasts: [],
            addToast: (type: ToastType, message: string) => console.log(`[${type}] ${message}`),
            removeToast: (id: string) => { },
            success: (message: string) => console.log(`[success] ${message}`),
            error: (message: string) => console.log(`[error] ${message}`),
            warning: (message: string) => console.log(`[warning] ${message}`),
            info: (message: string) => console.log(`[info] ${message}`),
        };
    }
    return {
        ...context,
        success: (message: string) => context.addToast('success', message),
        error: (message: string) => context.addToast('error', message),
        warning: (message: string) => context.addToast('warning', message),
        info: (message: string) => context.addToast('info', message),
    };
};

export const ToastProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
    const [toasts, setToasts] = React.useState<ToastMessage[]>([]);

    const addToast = React.useCallback((type: ToastType, message: string) => {
        const id = Math.random().toString(36).substr(2, 9);
        setToasts((prev) => [...prev, { id, type, message }]);

        setTimeout(() => {
            setToasts((prev) => prev.filter((t) => t.id !== id));
        }, 4000);
    }, []);

    const removeToast = React.useCallback((id: string) => {
        setToasts((prev) => prev.filter((t) => t.id !== id));
    }, []);

    return (
        <ToastContext.Provider value={{ toasts, addToast, removeToast }}>
            {children}
            <ToastContainer toasts={toasts} removeToast={removeToast} />
        </ToastContext.Provider>
    );
};

const ToastContainer: React.FC<{ toasts: ToastMessage[]; removeToast: (id: string) => void }> = ({
    toasts,
    removeToast,
}) => {
    const typeStyles: Record<ToastType, { bg: string; icon: string; color: string }> = {
        success: { bg: 'rgba(16, 185, 129, 0.95)', icon: '✓', color: '#fff' },
        error: { bg: 'rgba(239, 68, 68, 0.95)', icon: '✕', color: '#fff' },
        warning: { bg: 'rgba(245, 158, 11, 0.95)', icon: '⚠', color: '#fff' },
        info: { bg: 'rgba(59, 130, 246, 0.95)', icon: 'ℹ', color: '#fff' },
    };

    return (
        <div
            style={{
                position: 'fixed',
                top: '20px',
                right: '20px',
                zIndex: 9999,
                display: 'flex',
                flexDirection: 'column',
                gap: '10px',
                pointerEvents: 'none',
            }}
        >
            {toasts.map((toast) => (
                <div
                    key={toast.id}
                    style={{
                        background: typeStyles[toast.type].bg,
                        color: typeStyles[toast.type].color,
                        padding: '14px 20px',
                        borderRadius: '12px',
                        boxShadow: '0 10px 40px rgba(0,0,0,0.3)',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '12px',
                        minWidth: '280px',
                        maxWidth: '400px',
                        animation: 'slideIn 0.3s ease-out',
                        pointerEvents: 'auto',
                        backdropFilter: 'blur(10px)',
                    }}
                >
                    <span style={{ fontSize: '18px', fontWeight: 'bold' }}>
                        {typeStyles[toast.type].icon}
                    </span>
                    <span style={{ flex: 1, fontSize: '14px', fontWeight: '500' }}>{toast.message}</span>
                    <button
                        onClick={() => removeToast(toast.id)}
                        style={{
                            background: 'transparent',
                            border: 'none',
                            color: 'inherit',
                            cursor: 'pointer',
                            fontSize: '18px',
                            opacity: 0.7,
                            padding: '0',
                            lineHeight: 1,
                        }}
                    >
                        ×
                    </button>
                </div>
            ))}
            <style>{`
                @keyframes slideIn {
                    from { transform: translateX(100%); opacity: 0; }
                    to { transform: translateX(0); opacity: 1; }
                }
            `}</style>
        </div>
    );
};

// Search Input
interface SearchInputProps extends Omit<InputProps, 'leftAddon'> {
    onSearch?: (value: string) => void;
}

export const SearchInput: React.FC<SearchInputProps> = ({ onSearch, onChange, ...props }) => {
    const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        onChange?.(e);
        onSearch?.(e.target.value);
    };

    return (
        <Input
            leftAddon={
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                    <circle cx="11" cy="11" r="8" />
                    <path d="M21 21l-4.35-4.35" />
                </svg>
            }
            placeholder="Search..."
            onChange={handleChange}
            {...props}
        />
    );
};
