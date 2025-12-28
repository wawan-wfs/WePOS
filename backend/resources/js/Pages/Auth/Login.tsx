import React, { FormEvent, useState } from 'react';
import { Head, useForm, router } from '@inertiajs/react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Button, Input, Checkbox } from '@/Components/ui';
import { Mail, Lock, Eye, EyeOff, Crown, Briefcase, CreditCard } from 'lucide-react';

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

// Demo accounts for quick login
const demoAccounts = [
    {
        role: 'Owner',
        email: 'owner@wepos.test',
        password: 'password',
        icon: Crown,
        color: '#f59e0b',
        bgColor: 'rgba(245, 158, 11, 0.15)',
        description: 'Akses penuh ke semua fitur',
    },
    {
        role: 'Manager',
        email: 'manager@wepos.test',
        password: 'password',
        icon: Briefcase,
        color: '#6366f1',
        bgColor: 'rgba(99, 102, 241, 0.15)',
        description: 'Kelola operasional harian',
    },
    {
        role: 'Cashier',
        email: 'cashier@wepos.test',
        password: 'password',
        icon: CreditCard,
        color: '#10b981',
        bgColor: 'rgba(16, 185, 129, 0.15)',
        description: 'Akses POS & transaksi',
    },
];

export default function Login({ status, canResetPassword }: LoginProps) {
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    const handleDemoLogin = (email: string, password: string) => {
        // Show the credentials in the form first
        setData({
            email,
            password,
            remember: true,
        });

        // Use router.post directly with the credentials
        router.post('/login', {
            email,
            password,
            remember: true,
        }, {
            onFinish: () => reset('password'),
        });
    };

    return (
        <GuestLayout>
            <Head title="Login" />

            <div style={{ animation: 'slideUp 0.3s ease-out' }}>
                {/* Mobile Logo - Only shown on small screens */}
                <div
                    className="lg:hidden"
                    style={{ textAlign: 'center', marginBottom: '2rem' }}
                >
                    <div
                        style={{
                            width: '64px',
                            height: '64px',
                            background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                            borderRadius: '16px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 1rem auto',
                        }}
                    >
                        <span style={{ fontSize: '1.5rem', fontWeight: 'bold', color: 'white' }}>W</span>
                    </div>
                    <h1 style={{ fontSize: '1.5rem', fontWeight: 'bold', color: 'white' }}>WePOS Solo</h1>
                </div>

                <div style={{ textAlign: 'center', marginBottom: '2rem' }}>
                    <h2 style={{ fontSize: '1.5rem', fontWeight: 'bold', marginBottom: '0.5rem', color: 'white' }}>
                        Selamat Datang!
                    </h2>
                    <p style={{ color: '#9ca3af' }}>Masuk ke akun Anda untuk melanjutkan</p>
                </div>

                {status && (
                    <div
                        style={{
                            marginBottom: '1rem',
                            padding: '1rem',
                            background: 'rgba(16, 185, 129, 0.15)',
                            color: '#10b981',
                            borderRadius: '8px',
                            fontSize: '0.875rem',
                        }}
                    >
                        {status}
                    </div>
                )}

                <form onSubmit={submit} style={{ display: 'flex', flexDirection: 'column', gap: '1.25rem' }}>
                    <Input
                        label="Email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        error={errors.email}
                        placeholder="nama@email.com"
                        leftAddon={<Mail size={18} />}
                        autoComplete="email"
                        autoFocus
                    />

                    <div style={{ position: 'relative' }}>
                        <Input
                            label="Password"
                            type={showPassword ? 'text' : 'password'}
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            error={errors.password}
                            placeholder="••••••••"
                            leftAddon={<Lock size={18} />}
                            rightAddon={
                                <button
                                    type="button"
                                    onClick={() => setShowPassword(!showPassword)}
                                    style={{
                                        color: '#9ca3af',
                                        background: 'none',
                                        border: 'none',
                                        cursor: 'pointer',
                                        padding: 0,
                                    }}
                                >
                                    {showPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                                </button>
                            }
                            autoComplete="current-password"
                        />
                    </div>

                    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                        <Checkbox
                            label="Ingat saya"
                            checked={data.remember}
                            onChange={(e) => setData('remember', e.target.checked)}
                        />
                    </div>

                    <Button
                        type="submit"
                        className="w-full"
                        size="lg"
                        isLoading={processing}
                    >
                        Masuk
                    </Button>
                </form>

                {/* Demo Quick Login Buttons */}
                <div
                    style={{
                        marginTop: '2rem',
                        padding: '1.25rem',
                        background: 'rgba(30, 41, 59, 0.8)',
                        borderRadius: '12px',
                        border: '1px solid rgba(99, 102, 241, 0.3)',
                    }}
                >
                    <p style={{
                        fontSize: '0.75rem',
                        color: '#9ca3af',
                        marginBottom: '1rem',
                        textAlign: 'center',
                        textTransform: 'uppercase',
                        letterSpacing: '0.05em',
                    }}>
                        Login Cepat Demo
                    </p>
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '0.75rem' }}>
                        {demoAccounts.map((account) => {
                            const IconComponent = account.icon;
                            return (
                                <button
                                    key={account.role}
                                    type="button"
                                    onClick={() => handleDemoLogin(account.email, account.password)}
                                    disabled={processing}
                                    style={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: '1rem',
                                        padding: '0.875rem 1rem',
                                        background: account.bgColor,
                                        border: `1px solid ${account.color}30`,
                                        borderRadius: '10px',
                                        cursor: processing ? 'not-allowed' : 'pointer',
                                        transition: 'all 0.2s ease',
                                        opacity: processing ? 0.7 : 1,
                                        width: '100%',
                                        textAlign: 'left',
                                    }}
                                    onMouseEnter={(e) => {
                                        if (!processing) {
                                            e.currentTarget.style.transform = 'translateX(4px)';
                                            e.currentTarget.style.borderColor = account.color;
                                        }
                                    }}
                                    onMouseLeave={(e) => {
                                        e.currentTarget.style.transform = 'translateX(0)';
                                        e.currentTarget.style.borderColor = `${account.color}30`;
                                    }}
                                >
                                    <div
                                        style={{
                                            width: '40px',
                                            height: '40px',
                                            borderRadius: '10px',
                                            background: account.color,
                                            display: 'flex',
                                            alignItems: 'center',
                                            justifyContent: 'center',
                                            flexShrink: 0,
                                        }}
                                    >
                                        <IconComponent size={20} color="white" />
                                    </div>
                                    <div style={{ flex: 1 }}>
                                        <p style={{
                                            fontWeight: '600',
                                            color: 'white',
                                            fontSize: '0.9375rem',
                                            marginBottom: '2px',
                                        }}>
                                            Login sebagai {account.role}
                                        </p>
                                        <p style={{
                                            fontSize: '0.75rem',
                                            color: '#9ca3af',
                                        }}>
                                            {account.description}
                                        </p>
                                    </div>
                                    <div
                                        style={{
                                            color: account.color,
                                            fontSize: '1.25rem',
                                        }}
                                    >
                                        →
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </div>
            </div>
        </GuestLayout>
    );
}
