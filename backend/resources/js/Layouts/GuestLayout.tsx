import React from 'react';

interface GuestLayoutProps {
    children: React.ReactNode;
}

export default function GuestLayout({ children }: GuestLayoutProps) {
    return (
        <div style={{ minHeight: '100vh', display: 'flex', background: '#0f172a' }}>
            {/* Left Panel - Branding */}
            <div
                className="hidden lg:flex"
                style={{
                    width: '50%',
                    position: 'relative',
                    overflow: 'hidden',
                }}
            >
                {/* Background gradient */}
                <div
                    style={{
                        position: 'absolute',
                        inset: 0,
                        background: 'linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #a855f7 100%)',
                    }}
                />

                {/* Pattern overlay */}
                <div
                    style={{
                        position: 'absolute',
                        inset: 0,
                        opacity: 0.1,
                        backgroundImage: `url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='1'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E")`,
                    }}
                />

                {/* Content */}
                <div
                    style={{
                        position: 'relative',
                        zIndex: 10,
                        display: 'flex',
                        flexDirection: 'column',
                        justifyContent: 'center',
                        alignItems: 'center',
                        width: '100%',
                        padding: '3rem',
                        color: 'white',
                    }}
                >
                    <div style={{ maxWidth: '28rem', textAlign: 'center' }}>
                        {/* Logo */}
                        <div
                            style={{
                                width: '80px',
                                height: '80px',
                                background: 'rgba(255, 255, 255, 0.2)',
                                borderRadius: '16px',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                marginBottom: '2rem',
                                marginLeft: 'auto',
                                marginRight: 'auto',
                                backdropFilter: 'blur(4px)',
                            }}
                        >
                            <span style={{ fontSize: '2.25rem', fontWeight: 'bold' }}>W</span>
                        </div>

                        <h1 style={{ fontSize: '2.25rem', fontWeight: 'bold', marginBottom: '1rem' }}>
                            WePOS Solo
                        </h1>
                        <p style={{ fontSize: '1.25rem', color: 'rgba(255, 255, 255, 0.8)', marginBottom: '2rem' }}>
                            Sistem POS Modern untuk Bisnis Anda
                        </p>

                        <div style={{ display: 'flex', flexDirection: 'column', gap: '1rem', textAlign: 'left' }}>
                            <FeatureItem
                                icon="⚡"
                                title="Super Cepat"
                                description="Transaksi dalam hitungan detik"
                            />
                            <FeatureItem
                                icon="📱"
                                title="Multi-Device"
                                description="Akses dari tablet, HP, atau PC"
                            />
                            <FeatureItem
                                icon="🔒"
                                title="Offline-First"
                                description="Tetap berjalan saat internet mati"
                            />
                            <FeatureItem
                                icon="📊"
                                title="Real-time Analytics"
                                description="Pantau bisnis kapan saja"
                            />
                        </div>
                    </div>
                </div>

                {/* Decorative circles */}
                <div
                    style={{
                        position: 'absolute',
                        bottom: '-8rem',
                        left: '-8rem',
                        width: '16rem',
                        height: '16rem',
                        background: 'rgba(255, 255, 255, 0.1)',
                        borderRadius: '50%',
                        filter: 'blur(64px)',
                    }}
                />
                <div
                    style={{
                        position: 'absolute',
                        top: '-8rem',
                        right: '-8rem',
                        width: '16rem',
                        height: '16rem',
                        background: 'rgba(255, 255, 255, 0.1)',
                        borderRadius: '50%',
                        filter: 'blur(64px)',
                    }}
                />
            </div>

            {/* Right Panel - Form */}
            <div
                style={{
                    flex: 1,
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    padding: '2rem',
                }}
            >
                <div style={{ width: '100%', maxWidth: '28rem' }}>
                    {children}
                </div>
            </div>
        </div>
    );
}

interface FeatureItemProps {
    icon: string;
    title: string;
    description: string;
}

function FeatureItem({ icon, title, description }: FeatureItemProps) {
    return (
        <div
            style={{
                display: 'flex',
                alignItems: 'flex-start',
                gap: '1rem',
                padding: '1rem',
                background: 'rgba(255, 255, 255, 0.1)',
                borderRadius: '12px',
                backdropFilter: 'blur(4px)',
            }}
        >
            <span style={{ fontSize: '1.5rem' }}>{icon}</span>
            <div>
                <h3 style={{ fontWeight: '600' }}>{title}</h3>
                <p style={{ fontSize: '0.875rem', color: 'rgba(255, 255, 255, 0.7)' }}>{description}</p>
            </div>
        </div>
    );
}
