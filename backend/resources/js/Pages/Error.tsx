import React from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Home, LifeBuoy, Lock, SearchX, ServerCrash, Wrench } from 'lucide-react';
import { useTheme } from '@/hooks/useTheme';
import type { PageProps } from '@/types';

const copy: Record<number, { title: string; text: string; icon: React.ReactNode }> = {
    403: { title: 'Akses ditolak', text: 'Akun Anda tidak punya izin untuk membuka halaman ini. Hubungi pemilik toko bila Anda merasa seharusnya bisa mengaksesnya.', icon: <Lock size={34} /> },
    404: { title: 'Halaman tidak ditemukan', text: 'Alamat yang Anda tuju tidak ada atau datanya sudah dihapus. Periksa kembali tautannya atau kembali ke dashboard.', icon: <SearchX size={34} /> },
    500: { title: 'Ada yang tidak beres', text: 'Terjadi kesalahan di server. Data Anda aman — coba muat ulang, dan beri tahu admin bila masalah berulang.', icon: <ServerCrash size={34} /> },
    503: { title: 'Sedang pemeliharaan', text: 'Aplikasi sedang diperbarui. Silakan coba lagi beberapa menit lagi.', icon: <Wrench size={34} /> },
};

/** Standalone (no layout): works for guests, signed-in users, and when shared props are missing. */
export default function ErrorPage({ status }: { status: number }) {
    useTheme(); // keeps the data-theme attribute applied on this page too
    const { props } = usePage<PageProps>();
    const signedIn = !!props.auth?.user;
    const c = copy[status] ?? copy[500];

    return (
        <>
            <Head title={`${status} — ${c.title}`} />
            <div className="error-page">
                <span className="auth-blob anim-blob" style={{ top: '-10%', left: '-8%', width: 420, height: 420, background: '#a78bfa' }} />
                <span className="auth-blob anim-blob" style={{ bottom: '-14%', right: '-6%', width: 460, height: 460, background: '#38bdf8', animationDelay: '-6s' }} />

                <main className="error-card anim-fade-up">
                    <div className="error-icon anim-pop">{c.icon}</div>
                    <p className="error-code">{status}</p>
                    <h1>{c.title}</h1>
                    <p className="error-text">{c.text}</p>
                    <div className="error-actions">
                        <button type="button" onClick={() => (window.history.length > 1 ? window.history.back() : (window.location.href = '/'))} className="error-btn">
                            <ArrowLeft size={17} /> Kembali
                        </button>
                        <a href={signedIn ? '/dashboard' : '/'} className="error-btn is-primary">
                            <Home size={17} /> {signedIn ? 'Ke dashboard' : 'Ke beranda'}
                        </a>
                    </div>
                    {status >= 500 && (
                        <p className="error-help">
                            <LifeBuoy size={14} /> Sertakan kode <strong>{status}</strong> dan waktu kejadian saat menghubungi admin.
                        </p>
                    )}
                </main>
            </div>
        </>
    );
}
