import React from 'react';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ArrowUpRight, ArrowDownRight, Minus } from 'lucide-react';
import { cn } from './cn';
import { EmptyState, Skeleton } from './core';
import { AnimatedNumber } from './motion';

/* ============================================
   PageHeader — consistent title block for pages
   ============================================ */
export interface BreadcrumbItem {
    label: string;
    href?: string;
}

interface PageHeaderProps {
    title: React.ReactNode;
    subtitle?: React.ReactNode;
    icon?: React.ReactNode;
    actions?: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    className?: string;
}

export const PageHeader: React.FC<PageHeaderProps> = ({ title, subtitle, icon, actions, breadcrumbs, className }) => (
    <div className={cn('page-header-row', className)}>
        <div className="page-header-main">
            {icon && <div className="page-header-icon">{icon}</div>}
            <div style={{ minWidth: 0 }}>
                {breadcrumbs && breadcrumbs.length > 0 && (
                    <nav className="page-breadcrumbs" aria-label="Breadcrumb">
                        {breadcrumbs.map((crumb, index) => (
                            <React.Fragment key={`${crumb.label}-${index}`}>
                                {index > 0 && <ChevronRight size={13} aria-hidden="true" />}
                                {crumb.href ? (
                                    <Link href={crumb.href}>{crumb.label}</Link>
                                ) : (
                                    <span aria-current="page">{crumb.label}</span>
                                )}
                            </React.Fragment>
                        ))}
                    </nav>
                )}
                <h1 className="page-title">{title}</h1>
                {subtitle && <p className="page-subtitle">{subtitle}</p>}
            </div>
        </div>
        {actions && <div className="page-header-actions">{actions}</div>}
    </div>
);

/* ============================================
   StatCard — animated KPI tile
   ============================================ */
interface StatCardProps {
    label: string;
    /** Static display value. Ignored when `count` is provided. */
    value?: string | number;
    /** Numeric value that counts up on mount / change (numeric strings — Laravel decimals — are coerced). */
    count?: number | string;
    /** Formatter for `count` (default: id-ID number). */
    format?: (n: number) => string;
    change?: {
        value: number;
        type: 'up' | 'down' | 'flat';
        /** e.g. "vs kemarin" */
        suffix?: string;
    } | null;
    icon?: React.ReactNode;
    iconColor?: 'primary' | 'success' | 'warning' | 'danger';
    hint?: React.ReactNode;
    className?: string;
    style?: React.CSSProperties;
}

export const StatCard: React.FC<StatCardProps> = ({
    label,
    value,
    count,
    format,
    change,
    icon,
    iconColor = 'primary',
    hint,
    className,
    style,
}) => {
    const iconColors = {
        primary: 'stat-icon-primary',
        success: 'stat-icon-success',
        warning: 'stat-icon-warning',
        danger: 'stat-icon-danger',
    };

    const numeric = count === undefined || count === null || count === '' || !Number.isFinite(Number(count)) ? null : Number(count);
    const ChangeIcon = change?.type === 'up' ? ArrowUpRight : change?.type === 'down' ? ArrowDownRight : Minus;

    return (
        <div className={cn('stat-card', className)} style={style}>
            <div className="stat-top">
                {icon && <div className={cn('stat-icon', iconColors[iconColor])}>{icon}</div>}
                <div className="stat-content">
                    <p className="stat-label">{label}</p>
                    <p className="stat-value">{numeric !== null ? <AnimatedNumber value={numeric} format={format} /> : value}</p>
                </div>
            </div>
            {(change || hint) && (
                <div className="stat-foot">
                    <div className="stat-foot-left">
                        {change && (
                            <span className={cn('stat-change', change.type === 'up' ? 'stat-change-up' : change.type === 'down' ? 'stat-change-down' : 'stat-change-flat')}>
                                <ChangeIcon size={12} />
                                {Math.abs(change.value).toFixed(1)}%
                                {change.suffix && <span className="stat-change-suffix">{change.suffix}</span>}
                            </span>
                        )}
                        {hint && <p className="stat-hint">{hint}</p>}
                    </div>
                </div>
            )}
        </div>
    );
};

/* ============================================
   Table
   ============================================ */
interface TableColumn<T> {
    key: string;
    header: React.ReactNode;
    render?: (item: T) => React.ReactNode;
    className?: string;
}

interface TableProps<T> {
    columns: TableColumn<T>[];
    data: T[];
    keyExtractor: (item: T) => string | number;
    isLoading?: boolean;
    emptyMessage?: string;
    emptyDescription?: string;
    emptyIcon?: React.ReactNode;
    emptyAction?: React.ReactNode;
    onRowClick?: (item: T) => void;
}

export function Table<T>({
    columns,
    data,
    keyExtractor,
    isLoading,
    emptyMessage = 'Tidak ada data',
    emptyDescription,
    emptyIcon,
    emptyAction,
    onRowClick,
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
                        {[1, 2, 3, 4].map((i) => (
                            <tr key={i}>
                                {columns.map((col) => (
                                    <td key={col.key}>
                                        <Skeleton width={`${60 + ((i * col.key.length * 7) % 35)}%`} />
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
                <EmptyState title={emptyMessage} description={emptyDescription} icon={emptyIcon} action={emptyAction} />
            </div>
        );
    }

    return (
        <div className="table-container">
            <table className="table">
                <thead>
                    <tr>
                        {columns.map((col) => (
                            <th key={col.key} className={col.className}>
                                {col.header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {data.map((item, rowIndex) => (
                        <tr
                            key={keyExtractor(item)}
                            onClick={() => onRowClick?.(item)}
                            tabIndex={onRowClick ? 0 : undefined}
                            onKeyDown={
                                onRowClick
                                    ? (e) => {
                                          if (e.target !== e.currentTarget && (e.target as HTMLElement).closest('button, a, input, select, textarea')) return;
                                          if (e.key === 'Enter' || e.key === ' ') {
                                              e.preventDefault();
                                              onRowClick(item);
                                          }
                                      }
                                    : undefined
                            }
                            className={cn('table-row-enter', onRowClick && 'cursor-pointer')}
                            style={{ ['--i' as string]: Math.min(rowIndex, 14) } as React.CSSProperties}
                        >
                            {columns.map((col) => (
                                <td key={col.key} className={col.className}>
                                    {col.render ? col.render(item) : ((item as Record<string, unknown>)[col.key] as React.ReactNode)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/* ============================================
   Pagination — for Laravel paginator `links`
   ============================================ */
interface PaginationLinkItem {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginationProps {
    links: PaginationLinkItem[];
    from?: number | null;
    to?: number | null;
    total?: number;
    noun?: string;
    className?: string;
}

export const Pagination: React.FC<PaginationProps> = ({ links, from, to, total, noun = 'data', className }) => {
    if (!links || links.length <= 3) {
        return total ? (
            <p className={cn('pagination-summary', className)}>
                Menampilkan {total} {noun}
            </p>
        ) : null;
    }

    const clean = (label: string) => label.replace('&laquo;', '').replace('&raquo;', '').replace('Previous', '').replace('Next', '').trim();

    return (
        <div className={cn('pagination', className)}>
            {typeof total === 'number' && (
                <p className="pagination-summary">
                    Menampilkan {from ?? 0}–{to ?? 0} dari {total} {noun}
                </p>
            )}
            <nav className="pagination-links" aria-label="Pagination">
                {links.map((link, i) => {
                    const isPrev = i === 0;
                    const isNext = i === links.length - 1;
                    const content = isPrev ? <ChevronLeft size={16} /> : isNext ? <ChevronRight size={16} /> : clean(link.label);
                    const cls = cn('pagination-link', link.active && 'is-active', !link.url && 'is-disabled');
                    return link.url ? (
                        <Link key={i} href={link.url} preserveScroll preserveState className={cls} aria-current={link.active ? 'page' : undefined}>
                            {content}
                        </Link>
                    ) : (
                        <span key={i} className={cls} aria-disabled="true">
                            {content}
                        </span>
                    );
                })}
            </nav>
        </div>
    );
};

/* ============================================
   Tabs — with sliding indicator
   ============================================ */
interface Tab {
    id: string;
    label: React.ReactNode;
    content?: React.ReactNode;
    badge?: number;
    icon?: React.ReactNode;
}

interface TabsProps {
    tabs: Tab[];
    defaultTab?: string;
    value?: string;
    onChange?: (tabId: string) => void;
    className?: string;
    /** `line` = underline tabs (default), `pill` = compact segmented control */
    variant?: 'line' | 'pill';
}

export const Tabs: React.FC<TabsProps> = ({ tabs, defaultTab, value, onChange, className, variant = 'line' }) => {
    const [internal, setInternal] = React.useState(defaultTab || tabs[0]?.id);
    const active = value ?? internal;
    const listRef = React.useRef<HTMLDivElement>(null);
    const [indicator, setIndicator] = React.useState<{ left: number; width: number }>({ left: 0, width: 0 });

    const measure = React.useCallback(() => {
        const el = listRef.current?.querySelector<HTMLElement>(`[data-tab="${active}"]`);
        if (el) setIndicator({ left: el.offsetLeft, width: el.offsetWidth });
    }, [active]);

    React.useLayoutEffect(() => {
        measure();
        window.addEventListener('resize', measure);
        return () => window.removeEventListener('resize', measure);
    }, [measure, tabs.length]);

    const handleChange = (id: string) => {
        setInternal(id);
        onChange?.(id);
    };

    const activeContent = tabs.find((t) => t.id === active)?.content;

    return (
        <div className={className}>
            <div className={cn('tabs', variant === 'pill' && 'tabs-pill')} role="tablist" ref={listRef}>
                {tabs.map((tab) => (
                    <button
                        key={tab.id}
                        type="button"
                        role="tab"
                        aria-selected={active === tab.id}
                        data-tab={tab.id}
                        className={cn('tab', active === tab.id && 'active')}
                        onClick={() => handleChange(tab.id)}
                    >
                        {tab.icon}
                        {tab.label}
                        {tab.badge !== undefined && tab.badge > 0 && <span className="tab-badge">{tab.badge}</span>}
                    </button>
                ))}
                <span className="tab-indicator" style={{ transform: `translateX(${indicator.left}px)`, width: indicator.width }} />
            </div>
            {activeContent !== undefined && (
                <div key={active} className="anim-fade-up">
                    {activeContent}
                </div>
            )}
        </div>
    );
};

/* ============================================
   FilterChips — pill group for quick filters
   ============================================ */
interface FilterChipsProps {
    options: Array<{ value: string; label: string; count?: number; color?: string }>;
    value: string;
    onChange: (value: string) => void;
    className?: string;
}

export const FilterChips: React.FC<FilterChipsProps> = ({ options, value, onChange, className }) => (
    <div className={cn('chips', className)} role="group">
        {options.map((o) => (
            <button
                key={o.value}
                type="button"
                className={cn('chip', value === o.value && 'is-active')}
                onClick={() => onChange(o.value)}
                style={value === o.value && o.color ? { background: o.color, borderColor: o.color, color: '#fff' } : undefined}
            >
                {o.label}
                {typeof o.count === 'number' && <span className="chip-count">{o.count}</span>}
            </button>
        ))}
    </div>
);

/* ============================================
   Misc small pieces
   ============================================ */
export const IconTile: React.FC<{
    children: React.ReactNode;
    color?: 'primary' | 'success' | 'warning' | 'danger' | 'info';
    size?: number;
    className?: string;
}> = ({ children, color = 'primary', size = 44, className }) => (
    <div className={cn('icon-tile', `icon-tile-${color}`, className)} style={{ width: size, height: size }}>
        {children}
    </div>
);

/* ============================================
   Segmented — compact single-choice control with a sliding thumb
   ============================================ */
interface SegmentedProps<T extends string> {
    options: Array<{ value: T; label: React.ReactNode; icon?: React.ReactNode }>;
    value: T;
    onChange: (value: T) => void;
    className?: string;
    size?: 'sm' | 'md';
    fullWidth?: boolean;
}

export function Segmented<T extends string>({ options, value, onChange, className, size = 'md', fullWidth = true }: SegmentedProps<T>) {
    const ref = React.useRef<HTMLDivElement>(null);
    const [thumb, setThumb] = React.useState<{ left: number; width: number } | null>(null);

    const measure = React.useCallback(() => {
        const el = ref.current?.querySelector<HTMLElement>(`[data-value="${CSS.escape(String(value))}"]`);
        if (el) setThumb({ left: el.offsetLeft, width: el.offsetWidth });
    }, [value]);

    React.useLayoutEffect(() => {
        measure();
        window.addEventListener('resize', measure);
        return () => window.removeEventListener('resize', measure);
    }, [measure, options.length]);

    return (
        <div ref={ref} role="radiogroup" className={cn('segmented', `segmented-${size}`, fullWidth && 'is-full', className)}>
            {thumb && <span className="segmented-thumb" style={{ transform: `translateX(${thumb.left}px)`, width: thumb.width }} />}
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    role="radio"
                    aria-checked={o.value === value}
                    data-value={o.value}
                    className={cn('segmented-item', o.value === value && 'is-active')}
                    onClick={() => onChange(o.value)}
                >
                    {o.icon}
                    {o.label}
                </button>
            ))}
        </div>
    );
}
