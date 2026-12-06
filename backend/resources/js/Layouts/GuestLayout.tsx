import React from 'react';
import { Link } from '@inertiajs/react';
import { Zap, Smartphone, WifiOff, BarChart3, Moon, Sun } from 'lucide-react';
import { Tooltip } from '@/Components/ui';
import { useTheme } from '@/hooks/useTheme';

interface GuestLayoutProps {
    children: React.ReactNode;
}

const features = [
    { icon: <Zap size={20} />, title: 'Checkout cepat', description: 'Proses kasir dan cetak struk dalam hitungan detik' },
    { icon: <Smartphone size={20} />, title: 'Web & mobile kasir', description: 'Tersedia di browser desktop, tablet, dan aplikasi mobile' },
    { icon: <BarChart3 size={20} />, title: 'Laporan real-time', description: 'Pantau penjualan, shift, dan stok kapan saja' },
    { icon: <WifiOff size={20} />, title: 'Keranjang tahan putus', description: 'Transaksi tersimpan lokal saat koneksi terganggu' },
];

export default function GuestLayout({ children }: GuestLayoutProps) {
    const { toggleTheme, isDark } = useTheme();

    return (
        <div className="auth-shell">
            <aside className="auth-brand" aria-hidden="false">
                <div className="auth-grid" />

                <div className="auth-brand-inner">
                    <Link href="/" className="auth-logo" aria-label="WePOS">
                        W
                    </Link>
                    <h1 className="auth-headline">
                        Kasir operasional untuk
                        <br />
                        outlet yang rapi.
                    </h1>
                    <p className="auth-sub">
                        Satu platform untuk kasir, dapur, manajemen stok, shift, dan laporan harian.
                    </p>

                    <ul className="auth-features">
                        {features.map((f) => (
                            <li key={f.title} className="auth-feature">
                                <span className="auth-feature-icon">{f.icon}</span>
                                <div>
                                    <strong>{f.title}</strong>
                                    <span>{f.description}</span>
                                </div>
                            </li>
                        ))}
                    </ul>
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
