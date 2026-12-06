import React, { FormEvent, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Button, Input } from '@/Components/ui';
import { User, Mail, Lock, Eye, EyeOff } from 'lucide-react';

export default function Register() {
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/register', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <GuestLayout>
            <Head title="Register" />

            <div style={{ animation: 'slideUp 0.3s ease-out' }}>
                {/* Mobile Logo - Only shown on small screens */}
                <div
                    className="lg:hidden"
                    style={{ textAlign: 'center', marginBottom: '2rem' }}
                >
                    <div
                        style={{
                            width: '56px',
                            height: '56px',
                            background: 'var(--color-primary-600)',
                            borderRadius: '14px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 1rem auto',
                        }}
                    >
                        <span style={{ fontSize: '1.5rem', fontWeight: 600, color: 'var(--color-on-primary, #fff)' }}>W</span>
                    </div>
                    <h1 style={{ fontSize: '1.5rem', fontWeight: 600, color: 'var(--text-primary)' }}>WePOS Solo</h1>
                </div>

                <div style={{ textAlign: 'center', marginBottom: '2rem' }}>
                    <h2 style={{ fontSize: '1.5rem', fontWeight: 600, marginBottom: '0.5rem', color: 'var(--text-primary)' }}>
                        Buat Akun Baru
                    </h2>
                    <p style={{ color: 'var(--text-muted)' }}>Daftar untuk mulai menggunakan WePOS</p>
                </div>

                <form onSubmit={submit} style={{ display: 'flex', flexDirection: 'column', gap: '1.25rem' }}>
                    <Input
                        label="Nama Lengkap"
                        type="text"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        error={errors.name}
                        placeholder="John Doe"
                        leftAddon={<User size={18} />}
                        autoComplete="name"
                        autoFocus
                    />

                    <Input
                        label="Email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        error={errors.email}
                        placeholder="nama@email.com"
                        leftAddon={<Mail size={18} />}
                        autoComplete="email"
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
                        autoComplete="new-password"
                    />

                    <Input
                        label="Konfirmasi Password"
                        type={showConfirmPassword ? 'text' : 'password'}
                        value={data.password_confirmation}
                        onChange={(e) => setData('password_confirmation', e.target.value)}
                        error={errors.password_confirmation}
                        placeholder="••••••••"
                        leftAddon={<Lock size={18} />}
                        rightAddon={
                            <button
                                type="button"
                                onClick={() => setShowConfirmPassword(!showConfirmPassword)}
                                style={{
                                    color: '#9ca3af',
                                    background: 'none',
                                    border: 'none',
                                    cursor: 'pointer',
                                    padding: 0,
                                }}
                            >
                                {showConfirmPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                            </button>
                        }
                        autoComplete="new-password"
                    />

                    <Button
                        type="submit"
                        className="w-full"
                        size="lg"
                        isLoading={processing}
                    >
                        Daftar
                    </Button>
                </form>

                <div style={{ marginTop: '2rem', textAlign: 'center' }}>
                    <p style={{ fontSize: '0.875rem', color: 'var(--text-muted)' }}>
                        Sudah punya akun?{' '}
                        <Link href="/login" style={{ color: 'var(--color-primary-500)', fontWeight: 500 }}>
                            Masuk
                        </Link>
                    </p>
                </div>
            </div>
        </GuestLayout>
    );
}
