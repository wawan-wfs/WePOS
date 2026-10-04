import React from 'react';
import { Link } from '@inertiajs/react';
import { Zap, Smartphone, WifiOff, BarChart3, Moon, Sun, TrendingUp, ShoppingCart } from 'lucide-react';
import { Tooltip } from '@/Components/ui';
import { useTheme } from '@/hooks/useTheme';

interface GuestLayoutProps {
    children: React.ReactNode;
}

const features = [
    { icon: <Zap size={20} />, title: 'Super cepat', description: 'Transaksi selesai dalam hitungan detik' },
    { icon: <Smartphone size={20} />, title: 'Semua perangkat', description: 'Tablet, HP, atau PC — satu tampilan' },
    { icon: <BarChart3 size={20} />, title: 'Laporan real-time', description: 'Pantau penjualan dan stok kapan saja' },
    { icon: <WifiOff size={20} />, title: 'Keranjang aman', description: 'Keranjang tersimpan walau koneksi putus' },
];

export default function GuestLayout({ children }: GuestLayoutProps) {
    const { toggleTheme, isDark } = useTheme();

    return (
        <div className="auth-shell">
            <aside className="auth-brand" aria-hidden="false">
                <span className="auth-blob anim-blob" style={{ top: '-8%', left: '-10%', width: 380, height: 380, background: '#a78bfa' }} />
                <span className="auth-blob anim-blob" style={{ bottom: '-12%', right: '-8%', width: 420, height: 420, background: '#38bdf8', animationDelay: '-5s' }} />
                <span className="auth-blob anim-blob" style={{ top: '40%', right: '20%', width: 220, height: 220, background: '#f472b6', animationDelay: '-9s', opacity: 0.35 }} />
                <div className="auth-grid" />

                <div className="auth-brand-inner">
                    <Link href="/" className="auth-logo anim-pop" aria-label="WePOS">
                        W
                    </Link>
                    <h1 className="auth-headline anim-fade-up">
                        Kasir modern untuk
                        <br />
                        bisnis yang bertumbuh.
                    </h1>
                    <p className="auth-sub anim-fade-up" style={{ animationDelay: '120ms' }}>
                        Satu aplikasi untuk kasir, dapur, stok, dan laporan — dibuat untuk kecepatan di jam sibuk.
                    </p>

                    <ul className="auth-features">
                        {features.map((f, i) => (
                            <li key={f.title} className="auth-feature" style={{ animationDelay: `${240 + i * 90}ms` }}>
                                <span className="auth-feature-icon">{f.icon}</span>
                                <div>
                                    <strong>{f.title}</strong>
                                    <span>{f.description}</span>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>

                {/* floating mini cards */}
                <div className="auth-float auth-float-a anim-float">
                    <span className="icon-tile icon-tile-success" style={{ width: 36, height: 36 }}>
                        <TrendingUp size={18} />
                    </span>
                    <div>
                        <strong>+24%</strong>
                        <span>vs kemarin</span>
                    </div>
                </div>
                <div className="auth-float auth-float-b anim-float" style={{ animationDelay: '-2.5s' }}>
                    <span className="icon-tile icon-tile-primary" style={{ width: 36, height: 36 }}>
                        <ShoppingCart size={18} />
                    </span>
                    <div>
                        <strong>128 order</strong>
                        <span>hari ini</span>
                    </div>
                </div>
            </aside>

            <main className="auth-main">
                <div className="auth-topbar">
                    <Tooltip content={isDark ? 'Mode terang' : 'Mode gelap'} side="left">
                        <button type="button" className="icon-btn theme-toggle" onClick={toggleTheme} aria-label="Ganti tema">
                            {isDark ? <Sun size={20} /> : <Moon size={20} />}
                        </button>
                    </Tooltip>
                </div>

                <div className="auth-card">{children}</div>

                <p className="auth-footer">© {new Date().getFullYear()} WePOS · Point of Sale</p>
            </main>
        </div>
    );
}
