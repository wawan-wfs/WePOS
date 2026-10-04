import React, { useEffect, useState, useRef } from 'react';
import { Head, Link } from '@inertiajs/react';
import {
    ShoppingCart, BarChart3, Users, Clock, Zap, Shield,
    Package, Receipt, ArrowRight, Check, Sun, Moon,
    Smartphone, CreditCard, TrendingUp, Sparkles, ChefHat,
    Wallet, Bell, Tag, ArrowUpRight, Star
} from 'lucide-react';

export default function Welcome() {
    const [mounted, setMounted] = useState(false);
    const [theme, setTheme] = useState<'dark' | 'light'>('dark');
    const [scrollY, setScrollY] = useState(0);

    useEffect(() => {
        setMounted(true);
        const saved = localStorage.getItem('wepos-theme') as 'dark' | 'light';
        if (saved) setTheme(saved);
        else if (window.matchMedia('(prefers-color-scheme: light)').matches) setTheme('light');

        const handleScroll = () => setScrollY(window.scrollY);
        window.addEventListener('scroll', handleScroll);
        return () => window.removeEventListener('scroll', handleScroll);
    }, []);

    const toggleTheme = () => {
        const newTheme = theme === 'dark' ? 'light' : 'dark';
        setTheme(newTheme);
        localStorage.setItem('wepos-theme', newTheme);
    };

    const features = [
        { icon: <ShoppingCart />, title: 'Point of Sale', desc: 'Transaksi cepat dengan interface modern', color: '#6366f1' },
        { icon: <Package />, title: 'Inventory', desc: 'Kelola stok otomatis dengan alert', color: '#10b981' },
        { icon: <BarChart3 />, title: 'Analytics', desc: 'Dashboard real-time dengan insight', color: '#f59e0b' },
        { icon: <Users />, title: 'Multi-User', desc: 'Role & permission fleksibel', color: '#ec4899' },
        { icon: <Clock />, title: 'Shift', desc: 'Rekonsiliasi kas otomatis', color: '#8b5cf6' },
        { icon: <Receipt />, title: 'Reports', desc: 'Laporan lengkap & export', color: '#06b6d4' }
    ];

    const extras = [
        { icon: <CreditCard size={18} />, text: 'Multi-Payment' },
        { icon: <ChefHat size={18} />, text: 'Kitchen Display' },
        { icon: <Wallet size={18} />, text: 'Expenses' },
        { icon: <Tag size={18} />, text: 'Promo & Diskon' },
        { icon: <Bell size={18} />, text: 'Notifikasi' },
        { icon: <Smartphone size={18} />, text: 'Responsive' }
    ];

    const isDark = theme === 'dark';

    return (
        <>
            <Head title="WePOS - Modern Point of Sale" />

            <div className={`page ${isDark ? 'dark' : 'light'}`}>
                {/* Animated BG */}
                <div className="bg-wrapper">
                    <div className="bg-blob blob-1" />
                    <div className="bg-blob blob-2" />
                    <div className="bg-blob blob-3" />
                    <div className="bg-grid" />
                </div>

                {/* Nav */}
                <nav className={`nav ${scrollY > 50 ? 'scrolled' : ''}`}>
                    <div className="nav-inner">
                        <Link href="/" className="brand">
                            <div className="brand-icon"><Sparkles size={18} /></div>
                            <span>WePOS</span>
                        </Link>
                        <div className="nav-right">
                            <button className="theme-btn" onClick={toggleTheme}>
                                {isDark ? <Sun size={18} /> : <Moon size={18} />}
                            </button>
                            <Link href="/login" className="nav-cta">
                                Masuk <ArrowRight size={16} />
                            </Link>
                        </div>
                    </div>
                </nav>

                {/* Hero */}
                <section className={`hero ${mounted ? 'in' : ''}`}>
                    <div className="hero-inner">
                        <div className="hero-badge animate-float">
                            <Star size={14} />
                            <span>Modern POS System</span>
                        </div>

                        <h1 className="hero-title">
                            <span className="line-1">Kelola Bisnis</span>
                            <span className="line-2 gradient">Lebih Cerdas</span>
                        </h1>

                        <p className="hero-desc">
                            Sistem Point of Sale lengkap untuk restoran, cafe, dan retail.
                            Transaksi cepat, inventory pintar, laporan real-time.
                        </p>

                        <div className="hero-actions">
                            <Link href="/login" className="btn-primary">
                                <ShoppingCart size={20} />
                                Mulai Sekarang
                            </Link>
                            <div className="hero-tags">
                                <span><Check size={14} /> Siap pakai dalam hitungan menit</span>
                                <span><Check size={14} /> Open source</span>
                            </div>
                        </div>
                    </div>

                    {/* Floating Cards */}
                    <div className="hero-visual">
                        <div className="float-card card-1 animate-float-1">
                            <div className="fc-icon blue"><ShoppingCart size={20} /></div>
                            <div className="fc-text">
                                <strong>Rp 2.450.000</strong>
                                <span>Penjualan hari ini</span>
                            </div>
                        </div>
                        <div className="float-card card-2 animate-float-2">
                            <div className="fc-icon green"><TrendingUp size={20} /></div>
                            <div className="fc-text">
                                <strong>+24%</strong>
                                <span>vs kemarin</span>
                            </div>
                        </div>
                        <div className="float-card card-3 animate-float-3">
                            <div className="fc-icon purple"><Users size={20} /></div>
                            <div className="fc-text">
                                <strong>156</strong>
                                <span>Pelanggan</span>
                            </div>
                        </div>
                        <div className="dashboard-mock animate-scale">
                            <div className="mock-header">
                                <div className="mock-dots"><span /><span /><span /></div>
                            </div>
                            <div className="mock-body">
                                <div className="mock-sidebar" />
                                <div className="mock-content">
                                    <div className="mock-cards">
                                        <div className="mc c1" /><div className="mc c2" /><div className="mc c3" />
                                    </div>
                                    <div className="mock-chart" />
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {/* Features */}
                <section className="features">
                    <div className="section-head">
                        <span className="section-tag">FITUR</span>
                        <h2>Semua yang Anda Butuhkan</h2>
                        <p>Fitur lengkap dalam satu platform terintegrasi</p>
                    </div>

                    <div className="features-grid">
                        {features.map((f, i) => (
                            <div
                                key={i}
                                className="feature-item"
                                style={{ animationDelay: `${i * 0.1}s` }}
                            >
                                <div className="fi-icon" style={{ background: `${f.color}18`, color: f.color }}>
                                    {f.icon}
                                </div>
                                <div className="fi-content">
                                    <h3>{f.title}</h3>
                                    <p>{f.desc}</p>
                                </div>
                                <ArrowUpRight size={18} className="fi-arrow" />
                            </div>
                        ))}
                    </div>
                </section>

                {/* Extras Strip */}
                <section className="extras">
                    <div className="extras-track">
                        {[...extras, ...extras].map((e, i) => (
                            <div key={i} className="extra-item">
                                {e.icon}
                                <span>{e.text}</span>
                            </div>
                        ))}
                    </div>
                </section>

                {/* Benefits */}
                <section className="benefits">
                    <div className="benefits-grid">
                        <div className="benefit-card bc-1">
                            <Zap size={32} />
                            <h3>Super Cepat</h3>
                            <p>Proses checkout dalam hitungan detik</p>
                        </div>
                        <div className="benefit-card bc-2">
                            <Shield size={32} />
                            <h3>Data Terjaga</h3>
                            <p>Hak akses per peran, jejak audit, dan backup otomatis</p>
                        </div>
                        <div className="benefit-card bc-3">
                            <TrendingUp size={32} />
                            <h3>Insights</h3>
                            <p>Keputusan bisnis berbasis data</p>
                        </div>
                    </div>
                </section>

                {/* CTA */}
                <section className="final-cta">
                    <div className="cta-card">
                        <div className="cta-glow" />
                        <h2>Siap Memulai?</h2>
                        <p>Masuk dan mulai mencatat transaksi pertama Anda hari ini</p>
                        <Link href="/login" className="btn-primary large">
                            <Check size={20} />
                            Masuk ke Dashboard
                        </Link>
                    </div>
                </section>

                {/* Footer */}
                <footer className="footer">
                    <div className="footer-inner">
                        <div className="footer-brand">
                            <Sparkles size={16} />
                            <span>WePOS</span>
                        </div>
                        <p>© {new Date().getFullYear()} WePOS. Sistem Point of Sale untuk restoran, kafe, dan retail.</p>
                    </div>
                </footer>
            </div>

            <style>{`
                /* Base */
                .page {
                    --bg: #050507;
                    --bg-alt: #0c0c10;
                    --card: rgba(255,255,255,0.04);
                    --card-hover: rgba(255,255,255,0.08);
                    --text: #ffffff;
                    --text-sub: #a1a1aa;
                    --text-muted: #71717a;
                    --border: rgba(255,255,255,0.08);
                    --accent: #6366f1;
                    --grad: linear-gradient(135deg, #6366f1, #8b5cf6, #a855f7);
                    
                    min-height: 100vh;
                    background: var(--bg);
                    color: var(--text);
                    font-family: 'Inter', system-ui, sans-serif;
                    overflow-x: hidden;
                }

                .page.light {
                    --bg: #fafafa;
                    --bg-alt: #f1f5f9;
                    --card: #ffffff;
                    --card-hover: #f1f5f9;
                    --text: #0f172a;
                    --text-sub: #475569;
                    --text-muted: #64748b;
                    --border: #e2e8f0;
                }

                /* BG */
                .bg-wrapper {
                    position: fixed;
                    inset: 0;
                    overflow: hidden;
                    pointer-events: none;
                }

                .bg-blob {
                    position: absolute;
                    border-radius: 50%;
                    filter: blur(120px);
                    opacity: 0.4;
                }

                .blob-1 {
                    width: 600px; height: 600px;
                    top: -200px; left: -100px;
                    background: rgba(99, 102, 241, 0.3);
                    animation: blobMove 20s ease-in-out infinite;
                }

                .blob-2 {
                    width: 500px; height: 500px;
                    top: 40%; right: -150px;
                    background: rgba(168, 85, 247, 0.25);
                    animation: blobMove 25s ease-in-out infinite reverse;
                }

                .blob-3 {
                    width: 400px; height: 400px;
                    bottom: -100px; left: 30%;
                    background: rgba(236, 72, 153, 0.2);
                    animation: blobMove 22s ease-in-out infinite 3s;
                }

                .page.light .bg-blob { opacity: 0.15; }

                @keyframes blobMove {
                    0%, 100% { transform: translate(0, 0) scale(1); }
                    33% { transform: translate(40px, -30px) scale(1.1); }
                    66% { transform: translate(-30px, 40px) scale(0.9); }
                }

                .bg-grid {
                    position: absolute;
                    inset: 0;
                    background-size: 48px 48px;
                    background-image: linear-gradient(var(--border) 1px, transparent 1px),
                                      linear-gradient(90deg, var(--border) 1px, transparent 1px);
                    opacity: 0.4;
                }

                /* Nav */
                .nav {
                    position: fixed;
                    top: 0; left: 0; right: 0;
                    z-index: 100;
                    padding: 16px 24px;
                    transition: all 0.3s;
                }

                .nav.scrolled {
                    background: var(--bg);
                    border-bottom: 1px solid var(--border);
                    backdrop-filter: blur(12px);
                }

                .nav-inner {
                    max-width: 1200px;
                    margin: 0 auto;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                }

                .brand {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    text-decoration: none;
                    color: var(--text);
                    font-weight: 700;
                    font-size: 1.3rem;
                }

                .brand-icon {
                    width: 38px; height: 38px;
                    border-radius: 10px;
                    background: var(--grad);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: #fff;
                }

                .nav-right {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                }

                .theme-btn {
                    width: 42px; height: 42px;
                    border-radius: 12px;
                    border: 1px solid var(--border);
                    background: var(--card);
                    color: var(--text-sub);
                    cursor: pointer;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    transition: all 0.2s;
                }

                .theme-btn:hover {
                    background: var(--card-hover);
                    color: var(--text);
                    transform: rotate(15deg);
                }

                .nav-cta {
                    display: flex;
                    align-items: center;
                    gap: 6px;
                    padding: 10px 22px;
                    border-radius: 12px;
                    background: var(--grad);
                    color: #fff;
                    text-decoration: none;
                    font-weight: 600;
                    font-size: 0.9rem;
                    transition: all 0.3s;
                }

                .nav-cta:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 8px 24px rgba(99, 102, 241, 0.4);
                }

                /* Hero */
                .hero {
                    position: relative;
                    z-index: 1;
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    padding: 120px 24px 80px;
                    max-width: 1200px;
                    margin: 0 auto;
                    opacity: 0;
                    transform: translateY(30px);
                    transition: all 0.8s cubic-bezier(0.16, 1, 0.3, 1);
                }

                .hero.in {
                    opacity: 1;
                    transform: translateY(0);
                }

                .hero-inner {
                    flex: 1;
                    max-width: 560px;
                }

                .hero-badge {
                    display: inline-flex;
                    align-items: center;
                    gap: 8px;
                    padding: 8px 18px;
                    border-radius: 100px;
                    background: var(--card);
                    border: 1px solid var(--border);
                    font-size: 0.85rem;
                    color: var(--text-sub);
                    margin-bottom: 28px;
                }

                .hero-badge svg { color: #fbbf24; }

                .hero-title {
                    font-size: clamp(3rem, 6vw, 4.5rem);
                    font-weight: 800;
                    line-height: 1.05;
                    letter-spacing: -0.03em;
                    margin-bottom: 24px;
                }

                .hero-title .line-1 {
                    display: block;
                    color: var(--text);
                }

                .hero-title .gradient {
                    display: block;
                    background: var(--grad);
                    -webkit-background-clip: text;
                    -webkit-text-fill-color: transparent;
                    background-clip: text;
                }

                .hero-desc {
                    font-size: 1.15rem;
                    line-height: 1.7;
                    color: var(--text-sub);
                    margin-bottom: 36px;
                }

                .hero-actions {
                    display: flex;
                    flex-direction: column;
                    gap: 20px;
                }

                .btn-primary {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    gap: 10px;
                    padding: 16px 36px;
                    border-radius: 14px;
                    background: var(--grad);
                    color: #fff;
                    text-decoration: none;
                    font-weight: 700;
                    font-size: 1rem;
                    transition: all 0.3s;
                    box-shadow: 0 8px 32px rgba(99, 102, 241, 0.3);
                    width: fit-content;
                }

                .btn-primary:hover {
                    transform: translateY(-3px) scale(1.02);
                    box-shadow: 0 16px 48px rgba(99, 102, 241, 0.4);
                }

                .btn-primary.large {
                    padding: 18px 42px;
                    font-size: 1.05rem;
                }

                .hero-tags {
                    display: flex;
                    gap: 24px;
                }

                .hero-tags span {
                    display: flex;
                    align-items: center;
                    gap: 6px;
                    font-size: 0.9rem;
                    color: var(--text-muted);
                }

                .hero-tags svg { color: #10b981; }

                /* Hero Visual */
                .hero-visual {
                    flex: 1;
                    position: relative;
                    height: 500px;
                    display: none;
                }

                @media (min-width: 1024px) {
                    .hero-visual { display: block; }
                }

                .float-card {
                    position: absolute;
                    display: flex;
                    align-items: center;
                    gap: 12px;
                    padding: 16px 20px;
                    border-radius: 16px;
                    background: var(--card);
                    border: 1px solid var(--border);
                    backdrop-filter: blur(12px);
                    box-shadow: 0 8px 32px rgba(0,0,0,0.15);
                    z-index: 10;
                }

                .page.light .float-card {
                    background: #fff;
                    box-shadow: 0 8px 32px rgba(0,0,0,0.08);
                }

                .card-1 { top: 60px; left: 20px; }
                .card-2 { top: 180px; right: 0; }
                .card-3 { bottom: 120px; left: 60px; }

                .fc-icon {
                    width: 44px; height: 44px;
                    border-radius: 12px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }

                .fc-icon.blue { background: rgba(99, 102, 241, 0.15); color: #6366f1; }
                .fc-icon.green { background: rgba(16, 185, 129, 0.15); color: #10b981; }
                .fc-icon.purple { background: rgba(139, 92, 246, 0.15); color: #8b5cf6; }

                .fc-text strong {
                    display: block;
                    font-weight: 700;
                    color: var(--text);
                    font-size: 1.1rem;
                }

                .fc-text span {
                    font-size: 0.8rem;
                    color: var(--text-muted);
                }

                .dashboard-mock {
                    position: absolute;
                    bottom: 0;
                    right: 40px;
                    width: 380px;
                    border-radius: 16px;
                    background: var(--bg-alt);
                    border: 1px solid var(--border);
                    overflow: hidden;
                    box-shadow: 0 24px 64px rgba(0,0,0,0.25);
                }

                .mock-header {
                    padding: 10px 14px;
                    background: var(--card);
                    border-bottom: 1px solid var(--border);
                }

                .mock-dots {
                    display: flex;
                    gap: 5px;
                }

                .mock-dots span {
                    width: 8px; height: 8px;
                    border-radius: 50%;
                }

                .mock-dots span:nth-child(1) { background: #ef4444; }
                .mock-dots span:nth-child(2) { background: #f59e0b; }
                .mock-dots span:nth-child(3) { background: #22c55e; }

                .mock-body {
                    display: flex;
                    min-height: 200px;
                }

                .mock-sidebar {
                    width: 40px;
                    background: var(--card);
                    border-right: 1px solid var(--border);
                }

                .mock-content {
                    flex: 1;
                    padding: 14px;
                    display: flex;
                    flex-direction: column;
                    gap: 10px;
                }

                .mock-cards {
                    display: grid;
                    grid-template-columns: repeat(3, 1fr);
                    gap: 8px;
                }

                .mc {
                    height: 44px;
                    border-radius: 8px;
                    border: 1px solid var(--border);
                }

                .mc.c1 { background: linear-gradient(135deg, rgba(99, 102, 241, 0.2), transparent); }
                .mc.c2 { background: linear-gradient(135deg, rgba(16, 185, 129, 0.2), transparent); }
                .mc.c3 { background: linear-gradient(135deg, rgba(245, 158, 11, 0.2), transparent); }

                .mock-chart {
                    flex: 1;
                    border-radius: 10px;
                    background: linear-gradient(180deg, rgba(99, 102, 241, 0.1) 0%, transparent 100%);
                    border: 1px solid var(--border);
                }

                /* Animations */
                .animate-float {
                    animation: floatY 3s ease-in-out infinite;
                }

                .animate-float-1 {
                    animation: floatY 4s ease-in-out infinite;
                }

                .animate-float-2 {
                    animation: floatY 5s ease-in-out infinite 0.5s;
                }

                .animate-float-3 {
                    animation: floatY 4.5s ease-in-out infinite 1s;
                }

                .animate-scale {
                    animation: scaleIn 0.8s ease-out 0.3s both;
                }

                @keyframes floatY {
                    0%, 100% { transform: translateY(0); }
                    50% { transform: translateY(-12px); }
                }

                @keyframes scaleIn {
                    from { opacity: 0; transform: scale(0.9); }
                    to { opacity: 1; transform: scale(1); }
                }

                /* Features */
                .features {
                    position: relative;
                    z-index: 1;
                    max-width: 1200px;
                    margin: 0 auto;
                    padding: 100px 24px;
                }

                .section-head {
                    text-align: center;
                    margin-bottom: 56px;
                }

                .section-tag {
                    display: inline-block;
                    padding: 6px 16px;
                    border-radius: 100px;
                    background: var(--card);
                    border: 1px solid var(--border);
                    font-size: 0.75rem;
                    font-weight: 600;
                    color: var(--accent);
                    letter-spacing: 0.1em;
                    margin-bottom: 16px;
                }

                .section-head h2 {
                    font-size: 2.25rem;
                    font-weight: 700;
                    color: var(--text);
                    margin-bottom: 12px;
                }

                .section-head p {
                    color: var(--text-sub);
                    font-size: 1.1rem;
                }

                .features-grid {
                    display: grid;
                    grid-template-columns: repeat(3, 1fr);
                    gap: 16px;
                }

                .feature-item {
                    display: flex;
                    align-items: center;
                    gap: 16px;
                    padding: 24px;
                    border-radius: 16px;
                    background: var(--card);
                    border: 1px solid var(--border);
                    transition: all 0.3s;
                    cursor: default;
                    animation: fadeUp 0.6s ease both;
                }

                @keyframes fadeUp {
                    from { opacity: 0; transform: translateY(20px); }
                    to { opacity: 1; transform: translateY(0); }
                }

                .feature-item:hover {
                    background: var(--card-hover);
                    transform: translateY(-4px);
                    box-shadow: 0 12px 40px rgba(99, 102, 241, 0.1);
                }

                .fi-icon {
                    width: 52px; height: 52px;
                    border-radius: 14px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    flex-shrink: 0;
                }

                .fi-content { flex: 1; }

                .fi-content h3 {
                    font-weight: 600;
                    color: var(--text);
                    margin-bottom: 4px;
                }

                .fi-content p {
                    font-size: 0.85rem;
                    color: var(--text-sub);
                }

                .fi-arrow {
                    color: var(--text-muted);
                    transition: all 0.3s;
                    opacity: 0;
                }

                .feature-item:hover .fi-arrow {
                    opacity: 1;
                    transform: translate(4px, -4px);
                    color: var(--accent);
                }

                /* Extras */
                .extras {
                    overflow: hidden;
                    padding: 40px 0;
                    background: var(--bg-alt);
                    border-top: 1px solid var(--border);
                    border-bottom: 1px solid var(--border);
                }

                .extras-track {
                    display: flex;
                    gap: 48px;
                    animation: scroll 20s linear infinite;
                    width: max-content;
                }

                @keyframes scroll {
                    from { transform: translateX(0); }
                    to { transform: translateX(-50%); }
                }

                .extra-item {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    color: var(--text-sub);
                    white-space: nowrap;
                    font-size: 0.95rem;
                }

                .extra-item svg { color: var(--accent); }

                /* Benefits */
                .benefits {
                    position: relative;
                    z-index: 1;
                    max-width: 1000px;
                    margin: 0 auto;
                    padding: 80px 24px;
                }

                .benefits-grid {
                    display: grid;
                    grid-template-columns: repeat(3, 1fr);
                    gap: 20px;
                }

                .benefit-card {
                    padding: 36px 28px;
                    border-radius: 20px;
                    background: var(--card);
                    border: 1px solid var(--border);
                    text-align: center;
                    transition: all 0.3s;
                }

                .benefit-card:hover {
                    transform: translateY(-6px);
                    box-shadow: 0 20px 48px rgba(99, 102, 241, 0.12);
                }

                .benefit-card svg {
                    margin-bottom: 20px;
                }

                .bc-1 svg { color: #f59e0b; }
                .bc-2 svg { color: #10b981; }
                .bc-3 svg { color: #6366f1; }

                .benefit-card h3 {
                    font-size: 1.2rem;
                    font-weight: 700;
                    color: var(--text);
                    margin-bottom: 8px;
                }

                .benefit-card p {
                    font-size: 0.9rem;
                    color: var(--text-sub);
                }

                /* Final CTA */
                .final-cta {
                    position: relative;
                    z-index: 1;
                    max-width: 700px;
                    margin: 0 auto;
                    padding: 60px 24px 100px;
                }

                .cta-card {
                    position: relative;
                    text-align: center;
                    padding: 64px 40px;
                    border-radius: 28px;
                    background: var(--card);
                    border: 1px solid var(--border);
                    overflow: hidden;
                }

                .cta-glow {
                    position: absolute;
                    top: -50%;
                    left: 50%;
                    transform: translateX(-50%);
                    width: 400px;
                    height: 400px;
                    background: radial-gradient(circle, rgba(99, 102, 241, 0.2), transparent 70%);
                    filter: blur(60px);
                    pointer-events: none;
                }

                .cta-card h2 {
                    position: relative;
                    font-size: 2rem;
                    font-weight: 700;
                    color: var(--text);
                    margin-bottom: 12px;
                }

                .cta-card p {
                    position: relative;
                    color: var(--text-sub);
                    margin-bottom: 32px;
                    font-size: 1.05rem;
                }

                .cta-card .btn-primary {
                    position: relative;
                }

                /* Footer */
                .footer {
                    position: relative;
                    z-index: 1;
                    padding: 32px 24px;
                    border-top: 1px solid var(--border);
                }

                .footer-inner {
                    max-width: 1200px;
                    margin: 0 auto;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    gap: 12px;
                }

                .footer-brand {
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    font-weight: 600;
                    color: var(--text);
                }

                .footer-brand svg { color: var(--accent); }

                .footer p {
                    font-size: 0.85rem;
                    color: var(--text-muted);
                }

                /* Responsive */
                @media (max-width: 900px) {
                    .hero {
                        min-height: auto;
                        padding-top: 140px;
                    }
                    .hero-inner {
                        max-width: none;
                        text-align: center;
                    }
                    .hero-actions { align-items: center; }
                    .hero-tags { justify-content: center; }
                    .features-grid { grid-template-columns: 1fr; }
                    .benefits-grid { grid-template-columns: 1fr; }
                }

                @media (max-width: 600px) {
                    .nav { padding: 12px 16px; }
                    .cta-card { padding: 48px 24px; }
                }
            `}</style>
        </>
    );
}
