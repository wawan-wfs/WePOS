import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ChefHat, Check, BellRing, Utensils, ShoppingBag, Bike, ArrowLeft, Maximize2, Minimize2, Volume2, VolumeX, Moon, Sun, RefreshCw, Flame, MessageSquare, CircleDollarSign, Hourglass } from 'lucide-react';
import { Button, FilterChips, Progress, Tooltip, cn } from '@/Components/ui';
import { useNow, usePrefersReducedMotion } from '@/hooks/useMotion';
import { useTheme } from '@/hooks/useTheme';
import { useLocalStorage } from '@/hooks/useUtility';
import { orderTypeLabel } from '@/lib/format';

interface KitchenItem {
    id: number;
    name: string;
    quantity: number;
    notes?: string | null;
    kitchen_status: 'pending' | 'preparing' | 'done';
    kitchen_station?: 'kitchen' | 'bar' | 'pastry' | 'all';
    modifiers?: Array<{ id: number; name: string }>;
}

interface KitchenOrder {
    id: number;
    order_number: string;
    order_type: 'dine_in' | 'takeaway' | 'delivery';
    table_number?: string | null;
    customer_name?: string | null;
    status: 'pending' | 'processing';
    payment_status: string;
    notes?: string | null;
    items: KitchenItem[];
    created_at: string;
}

interface ReadyOrder {
    id: number;
    order_number: string;
    order_type: string;
    table_number?: string | null;
    customer_name?: string | null;
    payment_status: string;
}

interface KitchenProps {
    orders: KitchenOrder[];
    readyOrders: ReadyOrder[];
    slaMinutes?: number;
}

const REFRESH_SECONDS = 15;
const typeIcon = { dine_in: <Utensils size={14} />, takeaway: <ShoppingBag size={14} />, delivery: <Bike size={14} /> } as const;
const stationLabel: Record<string, string> = { kitchen: 'Dapur', bar: 'Bar', pastry: 'Pastry', all: 'Semua' };

function chime() {
    try {
        const Ctx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
        const ctx = new Ctx();
        [880, 1175].forEach((f, i) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.frequency.value = f;
            osc.type = 'triangle';
            const t = ctx.currentTime + i * 0.16;
            gain.gain.setValueAtTime(0.0001, t);
            gain.gain.exponentialRampToValueAtTime(0.12, t + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.35);
            osc.connect(gain).connect(ctx.destination);
            osc.start(t);
            osc.stop(t + 0.4);
        });
        setTimeout(() => ctx.close(), 900);
    } catch {
        /* no audio */
    }
}

function elapsed(createdAt: string, now: Date) {
    const sec = Math.max(0, Math.floor((now.getTime() - new Date(createdAt).getTime()) / 1000));
    const m = Math.floor(sec / 60);
    return { sec, label: `${String(m).padStart(2, '0')}:${String(sec % 60).padStart(2, '0')}`, minutes: m };
}

const getUrgency = (minutes: number, slaMinutes: number) =>
    minutes >= slaMinutes ? 'late' : minutes >= Math.max(1, Math.ceil(slaMinutes * 0.55)) ? 'warn' : 'ok';

export default function KitchenIndex({ orders, readyOrders, slaMinutes = 15 }: KitchenProps) {
    const now = useNow(1000);
    const reduced = usePrefersReducedMotion();
    const { toggleTheme, isDark } = useTheme();
    const [sound, setSound] = useLocalStorage<boolean>('wepos-kds-sound', true);
    const [filter, setFilter] = useState('all');
    const [station, setStation] = useState<'all' | 'kitchen' | 'bar' | 'pastry'>('all');
    const [fullscreen, setFullscreen] = useState(false);
    const [countdown, setCountdown] = useState(REFRESH_SECONDS);
    const [busy, setBusy] = useState<number | null>(null);
    const seen = useRef<Set<number> | null>(null);
    const overdueSeen = useRef<Set<number>>(new Set());
    const [fresh, setFresh] = useState<Set<number>>(new Set());

    // Auto-refresh with a visible countdown; also refresh when the tab becomes visible again
    useEffect(() => {
        const id = window.setInterval(() => {
            setCountdown((c) => {
                if (c <= 1) {
                    router.reload({ only: ['orders', 'readyOrders'] });
                    return REFRESH_SECONDS;
                }
                return c - 1;
            });
        }, 1000);
        const onVisible = () => {
            if (document.visibilityState === 'visible') router.reload({ only: ['orders', 'readyOrders'] });
        };
        document.addEventListener('visibilitychange', onVisible);
        return () => {
            window.clearInterval(id);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, []);

    // Detect new orders → highlight + chime
    useEffect(() => {
        const ids = new Set(orders.map((o) => o.id));
        if (seen.current) {
            const added = orders.filter((o) => !seen.current!.has(o.id)).map((o) => o.id);
            if (added.length) {
                setFresh(new Set(added));
                if (sound) chime();
                window.setTimeout(() => setFresh(new Set()), 4000);
            }
        }
        seen.current = ids;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [orders]);

    useEffect(() => {
        const onChange = () => setFullscreen(!!document.fullscreenElement);
        document.addEventListener('fullscreenchange', onChange);
        return () => document.removeEventListener('fullscreenchange', onChange);
    }, []);

    const toggleFullscreen = () => {
        if (document.fullscreenElement) document.exitFullscreen();
        else document.documentElement.requestFullscreen?.();
    };

    const post = (url: string, data: Record<string, string> = {}, id?: number) => {
        setBusy(id ?? null);
        router.post(url, data, {
            preserveScroll: true,
            only: ['orders', 'readyOrders', 'flash'],
            onFinish: () => {
                setBusy(null);
                setCountdown(REFRESH_SECONDS);
            },
        });
    };

    const visible = useMemo(() => {
        return orders
            .filter((o) => filter === 'all' || o.order_type === filter)
            .map((o) => {
                if (station === 'all') return o;
                const items = o.items.filter((it) => (it.kitchen_station ?? 'kitchen') === station || it.kitchen_station === 'all');
                return { ...o, items };
            })
            .filter((o) => o.items.length > 0);
    }, [orders, filter, station]);

    const lateCount = orders.filter((o) => elapsed(o.created_at, now).minutes >= slaMinutes).length;

    // Alert chime when a ticket newly breaches SLA
    useEffect(() => {
        const newlyLate = orders.filter(
            (o) => elapsed(o.created_at, now).minutes >= slaMinutes && !overdueSeen.current.has(o.id)
        );
        if (newlyLate.length > 0) {
            newlyLate.forEach((o) => overdueSeen.current.add(o.id));
            if (sound) chime();
        }
    }, [orders, now, slaMinutes, sound]);

    const pending = orders.filter((o) => o.status === 'pending').length;
    const cooking = orders.filter((o) => o.status === 'processing').length;
    const avgWait = orders.length ? Math.round(orders.reduce((s, o) => s + elapsed(o.created_at, now).minutes, 0) / orders.length) : 0;

    return (
        <div className="kds">
            <Head title="Dapur" />

            <header className="kds-header">
                <div className="kds-title">
                    <Tooltip content="Kembali ke dashboard" side="bottom">
                        <Link href="/dashboard" className="icon-btn" aria-label="Kembali">
                            <ArrowLeft size={20} />
                        </Link>
                    </Tooltip>
                    <div className="kds-logo">
                        <ChefHat size={26} />
                    </div>
                    <div>
                        <h1>Kitchen Display</h1>
                        <p>
                            {orders.length} order aktif · {now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' })}
                        </p>
                    </div>
                </div>

                <div className="kds-stats">
                    <div className="kds-stat is-wait">
                        <strong>{pending}</strong>
                        <span>Menunggu</span>
                    </div>
                    <div className="kds-stat is-cook">
                        <strong>{cooking}</strong>
                        <span>Dimasak</span>
                    </div>
                    <div className="kds-stat is-ready">
                        <strong>{readyOrders.length}</strong>
                        <span>Siap</span>
                    </div>
                    <div className="kds-stat">
                        <strong>{avgWait}m</strong>
                        <span>Rata-rata</span>
                    </div>
                    {lateCount > 0 && (
                        <div className="kds-stat is-late" title={`Target SLA ${slaMinutes} menit`}>
                            <strong>{lateCount}</strong>
                            <span>Lewat SLA</span>
                        </div>
                    )}
                </div>

                <div className="kds-tools">
                    <button type="button" className="kds-refresh" onClick={() => { router.reload({ only: ['orders', 'readyOrders'] }); setCountdown(REFRESH_SECONDS); }} aria-label="Segarkan sekarang">
                        <svg viewBox="0 0 36 36" width="34" height="34" aria-hidden="true">
                            <circle cx="18" cy="18" r="15" fill="none" stroke="var(--border-secondary)" strokeWidth="3" />
                            <circle cx="18" cy="18" r="15" fill="none" stroke="var(--color-primary-400)" strokeWidth="3" strokeLinecap="round" strokeDasharray={94.2} strokeDashoffset={94.2 * (1 - countdown / REFRESH_SECONDS)} transform="rotate(-90 18 18)" style={{ transition: reduced ? undefined : 'stroke-dashoffset 1s linear' }} />
                        </svg>
                        <RefreshCw size={13} />
                    </button>
                    <Tooltip content={sound ? 'Suara aktif' : 'Suara mati'} side="bottom">
                        <button type="button" className="icon-btn" onClick={() => setSound((s) => !s)} aria-label="Ubah suara">
                            {sound ? <Volume2 size={20} /> : <VolumeX size={20} />}
                        </button>
                    </Tooltip>
                    <Tooltip content={isDark ? 'Mode terang' : 'Mode gelap'} side="bottom">
                        <button type="button" className="icon-btn theme-toggle" onClick={toggleTheme} aria-label="Ganti tema">
                            {isDark ? <Sun size={20} /> : <Moon size={20} />}
                        </button>
                    </Tooltip>
                    <Tooltip content="Layar penuh" side="bottom">
                        <button type="button" className="icon-btn" onClick={toggleFullscreen} aria-label="Layar penuh">
                            {fullscreen ? <Minimize2 size={20} /> : <Maximize2 size={20} />}
                        </button>
                    </Tooltip>
                </div>
            </header>

            <div className="kds-body">
                <section className="kds-queue">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <FilterChips
                            className="kds-filter"
                            value={filter}
                            onChange={setFilter}
                            options={[
                                { value: 'all', label: 'Semua', count: orders.length },
                                { value: 'dine_in', label: 'Dine In', count: orders.filter((o) => o.order_type === 'dine_in').length },
                                { value: 'takeaway', label: 'Take Away', count: orders.filter((o) => o.order_type === 'takeaway').length },
                                { value: 'delivery', label: 'Delivery', count: orders.filter((o) => o.order_type === 'delivery').length },
                            ]}
                        />
                        <FilterChips
                            className="kds-filter"
                            value={station}
                            onChange={(v) => setStation(v as 'all' | 'kitchen' | 'bar' | 'pastry')}
                            options={[
                                { value: 'all', label: 'Semua stasiun' },
                                { value: 'kitchen', label: 'Dapur' },
                                { value: 'bar', label: 'Bar' },
                                { value: 'pastry', label: 'Pastry' },
                            ]}
                        />
                    </div>

                    {visible.length === 0 ? (
                        <div className="kds-empty">
                            <div className="kds-empty-icon">
                                <ChefHat size={48} />
                            </div>
                            <h2>Belum ada pesanan masuk</h2>
                            <p>Order baru akan muncul di sini otomatis.</p>
                        </div>
                    ) : (
                        <div className="kds-grid">
                            {visible.map((order, i) => {
                                const t = elapsed(order.created_at, now);
                                const level = getUrgency(t.minutes, slaMinutes);
                                const done = order.items.filter((it) => it.kitchen_status === 'done').length;
                                const isNew = fresh.has(order.id);
                                return (
                                    <article
                                        key={order.id}
                                        className={cn('kds-card', `is-${order.status}`, `is-${level}`, isNew && 'is-new')}
                                        style={{ ['--i' as string]: i } as React.CSSProperties}
                                    >
                                        <header className="kds-card-head">
                                            <div>
                                                <div className="kds-order-no">
                                                    #{order.order_number.split('-').slice(-1)[0]}
                                                    {order.table_number && <span className="kds-table">{order.table_number}</span>}
                                                </div>
                                                <div className="kds-type">
                                                    {typeIcon[order.order_type]} {orderTypeLabel[order.order_type]}
                                                    {order.customer_name && <> · {order.customer_name}</>}
                                                </div>
                                            </div>
                                            <div className={cn('kds-timer', `is-${level}`)}>
                                                {level === 'late' && <Flame size={14} />}
                                                {t.label}
                                            </div>
                                        </header>

                                        {order.payment_status !== 'paid' && (
                                            <div className="kds-unpaid">
                                                <CircleDollarSign size={14} /> Belum dibayar
                                            </div>
                                        )}

                                        <Progress value={done} max={Math.max(order.items.length, 1)} variant={done === order.items.length ? 'success' : 'primary'} className="kds-progress" />

                                        <ul className="kds-items">
                                            {order.items.map((item) => (
                                                <li key={item.id}>
                                                    <button
                                                        type="button"
                                                        className={cn('kds-item', item.kitchen_status === 'done' && 'is-done')}
                                                        onClick={() => post(`/kitchen/${order.id}/items/${item.id}/done`)}
                                                        aria-pressed={item.kitchen_status === 'done'}
                                                    >
                                                        <span className="kds-qty">{item.quantity}</span>
                                                        <span className="kds-item-main">
                                                            <strong>
                                                                {item.name}
                                                                {station === 'all' && item.kitchen_station && item.kitchen_station !== 'kitchen' && (
                                                                    <small className="ml-1.5 px-1.5 py-0.5 rounded bg-black/10 dark:bg-white/10">{stationLabel[item.kitchen_station] ?? item.kitchen_station}</small>
                                                                )}
                                                            </strong>
                                                            {item.modifiers && item.modifiers.length > 0 && (
                                                                <small>{item.modifiers.map((m) => m.name.split(': ')[1] ?? m.name).join(' • ')}</small>
                                                            )}
                                                            {item.notes && (
                                                                <em>
                                                                    <MessageSquare size={11} /> {item.notes}
                                                                </em>
                                                            )}
                                                        </span>
                                                        <span className="kds-check">
                                                            <Check size={16} strokeWidth={3} />
                                                        </span>
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>

                                        {order.notes && (
                                            <p className="kds-note">
                                                <MessageSquare size={13} /> {order.notes}
                                            </p>
                                        )}

                                        <footer className="kds-card-foot">
                                            {order.status === 'pending' ? (
                                                <Button className="w-full" size="lg" isLoading={busy === order.id} onClick={() => post(`/kitchen/${order.id}/status`, { status: 'processing' }, order.id)} leftIcon={<ChefHat size={18} />}>
                                                    Mulai masak
                                                </Button>
                                            ) : (
                                                <Button variant="success" className="w-full" size="lg" isLoading={busy === order.id} onClick={() => post(`/kitchen/${order.id}/status`, { status: 'ready' }, order.id)} leftIcon={<BellRing size={18} />}>
                                                    Siap diantar
                                                </Button>
                                            )}
                                        </footer>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>

                <aside className="kds-ready">
                    <h2>
                        <BellRing size={20} /> Siap diantar
                        <span>{readyOrders.length}</span>
                    </h2>
                    {readyOrders.length === 0 ? (
                        <p className="kds-ready-empty">
                            <Hourglass size={22} />
                            Belum ada order siap
                        </p>
                    ) : (
                        <ul>
                            {readyOrders.map((o, i) => (
                                <li key={o.id} style={{ ['--i' as string]: i } as React.CSSProperties}>
                                    <div>
                                        <strong>#{o.order_number.split('-').slice(-1)[0]}</strong>
                                        <small>
                                            {o.table_number ?? orderTypeLabel[o.order_type] ?? o.order_type}
                                            {o.customer_name ? ` · ${o.customer_name}` : ''}
                                        </small>
                                        {o.payment_status !== 'paid' && <em>belum dibayar</em>}
                                    </div>
                                    <button
                                        type="button"
                                        disabled={o.payment_status !== 'paid' || busy === o.id}
                                        title={o.payment_status !== 'paid' ? 'Order belum dibayar' : 'Tandai sudah diantar'}
                                        onClick={() => post(`/kitchen/${o.id}/status`, { status: 'completed' }, o.id)}
                                    >
                                        <Check size={18} /> Diantar
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </aside>
            </div>
        </div>
    );
}
