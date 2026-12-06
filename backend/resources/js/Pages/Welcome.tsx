import React, { useMemo, useRef, useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { useTheme } from '@/hooks/useTheme';
import {
    ArrowRight,
    Boxes,
    CheckCircle2,
    ChefHat,
    KeyRound,
    Layers,
    MonitorSmartphone,
    Moon,
    Printer,
    QrCode,
    ScanFace,
    ShieldCheck,
    ShoppingBag,
    Smartphone,
    Store,
    Sun,
    WifiOff,
} from 'lucide-react';

interface WelcomeProps {
    auth?: { user?: { name: string } | null };
    canRegister?: boolean;
}

type ChannelMode = 'dine_in' | 'gofood';
type FeatureTabKey = 'pos' | 'kiosk' | 'kitchen' | 'inventory';

interface DemoProduct {
    id: number;
    name: string;
    category: string;
    basePrice: number;
    image: string;
}

const DEMO_PRODUCTS: DemoProduct[] = [
    {
        id: 1,
        name: 'Nasi Goreng Special',
        category: 'Makanan',
        basePrice: 28000,
        image: '/storage/products/nasi-goreng-special.jpg',
    },
    {
        id: 2,
        name: 'Ayam Geprek Sambal',
        category: 'Makanan',
        basePrice: 25000,
        image: '/storage/products/ayam-geprek.jpg',
    },
    {
        id: 3,
        name: 'Kopi Susu Aren',
        category: 'Minuman',
        basePrice: 18000,
        image: '/storage/products/kopi-susu.jpg',
    },
    {
        id: 4,
        name: 'Es Teh Manis',
        category: 'Minuman',
        basePrice: 6000,
        image: '/storage/products/es-teh-manis.jpg',
    },
];

const FEATURE_TABS: Record<
    FeatureTabKey,
    {
        label: string;
        title: string;
        description: string;
        points: string[];
        specs: { label: string; value: string; note: string }[];
    }
> = {
    pos: {
        label: 'Kasir & Delivery',
        title: 'POS Multichannel + Markup Delivery Otomatis',
        description:
            'Hitung harga Dine In, Takeaway, GoFood, GrabFood, dan ShopeeFood dari satu katalog terpusat tanpa input menu ganda.',
        points: [
            'Split payment tunai, kartu, transfer bank, dan QRIS dalam satu nota.',
            'Modifier, varian ukuran, voucher promo, serta poin loyalitas terintegrasi.',
            'Simpan nota terbuka per meja, pindah meja, atau cetak ulang struk kapan saja.',
        ],
        specs: [
            { label: 'Channel Delivery', value: '+20% Auto', note: 'Komisi & selisih harga bersih' },
            { label: 'Checkout Safety', value: 'Idempoten', note: 'Anti double-charge saat koneksi putus' },
            { label: 'Pembayaran', value: 'Split Pay', note: 'Kombinasi Cash + QRIS + Kartu' },
            { label: 'Manajemen Kas', value: 'Blind Shift', note: 'Rekonsiliasi laci aman & teraudit' },
        ],
    },
    kiosk: {
        label: 'Kiosk Wajah & PIN',
        title: 'Presensi Karyawan Face Recognition + PIN 6 Digit',
        description:
            'Tablet kasir maupun HP staf dapat langsung dipakai untuk clock-in/clock-out biometrik wajah, foto selfie audit, maupun keypad PIN.',
        points: [
            'Pendaftaran template wajah staf langsung dari kamera Web Kiosk atau manager.',
            'Log foto kehadiran + skor kemiripan tercatat aman per shift & outlet.',
            'Terhubung langsung ke laporan durasi kerja serta kalkulasi komisi penjualan.',
        ],
        specs: [
            { label: 'Mode Wajah', value: 'Webcam Live', note: 'Pencocokan deskriptor & selfie audit' },
            { label: 'Cadangan Offline', value: 'PIN 6 Digit', note: 'Keypad sentuh di Kiosk & Android' },
            { label: 'Komisi Otomatis', value: 'Per Kasir', note: 'Hitung persentase omzet lunas' },
            { label: 'Sinkron Mobile', value: 'Real-time', note: 'API /employees & /attendance/face' },
        ],
    },
    kitchen: {
        label: 'Dapur KDS & QRIS',
        title: 'Antrean Dapur Real-Time & QRIS Dinamis',
        description:
            'Pesanan dari kasir, QR meja Self-Order, dan aplikasi mobile langsung masuk ke layar dapur KDS lengkap dengan SLA timer.',
        points: [
            'Status memasak bertahap: Menunggu, Diproses, Siap Saji hingga Selesai.',
            'QRIS Dinamis dengan verifikasi status & webhook otomatis terkonfirmasi.',
            'Layar QR pelanggan mendukung mode gelap & terang dengan deteksi meja.',
        ],
        specs: [
            { label: 'Self-Order', value: 'QR Meja', note: 'Pelanggan pesan langsung tanpa antre' },
            { label: 'KDS Dapur', value: 'Live Status', note: 'Filter stasiun & prioritas pesanan' },
            { label: 'QRIS Dinamis', value: 'Otomatis', note: 'Polling & webhook Midtrans/provider' },
            { label: 'Cetak Struk', value: 'ESC/POS', note: 'Web print & Bluetooth thermal mobile' },
        ],
    },
    inventory: {
        label: 'Inventori & Multi-Cabang',
        title: 'Resep Bahan Baku (BOM), Opname & Laporan Cabang',
        description:
            'Pantau stok produk jadi maupun gramasi bahan baku dapur, kelola Purchase Order supplier, hingga transfer stok antar outlet.',
        points: [
            'Potongan resep otomatis setiap porsi terjual serta catatan bahan terbuang (waste).',
            'Stock opname berkala, PO supplier, dan penerimaan barang tervalidasi.',
            'Laporan laba rugi konsolidasi seluruh cabang dalam satu panel pemilik.',
        ],
        specs: [
            { label: 'Bahan Baku', value: 'Resep BOM', note: 'Akurasi HPP & margin kotor' },
            { label: 'Multi-Outlet', value: 'Isolasi Data', note: 'Transfer stok antar cabang aman' },
            { label: 'Ekspor Data', value: 'CSV / JSON', note: 'Audit transaksi, pajak & pengeluaran' },
            { label: 'Hak Akses', value: 'RBAC Granular', note: 'Owner, Manager, Cashier, Inventory' },
        ],
    },
};

function formatRp(value: number): string {
    return `Rp ${value.toLocaleString('id-ID')}`;
}

export default function Welcome({ auth }: WelcomeProps) {
    const { isDark, toggleTheme } = useTheme();
    const rigRef = useRef<HTMLDivElement | null>(null);
    const [tilt, setTilt] = useState({ rx: 4, ry: -7 });
    const [channel, setChannel] = useState<ChannelMode>('dine_in');
    const [activeFeature, setActiveFeature] = useState<FeatureTabKey>('pos');
    const [cartQty, setCartQty] = useState<Record<number, number>>({
        1: 2,
        3: 1,
    });

    const markupMultiplier = channel === 'gofood' ? 1.2 : 1;

    const cartLines = useMemo(() => {
        return DEMO_PRODUCTS.filter((item) => (cartQty[item.id] ?? 0) > 0).map((item) => {
            const qty = cartQty[item.id] ?? 0;
            const unitPrice = Math.round(item.basePrice * markupMultiplier);
            return {
                ...item,
                qty,
                unitPrice,
                lineTotal: unitPrice * qty,
            };
        });
    }, [cartQty, markupMultiplier]);

    const cartSubtotal = useMemo(
        () => cartLines.reduce((sum, line) => sum + line.lineTotal, 0),
        [cartLines]
    );

    const handleStageMove = (event: React.MouseEvent<HTMLDivElement>) => {
        const rect = event.currentTarget.getBoundingClientRect();
        const px = (event.clientX - rect.left) / rect.width - 0.5;
        const py = (event.clientY - rect.top) / rect.height - 0.5;
        setTilt({
            rx: Number((-py * 10).toFixed(2)),
            ry: Number((px * 12).toFixed(2)),
        });
    };

    const handleStageLeave = () => {
        setTilt({ rx: 4, ry: -7 });
    };

    const addDemoItem = (id: number) => {
        setCartQty((prev) => ({
            ...prev,
            [id]: ((prev[id] ?? 0) % 4) + 1,
        }));
    };

    const currentTab = FEATURE_TABS[activeFeature];
    const primaryCtaHref = auth?.user ? '/dashboard' : '/login';
    const primaryCtaLabel = auth?.user ? 'Buka Dashboard' : 'Masuk ke Kasir';

    return (
        <div className="wl-root">
            <Head title="WePOS — Sistem Kasir, Kiosk Presensi & Operasional Resto Terpadu" />

            {/* Sticky Navbar */}
            <header className="wl-nav">
                <div className="wl-container wl-nav-inner">
                    <Link href="/" className="wl-brand">
                        <span className="wl-brand-mark">
                            <Store size={19} />
                        </span>
                        <span>WePOS</span>
                    </Link>

                    <nav className="wl-nav-links" aria-label="Navigasi utama">
                        <a href="#fitur" className="wl-nav-link">
                            Fitur Inti
                        </a>
                        <a href="#ekosistem" className="wl-nav-link">
                            Ekosistem 3D
                        </a>
                        <a href="#keamanan" className="wl-nav-link">
                            Keamanan & RBAC
                        </a>
                    </nav>

                    <div className="wl-nav-actions">
                        <button
                            type="button"
                            onClick={toggleTheme}
                            className="wl-btn-icon"
                            aria-label={isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap'}
                            title={isDark ? 'Mode Terang' : 'Mode Gelap'}
                        >
                            {isDark ? <Sun size={17} /> : <Moon size={17} />}
                        </button>
                        <Link href={primaryCtaHref} className="wl-btn-primary">
                            {primaryCtaLabel}
                            <ArrowRight size={16} />
                        </Link>
                    </div>
                </div>
            </header>

            {/* Hero + Interactive 3D Terminal Stage */}
            <section className="wl-hero">
                <div className="wl-container wl-hero-grid">
                    <div>
                        <div className="wl-hero-badge">
                            <ScanFace size={14} />
                            <span>POS Kasir + Kiosk Face Recognition + Flutter Mobile</span>
                        </div>

                        <h1 className="wl-hero-title">
                            Kendali penuh kasir, dapur, inventori & presensi staf dalam satu platform.
                        </h1>

                        <p className="wl-hero-sub">
                            Dirancang untuk operasional restoran, kafe, dan ritel multi-cabang. Layani Dine In hingga
                            GoFood, verifikasi kehadiran staf lewat wajah & PIN 6 digit, dan sinkronkan aplikasi Android
                            bahkan saat jaringan sedang offline.
                        </p>

                        <div className="wl-hero-ctas">
                            <Link href={primaryCtaHref} className="wl-btn-primary">
                                {primaryCtaLabel}
                                <ArrowRight size={16} />
                            </Link>
                            <a href="#fitur" className="wl-btn-secondary">
                                Jelajahi Modul
                            </a>
                        </div>

                        <div className="wl-hero-metrics">
                            <div>
                                <div className="wl-metric-val">Dine In ↔ +20%</div>
                                <div className="wl-metric-label">Harga delivery otomatis</div>
                            </div>
                            <div>
                                <div className="wl-metric-val">Wajah & PIN</div>
                                <div className="wl-metric-label">Kiosk Web & Mobile</div>
                            </div>
                            <div>
                                <div className="wl-metric-val">Offline Outbox</div>
                                <div className="wl-metric-label">Antrean kasir tahan putus</div>
                            </div>
                        </div>
                    </div>

                    {/* Interactive 3D Perspective Stage */}
                    <div
                        className="wl-stage"
                        onMouseMove={handleStageMove}
                        onMouseLeave={handleStageLeave}
                    >
                        <div
                            ref={rigRef}
                            className="wl-rig"
                            style={
                                {
                                    '--rx': `${tilt.rx}deg`,
                                    '--ry': `${tilt.ry}deg`,
                                } as React.CSSProperties
                            }
                        >
                            {/* Floating QRIS Card */}
                            <div className="wl-float wl-float-qris">
                                <div className="wl-float-icon">
                                    <QrCode size={18} />
                                </div>
                                <div>
                                    <div style={{ fontSize: '0.76rem', fontWeight: 700 }}>QRIS Dinamis</div>
                                    <div style={{ fontSize: '0.68rem', color: 'var(--wl-ink-muted)' }}>
                                        Terverifikasi otomatis
                                    </div>
                                </div>
                            </div>

                            {/* Floating Face Recognition Kiosk Card */}
                            <div className="wl-float wl-float-kiosk">
                                <div className="wl-float-icon is-amber">
                                    <ScanFace size={18} />
                                </div>
                                <div>
                                    <div style={{ fontSize: '0.76rem', fontWeight: 700 }}>Kiosk Wajah + PIN</div>
                                    <div style={{ fontSize: '0.68rem', color: 'var(--wl-ink-muted)' }}>
                                        Selfie audit & kecocokan 98%
                                    </div>
                                </div>
                            </div>

                            {/* Floating KDS Kitchen Card */}
                            <div className="wl-float wl-float-kds">
                                <div className="wl-float-icon">
                                    <ChefHat size={18} />
                                </div>
                                <div>
                                    <div style={{ fontSize: '0.76rem', fontWeight: 700 }}>Dapur KDS #108</div>
                                    <div style={{ fontSize: '0.68rem', color: 'var(--wl-ink-muted)' }}>
                                        2 item sedang dimasak
                                    </div>
                                </div>
                            </div>

                            {/* Main Elevated POS Screen */}
                            <div className="wl-terminal">
                                <div className="wl-terminal-bar">
                                    <div>
                                        <div style={{ fontSize: '0.82rem', fontWeight: 700 }}>
                                            Simulasi Kasir Interaktif
                                        </div>
                                        <div style={{ fontSize: '0.7rem', color: 'var(--wl-ink-muted)' }}>
                                            Klik menu untuk ubah qty atau ganti channel harga
                                        </div>
                                    </div>

                                    <div className="wl-channel-toggle" role="group" aria-label="Pilih channel harga">
                                        <button
                                            type="button"
                                            onClick={() => setChannel('dine_in')}
                                            className={`wl-channel-btn ${channel === 'dine_in' ? 'is-active' : ''}`}
                                        >
                                            Dine In
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setChannel('gofood')}
                                            className={`wl-channel-btn ${channel === 'gofood' ? 'is-active' : ''}`}
                                        >
                                            GoFood (+20%)
                                        </button>
                                    </div>
                                </div>

                                <div className="wl-terminal-body">
                                    <div className="wl-menu-grid">
                                        {DEMO_PRODUCTS.map((item) => {
                                            const price = Math.round(item.basePrice * markupMultiplier);
                                            return (
                                                <button
                                                    key={item.id}
                                                    type="button"
                                                    onClick={() => addDemoItem(item.id)}
                                                    className="wl-menu-item"
                                                >
                                                    <img
                                                        src={item.image}
                                                        alt={item.name}
                                                        className="wl-menu-thumb"
                                                    />
                                                    <div className="wl-menu-meta">
                                                        <div className="wl-menu-name">{item.name}</div>
                                                        <div className="wl-menu-price">{formatRp(price)}</div>
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>

                                    <div className="wl-cart-box">
                                        <div>
                                            <div
                                                style={{
                                                    display: 'flex',
                                                    alignItems: 'center',
                                                    justifyContent: 'space-between',
                                                    fontSize: '0.76rem',
                                                    fontWeight: 700,
                                                    marginBottom: '0.5rem',
                                                }}
                                            >
                                                <span>Pesanan Aktif</span>
                                                <span style={{ color: 'var(--wl-amber)' }}>
                                                    {channel === 'gofood' ? 'GoFood +20%' : 'Meja 04'}
                                                </span>
                                            </div>

                                            {cartLines.map((line) => (
                                                <div key={line.id} className="wl-cart-row">
                                                    <span style={{ color: 'var(--wl-ink-soft)' }}>
                                                        {line.qty}× {line.name}
                                                    </span>
                                                    <strong style={{ fontVariantNumeric: 'tabular-nums' }}>
                                                        {formatRp(line.lineTotal)}
                                                    </strong>
                                                </div>
                                            ))}
                                        </div>

                                        <div>
                                            <div className="wl-cart-total">
                                                <span>Total Bayar</span>
                                                <span style={{ color: 'var(--wl-emerald)' }}>
                                                    {formatRp(cartSubtotal)}
                                                </span>
                                            </div>
                                            <div
                                                style={{
                                                    marginTop: '0.6rem',
                                                    padding: '0.45rem',
                                                    borderRadius: '8px',
                                                    background: 'var(--wl-emerald-deep)',
                                                    color: '#ffffff',
                                                    textAlign: 'center',
                                                    fontSize: '0.74rem',
                                                    fontWeight: 700,
                                                }}
                                            >
                                                Proses Split / QRIS →
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* 4-Tab Interactive Feature Showcase */}
            <section id="fitur" className="wl-section wl-section-alt">
                <div className="wl-container">
                    <div className="wl-section-head">
                        <div className="wl-eyebrow">Arsitektur Operasional</div>
                        <h2 className="wl-h2">Satu sistem terpadu dari meja depan hingga gudang cabang</h2>
                        <p className="wl-lead">
                            Pilih setiap modul di bawah untuk melihat bagaimana WePOS menyederhanakan kerja kasir,
                            pengawas shift, tim dapur, hingga pemilik bisnis.
                        </p>
                    </div>

                    <div className="wl-tabs" role="tablist" aria-label="Modul utama WePOS">
                        {(
                            [
                                { key: 'pos', icon: <ShoppingBag size={16} /> },
                                { key: 'kiosk', icon: <ScanFace size={16} /> },
                                { key: 'kitchen', icon: <ChefHat size={16} /> },
                                { key: 'inventory', icon: <Boxes size={16} /> },
                            ] as const
                        ).map(({ key, icon }) => {
                            const active = activeFeature === key;
                            return (
                                <button
                                    key={key}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() => setActiveFeature(key)}
                                    className={`wl-tab-btn ${active ? 'is-active' : ''}`}
                                >
                                    {icon}
                                    {FEATURE_TABS[key].label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="wl-feature-panel">
                        <div>
                            <h3 style={{ fontSize: '1.35rem', fontWeight: 800, margin: '0 0 0.75rem' }}>
                                {currentTab.title}
                            </h3>
                            <p style={{ color: 'var(--wl-ink-soft)', lineHeight: 1.65, margin: 0 }}>
                                {currentTab.description}
                            </p>

                            <ul className="wl-check-list">
                                {currentTab.points.map((pt) => (
                                    <li key={pt} className="wl-check-item">
                                        <CheckCircle2
                                            size={18}
                                            style={{ color: 'var(--wl-emerald)', flexShrink: 0, marginTop: '2px' }}
                                        />
                                        <span>{pt}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>

                        <div className="wl-spec-grid">
                            {currentTab.specs.map((spec) => (
                                <div key={spec.label} className="wl-spec-card">
                                    <div style={{ fontSize: '0.75rem', color: 'var(--wl-ink-muted)' }}>
                                        {spec.label}
                                    </div>
                                    <div
                                        style={{
                                            fontSize: '1.15rem',
                                            fontWeight: 800,
                                            color: 'var(--wl-emerald)',
                                            margin: '0.25rem 0',
                                        }}
                                    >
                                        {spec.value}
                                    </div>
                                    <div style={{ fontSize: '0.8rem', color: 'var(--wl-ink-soft)' }}>{spec.note}</div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </section>

            {/* 3D Layered Ecosystem Architecture */}
            <section id="ekosistem" className="wl-section">
                <div className="wl-container">
                    <div className="wl-section-head">
                        <div className="wl-eyebrow">Ekosistem Perangkat</div>
                        <h2 className="wl-h2">Berjalan serasi di browser kasir, kiosk tablet & HP Android</h2>
                        <p className="wl-lead">
                            Arahkan kursor ke setiap kartu lapisan perangkat untuk melihat komponen yang saling
                            terhubung lewat satu kontrak OpenAPI v1.
                        </p>
                    </div>

                    <div className="wl-eco-grid">
                        <article className="wl-eco-card">
                            <div className="wl-float-icon" style={{ marginBottom: '0.9rem' }}>
                                <MonitorSmartphone size={18} />
                            </div>
                            <h3 style={{ fontSize: '1rem', fontWeight: 700, margin: '0 0 0.45rem' }}>
                                Web POS & Backoffice
                            </h3>
                            <p style={{ fontSize: '0.86rem', color: 'var(--wl-ink-soft)', lineHeight: 1.55, margin: 0 }}>
                                Antarmuka desktop responsif dengan mode Gelap & Terang adaptif untuk kasir, stok, dan
                                laporan keuangan.
                            </p>
                        </article>

                        <article className="wl-eco-card">
                            <div className="wl-float-icon is-amber" style={{ marginBottom: '0.9rem' }}>
                                <ScanFace size={18} />
                            </div>
                            <h3 style={{ fontSize: '1rem', fontWeight: 700, margin: '0 0 0.45rem' }}>
                                Kiosk Face & PIN
                            </h3>
                            <p style={{ fontSize: '0.86rem', color: 'var(--wl-ink-soft)', lineHeight: 1.55, margin: 0 }}>
                                Mode layar penuh kamera wajah + keypad PIN 6 digit untuk check-in shift staf secara
                                cepat dan akurat.
                            </p>
                        </article>

                        <article className="wl-eco-card">
                            <div className="wl-float-icon" style={{ marginBottom: '0.9rem' }}>
                                <Smartphone size={18} />
                            </div>
                            <h3 style={{ fontSize: '1rem', fontWeight: 700, margin: '0 0 0.45rem' }}>
                                Flutter Mobile Outbox
                            </h3>
                            <p style={{ fontSize: '0.86rem', color: 'var(--wl-ink-soft)', lineHeight: 1.55, margin: 0 }}>
                                Aplikasi Android dengan cache offline, antrean transaksi idempoten, shift kasir, serta
                                absensi staf.
                            </p>
                        </article>

                        <article className="wl-eco-card">
                            <div className="wl-float-icon is-amber" style={{ marginBottom: '0.9rem' }}>
                                <Printer size={18} />
                            </div>
                            <h3 style={{ fontSize: '1rem', fontWeight: 700, margin: '0 0 0.45rem' }}>
                                Thermal & QRIS
                            </h3>
                            <p style={{ fontSize: '0.86rem', color: 'var(--wl-ink-soft)', lineHeight: 1.55, margin: 0 }}>
                                Cetak struk Bluetooth SPP maupun printer kasir web lengkap dengan logo toko, QR meja,
                                dan rincian pajak.
                            </p>
                        </article>
                    </div>
                </div>
            </section>

            {/* Security & RBAC Strip */}
            <section id="keamanan" className="wl-section wl-section-alt">
                <div className="wl-container">
                    <div className="wl-section-head">
                        <div className="wl-eyebrow">Keamanan & Audit</div>
                        <h2 className="wl-h2">Proteksi penuh terhadap kebocoran kas & data outlet</h2>
                    </div>

                    <div className="wl-sec-grid">
                        <div className="wl-spec-card" style={{ background: 'var(--wl-surface)' }}>
                            <KeyRound size={20} style={{ color: 'var(--wl-emerald)', marginBottom: '0.65rem' }} />
                            <h3 style={{ fontSize: '1rem', fontWeight: 700, margin: '0 0 0.4rem' }}>
                                RBAC Granular & PIN Terenkripsi
                            </h3>
                            <p style={{ fontSize: '0.86rem', color: 'var(--wl-ink-soft)', lineHeight: 1.55, margin: 0 }}>
                                Setiap PIN 6 digit dan deskriptor wajah diikat ketat pada outlet aktif serta izin peran
                                pengguna.
                            </p>
                        </div>

                        <div className="wl-spec-card" style={{ background: 'var(--wl-surface)' }}>
                            <ShieldCheck size={20} style={{ color: 'var(--wl-emerald)', marginBottom: '0.65rem' }} />
                            <h3 style={{ fontSize: '1rem', fontWeight: 700, margin: '0 0 0.4rem' }}>
                                Blind Shift Close & Audit Trail
                            </h3>
                            <p style={{ fontSize: '0.86rem', color: 'var(--wl-ink-soft)', lineHeight: 1.55, margin: 0 }}>
                                Kasir menutup shift tanpa melihat ekspektasi kas terlebih dahulu sehingga selisih uang
                                terdeteksi jujur.
                            </p>
                        </div>

                        <div className="wl-spec-card" style={{ background: 'var(--wl-surface)' }}>
                            <WifiOff size={20} style={{ color: 'var(--wl-amber)', marginBottom: '0.65rem' }} />
                            <h3 style={{ fontSize: '1rem', fontWeight: 700, margin: '0 0 0.4rem' }}>
                                Idempotency & Multi-Outlet Lock
                            </h3>
                            <p style={{ fontSize: '0.86rem', color: 'var(--wl-ink-soft)', lineHeight: 1.55, margin: 0 }}>
                                Kunci idempotensi mencegah transaksi ganda saat koneksi lambat dan menjaga pemisahan data
                                antar cabang.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            {/* Footer CTA */}
            <footer className="wl-footer">
                <div
                    className="wl-container"
                    style={{
                        display: 'flex',
                        flexWrap: 'wrap',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        gap: '1.25rem',
                    }}
                >
                    <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem' }}>
                        <span className="wl-brand-mark">
                            <Layers size={18} />
                        </span>
                        <div>
                            <div style={{ fontWeight: 700, fontSize: '0.95rem' }}>
                                Siap mengoperasikan outlet Anda dengan WePOS?
                            </div>
                            <div style={{ fontSize: '0.82rem', color: 'var(--wl-ink-muted)' }}>
                                © {new Date().getFullYear()} WePOS Solo. Point of Sale, Kiosk Biometrik & Inventori.
                            </div>
                        </div>
                    </div>

                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: '0.75rem' }}>
                        <button type="button" onClick={toggleTheme} className="wl-btn-secondary">
                            {isDark ? <Sun size={15} /> : <Moon size={15} />}
                            {isDark ? 'Mode Terang' : 'Mode Gelap'}
                        </button>
                        <Link href={primaryCtaHref} className="wl-btn-primary">
                            {primaryCtaLabel}
                            <ArrowRight size={16} />
                        </Link>
                    </div>
                </div>
            </footer>
        </div>
    );
}
