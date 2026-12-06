import React, { FormEvent, useEffect, useState } from 'react';
import { Head, useForm, router } from '@inertiajs/react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Button, Input, Checkbox, cn } from '@/Components/ui';
import { Mail, Lock, Eye, EyeOff, Crown, Briefcase, CreditCard, ArrowRight } from 'lucide-react';

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
    demo?: boolean;
}

// Quick-login accounts — only offered when the server runs in demo mode (APP_DEMO)
const demoAccounts = [
    { role: 'Owner', email: 'owner@wepos.test', icon: Crown, tone: 'warning', description: 'Akses penuh ke semua fitur' },
    { role: 'Manager', email: 'manager@wepos.test', icon: Briefcase, tone: 'primary', description: 'Kelola operasional harian' },
    { role: 'Cashier', email: 'cashier@wepos.test', icon: CreditCard, tone: 'success', description: 'Akses POS & transaksi' },
] as const;

export default function Login({ status, demo }: LoginProps) {
    const [showPassword, setShowPassword] = useState(false);
    const [shakeKey, setShakeKey] = useState(0);
    const [demoBusy, setDemoBusy] = useState<string | null>(null);

    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    // Shake the card whenever a new error arrives
    useEffect(() => {
        if (errors.email || errors.password) setShakeKey((k) => k + 1);
    }, [errors.email, errors.password]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/login', { onFinish: () => reset('password') });
    };

    const demoLogin = (email: string) => {
        setDemoBusy(email);
        router.post('/login', { email, password: 'password', remember: true }, { onFinish: () => setDemoBusy(null) });
    };

    return (
        <GuestLayout>
            <Head title="Masuk" />

            <div key={shakeKey} className={cn(shakeKey > 0 && 'anim-shake')}>
                <div className="auth-heading">
                    <h2>Masuk ke akun Anda</h2>
                    <p>Gunakan email dan password untuk mengakses outlet</p>
                </div>

                {status && <div className="auth-status anim-fade-down">{status}</div>}

                <form onSubmit={submit} className="auth-form">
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

                    <Input
                        label="Password"
                        type={showPassword ? 'text' : 'password'}
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        error={errors.password}
                        placeholder="••••••••"
                        leftAddon={<Lock size={18} />}
                        rightAddon={
                            <button type="button" className="input-clear" onClick={() => setShowPassword((s) => !s)} aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}>
                                {showPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                            </button>
                        }
                        autoComplete="current-password"
                    />

                    <Checkbox label="Ingat saya" checked={data.remember} onChange={(e) => setData('remember', e.target.checked)} />

                    <Button type="submit" className="w-full" size="lg" isLoading={processing} rightIcon={<ArrowRight size={18} />}>
                        Masuk
                    </Button>
                </form>

                {demo && (
                    <div className="auth-demo">
                        <p className="auth-demo-title">
                            <span /> Login cepat demo <span />
                        </p>
                        <div className="auth-demo-list">
                            {demoAccounts.map((a, i) => {
                                const Icon = a.icon;
                                return (
                                    <button
                                        key={a.role}
                                        type="button"
                                        className={cn('auth-demo-item', `tone-${a.tone}`)}
                                        style={{ animationDelay: `${300 + i * 80}ms` }}
                                        onClick={() => demoLogin(a.email)}
                                        disabled={processing || demoBusy !== null}
                                    >
                                        <span className="auth-demo-icon">
                                            <Icon size={18} />
                                        </span>
                                        <span className="auth-demo-text">
                                            <strong>{a.role}</strong>
                                            <small>{a.description}</small>
                                        </span>
                                        <ArrowRight size={18} className="auth-demo-arrow" />
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>
        </GuestLayout>
    );
}
