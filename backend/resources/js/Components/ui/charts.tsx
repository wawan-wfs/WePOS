import React from 'react';
import { cn } from './cn';
import { formatCompact, formatNumber } from '@/lib/format';

/* ============================================
   Lightweight SVG/CSS charts (no external deps).
   All charts animate on mount and honour reduced-motion
   through the global CSS rule in motion.css.
   ============================================ */

function useElementWidth<T extends HTMLElement>() {
    const ref = React.useRef<T | null>(null);
    const [width, setWidth] = React.useState(0);

    React.useLayoutEffect(() => {
        const el = ref.current;
        if (!el) return;
        setWidth(el.clientWidth);
        if (typeof ResizeObserver === 'undefined') return;
        const ro = new ResizeObserver(([entry]) => setWidth(Math.round(entry.contentRect.width)));
        ro.observe(el);
        return () => ro.disconnect();
    }, []);

    return [ref, width] as const;
}

/** Round a max value up to a "nice" axis maximum (1, 2, 2.5, 5 × 10^n). */
function niceMax(value: number): number {
    if (value <= 0) return 1;
    const exp = Math.floor(Math.log10(value));
    const base = Math.pow(10, exp);
    const f = value / base;
    const nice = f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10;
    return nice * base;
}

function smoothPath(points: Array<[number, number]>): string {
    if (points.length === 0) return '';
    if (points.length === 1) return `M${points[0][0]},${points[0][1]}`;
    let d = `M${points[0][0]},${points[0][1]}`;
    for (let i = 1; i < points.length; i++) {
        const [x0, y0] = points[i - 1];
        const [x1, y1] = points[i];
        const mx = (x0 + x1) / 2;
        d += ` C${mx},${y0} ${mx},${y1} ${x1},${y1}`;
    }
    return d;
}

/* ---------- Sparkline ---------- */
interface SparklineProps {
    data: number[];
    width?: number;
    height?: number;
    color?: string;
    fill?: boolean;
    className?: string;
}

export const Sparkline: React.FC<SparklineProps> = ({ data, width = 120, height = 36, color = 'var(--color-primary-400)', fill = true, className }) => {
    const gradId = React.useId();
    const pathRef = React.useRef<SVGPathElement>(null);
    const [len, setLen] = React.useState(300);

    const values = data.length > 0 ? data : [0, 0];
    const max = Math.max(...values);
    const min = Math.min(...values);
    const range = max - min || 1;
    const pad = 3;
    const pts: Array<[number, number]> = values.map((v, i) => [
        pad + (i / Math.max(1, values.length - 1)) * (width - pad * 2),
        pad + (1 - (v - min) / range) * (height - pad * 2),
    ]);
    const line = smoothPath(pts);
    const area = `${line} L${pts[pts.length - 1][0]},${height} L${pts[0][0]},${height} Z`;

    React.useLayoutEffect(() => {
        if (pathRef.current) setLen(Math.ceil(pathRef.current.getTotalLength()) + 2);
    }, [line]);

    return (
        <svg className={cn('sparkline', className)} width={width} height={height} viewBox={`0 0 ${width} ${height}`} aria-hidden="true">
            <defs>
                <linearGradient id={gradId} x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stopColor={color} stopOpacity="0.35" />
                    <stop offset="100%" stopColor={color} stopOpacity="0" />
                </linearGradient>
            </defs>
            {fill && <path d={area} fill={`url(#${gradId})`} className="anim-fade-in" style={{ animationDelay: '300ms' }} />}
            <path key={line} ref={pathRef} d={line} fill="none" stroke={color} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="draw" style={{ ['--len' as string]: len }} />
        </svg>
    );
};

/* ---------- Area chart ---------- */
export interface ChartPoint {
    label: string;
    value: number;
    /** Secondary line in the tooltip (e.g. "12 transaksi") */
    sub?: string;
}

interface AreaChartProps {
    data: ChartPoint[];
    height?: number;
    color?: string;
    formatValue?: (n: number) => string;
    formatTick?: (n: number) => string;
    className?: string;
    emptyLabel?: string;
}

export const AreaChart: React.FC<AreaChartProps> = ({
    data,
    height = 240,
    color = 'var(--color-primary-500)',
    formatValue = (n) => formatNumber(n),
    formatTick = (n) => formatCompact(n),
    className,
    emptyLabel = 'Belum ada data',
}) => {
    const [wrapRef, width] = useElementWidth<HTMLDivElement>();
    const gradId = React.useId();
    const pathRef = React.useRef<SVGPathElement>(null);
    const [len, setLen] = React.useState(1200);
    const [hover, setHover] = React.useState<number | null>(null);

    const pad = { top: 14, right: 14, bottom: 30, left: 64 };
    const innerW = Math.max(10, width - pad.left - pad.right);
    const innerH = height - pad.top - pad.bottom;
    const max = niceMax(Math.max(0, ...data.map((d) => d.value)));
    const n = data.length;

    const pts: Array<[number, number]> = data.map((d, i) => [
        pad.left + (n === 1 ? innerW / 2 : (i / (n - 1)) * innerW),
        pad.top + (1 - d.value / max) * innerH,
    ]);
    const line = smoothPath(pts);
    const baseY = pad.top + innerH;
    const area = pts.length > 1 ? `${line} L${pts[pts.length - 1][0]},${baseY} L${pts[0][0]},${baseY} Z` : '';

    React.useLayoutEffect(() => {
        if (pathRef.current) setLen(Math.ceil(pathRef.current.getTotalLength()) + 2);
    }, [line, width]);

    const ticks = [0, 0.25, 0.5, 0.75, 1];
    const labelEvery = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(innerW / 64))));

    const pickByClientX = (svg: SVGSVGElement, clientX: number) => {
        if (n === 0) return;
        const rect = svg.getBoundingClientRect();
        const x = clientX - rect.left;
        const idx = n === 1 ? 0 : Math.round(((x - pad.left) / innerW) * (n - 1));
        setHover(Math.min(n - 1, Math.max(0, idx)));
    };

    const onMove = (e: React.MouseEvent<SVGSVGElement>) => pickByClientX(e.currentTarget, e.clientX);

    const onTouch = (e: React.TouchEvent<SVGSVGElement>) => {
        const touch = e.touches[0];
        if (touch) pickByClientX(e.currentTarget, touch.clientX);
    };

    const onKeyDown = (e: React.KeyboardEvent<SVGSVGElement>) => {
        if (n === 0) return;
        if (e.key === 'ArrowRight') {
            e.preventDefault();
            setHover((prev) => (prev === null ? 0 : Math.min(n - 1, prev + 1)));
        } else if (e.key === 'ArrowLeft') {
            e.preventDefault();
            setHover((prev) => (prev === null ? n - 1 : Math.max(0, prev - 1)));
        } else if (e.key === 'Escape') {
            setHover(null);
        }
    };

    const hoverPoint = hover !== null ? pts[hover] : null;
    const hoverData = hover !== null ? data[hover] : null;

    return (
        <div ref={wrapRef} className={cn('chart-wrap', className)} style={{ height }}>
            {n === 0 || width === 0 ? (
                <div className="chart-empty">{emptyLabel}</div>
            ) : (
                <>
                    <svg
                        width={width}
                        height={height}
                        tabIndex={0}
                        onMouseMove={onMove}
                        onMouseLeave={() => setHover(null)}
                        onTouchStart={onTouch}
                        onTouchMove={onTouch}
                        onKeyDown={onKeyDown}
                        onBlur={() => setHover(null)}
                        role="img"
                        aria-label="Grafik area. Gunakan tombol panah kiri dan kanan untuk menelusuri nilai."
                    >
                        <defs>
                            <linearGradient id={gradId} x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stopColor={color} stopOpacity="0.38" />
                                <stop offset="100%" stopColor={color} stopOpacity="0" />
                            </linearGradient>
                        </defs>

                        {ticks.map((t) => {
                            const y = pad.top + (1 - t) * innerH;
                            return (
                                <g key={t}>
                                    <line x1={pad.left} x2={pad.left + innerW} y1={y} y2={y} className="chart-grid" />
                                    <text x={pad.left - 8} y={y + 4} textAnchor="end" className="chart-tick">
                                        {formatTick(max * t)}
                                    </text>
                                </g>
                            );
                        })}

                        {data.map((d, i) =>
                            i % labelEvery === 0 || i === n - 1 ? (
                                <text key={i} x={pts[i][0]} y={height - 8} textAnchor="middle" className="chart-tick">
                                    {d.label}
                                </text>
                            ) : null
                        )}

                        {area && <path key={`a-${line}`} d={area} fill={`url(#${gradId})`} className="anim-fade-in" style={{ animationDelay: '350ms' }} />}
                        <path
                            key={`l-${line}`}
                            ref={pathRef}
                            d={line}
                            fill="none"
                            stroke={color}
                            strokeWidth="2.5"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            className="draw"
                            style={{ ['--len' as string]: len }}
                        />

                        {n <= 31 &&
                            pts.map(([x, y], i) => (
                                <circle key={i} cx={x} cy={y} r={hover === i ? 5 : 3} fill="var(--bg-secondary)" stroke={color} strokeWidth="2" className="anim-pop" style={{ animationDelay: `${300 + i * 25}ms` }} />
                            ))}

                        {hoverPoint && (
                            <line x1={hoverPoint[0]} x2={hoverPoint[0]} y1={pad.top} y2={baseY} className="chart-crosshair" />
                        )}
                    </svg>

                    {hoverPoint && hoverData && (
                        <div
                            className="chart-tooltip"
                            style={{
                                left: Math.min(width - 150, Math.max(0, hoverPoint[0] - 70)),
                                top: Math.max(0, hoverPoint[1] - 62),
                            }}
                        >
                            <span className="chart-tooltip-label">{hoverData.label}</span>
                            <strong>{formatValue(hoverData.value)}</strong>
                            {hoverData.sub && <span className="chart-tooltip-sub">{hoverData.sub}</span>}
                        </div>
                    )}
                </>
            )}
        </div>
    );
};

/* ---------- Bar chart ---------- */
export interface BarDatum {
    label: string;
    value: number;
    color?: string;
    sub?: string;
}

interface BarChartProps {
    data: BarDatum[];
    height?: number;
    color?: string;
    formatValue?: (n: number) => string;
    showValues?: boolean;
    className?: string;
    highlightMax?: boolean;
}

export const BarChart: React.FC<BarChartProps> = ({
    data,
    height = 220,
    color = 'var(--color-primary-500)',
    formatValue = (n) => formatNumber(n),
    showValues = false,
    className,
    highlightMax = false,
}) => {
    const max = Math.max(0, ...data.map((d) => d.value));
    const top = niceMax(max);
    const maxIdx = data.findIndex((d) => d.value === max && max > 0);

    return (
        <div className={cn('bar-chart', className)} style={{ height }}>
            <div className="bar-chart-grid" aria-hidden="true">
                {[1, 0.75, 0.5, 0.25, 0].map((t) => (
                    <div key={t} className="bar-chart-gridline">
                        <span>{formatCompact(top * t)}</span>
                    </div>
                ))}
            </div>
            <div className="bar-chart-bars">
                {data.map((d, i) => {
                    const pct = top > 0 ? (d.value / top) * 100 : 0;
                    const isMax = highlightMax && i === maxIdx;
                    const tip = `${d.label}: ${formatValue(d.value)}${d.sub ? ` • ${d.sub}` : ''}`;
                    return (
                        <div key={`${d.label}-${i}`} className="bar-chart-col">
                            <div className="bar-chart-track">
                                <div
                                    className={cn('bar-chart-bar', isMax && 'is-max')}
                                    tabIndex={0}
                                    role="img"
                                    aria-label={tip}
                                    style={{
                                        height: `${Math.max(pct, d.value > 0 ? 2 : 0)}%`,
                                        background: d.color ?? color,
                                        animationDelay: `${i * 35}ms`,
                                    }}
                                    data-tip={tip}
                                    data-edge={data.length > 4 ? (i < 2 ? 'left' : i >= data.length - 2 ? 'right' : undefined) : undefined}
                                >
                                    {showValues && d.value > 0 && <span className="bar-chart-value">{formatCompact(d.value)}</span>}
                                </div>
                            </div>
                            <span className="bar-chart-label">{d.label}</span>
                        </div>
                    );
                })}
            </div>
        </div>
    );
};

/* ---------- Donut chart ---------- */
export interface DonutDatum {
    label: string;
    value: number;
    color: string;
}

interface DonutChartProps {
    data: DonutDatum[];
    size?: number;
    thickness?: number;
    centerLabel?: React.ReactNode;
    centerSub?: React.ReactNode;
    className?: string;
}

export const DonutChart: React.FC<DonutChartProps> = ({ data, size = 180, thickness = 22, centerLabel, centerSub, className }) => {
    const [ready, setReady] = React.useState(false);
    const [active, setActive] = React.useState<number | null>(null);
    React.useEffect(() => {
        const id = requestAnimationFrame(() => setReady(true));
        return () => cancelAnimationFrame(id);
    }, []);

    const total = data.reduce((s, d) => s + d.value, 0);
    const r = (size - thickness) / 2;
    const c = 2 * Math.PI * r;
    let offset = 0;

    return (
        <div className={cn('donut', className)} style={{ width: size, height: size }}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} role="img" aria-label="Grafik donat">
                <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="var(--bg-tertiary)" strokeWidth={thickness} />
                {total > 0 &&
                    data.map((d, i) => {
                        const frac = d.value / total;
                        const segLen = Math.max(0, frac * c - (data.length > 1 ? 2 : 0));
                        const dashOffset = -offset;
                        offset += frac * c;
                        return (
                            <circle
                                key={`${d.label}-${i}`}
                                cx={size / 2}
                                cy={size / 2}
                                r={r}
                                fill="none"
                                stroke={d.color}
                                strokeWidth={active === i ? thickness + 4 : thickness}
                                strokeDasharray={ready ? `${segLen} ${c - segLen}` : `0 ${c}`}
                                strokeDashoffset={dashOffset}
                                transform={`rotate(-90 ${size / 2} ${size / 2})`}
                                style={{ transition: `stroke-dasharray 900ms var(--ease-out-expo) ${i * 120}ms, stroke-width 160ms ease`, cursor: 'pointer' }}
                                tabIndex={0}
                                role="button"
                                aria-label={`${d.label}: ${total > 0 ? Math.round((d.value / total) * 100) : 0}%`}
                                onClick={() => setActive((prev) => (prev === i ? null : i))}
                                onFocus={() => setActive(i)}
                                onBlur={() => setActive((prev) => (prev === i ? null : prev))}
                                onMouseEnter={() => setActive(i)}
                                onMouseLeave={() => setActive(null)}
                            />
                        );
                    })}
            </svg>
            <div className="donut-center">
                {active !== null && data[active] ? (
                    <>
                        <strong>{total > 0 ? Math.round((data[active].value / total) * 100) : 0}%</strong>
                        <span>{data[active].label}</span>
                    </>
                ) : (
                    <>
                        {centerLabel && <strong>{centerLabel}</strong>}
                        {centerSub && <span>{centerSub}</span>}
                    </>
                )}
            </div>
        </div>
    );
};

/* ---------- Horizontal bar row (leaderboards) ---------- */
interface BarRowProps {
    label: React.ReactNode;
    value: number;
    max: number;
    right?: React.ReactNode;
    color?: string;
    sub?: React.ReactNode;
    index?: number;
}

export const BarRow: React.FC<BarRowProps> = ({ label, value, max, right, color = 'var(--color-primary-500)', sub, index = 0 }) => {
    const [w, setW] = React.useState(0);
    const pct = max > 0 ? Math.min(100, (value / max) * 100) : 0;
    React.useEffect(() => {
        const id = window.setTimeout(() => setW(pct), 60 + index * 70);
        return () => window.clearTimeout(id);
    }, [pct, index]);

    return (
        <div className="bar-row">
            <div className="bar-row-head">
                <span className="bar-row-label">{label}</span>
                {right && <span className="bar-row-right">{right}</span>}
            </div>
            <div className="bar-row-track">
                <div className="bar-row-fill" style={{ width: `${w}%`, background: color }} />
            </div>
            {sub && <div className="bar-row-sub">{sub}</div>}
        </div>
    );
};
