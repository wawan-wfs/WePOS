import React from 'react';
import { Head, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Button, Checkbox, useToast } from '@/Components/ui';
import { Palette, Moon, Sun, Monitor } from 'lucide-react';

interface AppearanceProps {
    store: any;
    settings: any;
}

export default function Appearance({ store, settings }: AppearanceProps) {
    const toast = useToast();
    const { data, setData, put, processing } = useForm({
        theme: settings.appearance?.theme || 'dark',
        primary_color: settings.appearance?.primary_color || '#6366f1',
        sidebar_compact: settings.appearance?.sidebar_compact || false,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/settings/appearance', {
            onSuccess: () => toast.success('Pengaturan tampilan berhasil disimpan'),
            onError: () => toast.error('Gagal menyimpan pengaturan'),
        });
    };

    const themes = [
        { value: 'dark', label: 'Gelap', icon: Moon, description: 'Tema gelap untuk penggunaan malam hari' },
        { value: 'light', label: 'Terang', icon: Sun, description: 'Tema terang untuk penggunaan siang hari' },
        { value: 'auto', label: 'Otomatis', icon: Monitor, description: 'Ikuti pengaturan sistem' },
    ];

    const colors = [
        { value: '#6366f1', label: 'Indigo' },
        { value: '#8b5cf6', label: 'Purple' },
        { value: '#ec4899', label: 'Pink' },
        { value: '#ef4444', label: 'Red' },
        { value: '#f59e0b', label: 'Amber' },
        { value: '#10b981', label: 'Emerald' },
        { value: '#3b82f6', label: 'Blue' },
        { value: '#06b6d4', label: 'Cyan' },
    ];

    return (
        <AuthenticatedLayout
            title="Tampilan"
            header={
                <div>
                    <h1 className="page-title">Pengaturan Tampilan</h1>
                    <p className="page-subtitle">Kustomisasi tampilan aplikasi</p>
                </div>
            }
        >
            <Head title="Pengaturan Tampilan" />

            <form onSubmit={handleSubmit} className="space-y-6">
                {/* Theme Selection */}
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <div className="flex items-center gap-2">
                                <Palette size={20} />
                                Tema Aplikasi
                            </div>
                        </CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            {themes.map((theme) => (
                                <div
                                    key={theme.value}
                                    onClick={() => setData('theme', theme.value)}
                                    style={{
                                        padding: '20px',
                                        borderRadius: '12px',
                                        border: data.theme === theme.value
                                            ? '2px solid var(--color-primary)'
                                            : '2px solid var(--border-color)',
                                        background: data.theme === theme.value
                                            ? 'rgba(99, 102, 241, 0.1)'
                                            : 'var(--bg-secondary)',
                                        cursor: 'pointer',
                                        transition: 'all 0.2s',
                                    }}
                                >
                                    <div className="flex items-center gap-3 mb-2">
                                        <theme.icon size={24} style={{ color: 'var(--color-primary)' }} />
                                        <span className="font-semibold">{theme.label}</span>
                                    </div>
                                    <p className="text-sm text-muted">{theme.description}</p>
                                </div>
                            ))}
                        </div>
                    </CardBody>
                </Card>

                {/* Primary Color */}
                <Card>
                    <CardHeader>
                        <CardTitle>Warna Utama</CardTitle>
                    </CardHeader>
                    <CardBody>
                        <div className="flex flex-wrap gap-3">
                            {colors.map((color) => (
                                <button
                                    key={color.value}
                                    type="button"
                                    onClick={() => setData('primary_color', color.value)}
                                    style={{
                                        width: '48px',
                                        height: '48px',
                                        borderRadius: '12px',
                                        background: color.value,
                                        border: data.primary_color === color.value
                                            ? '3px solid white'
                                            : '3px solid transparent',
                                        boxShadow: data.primary_color === color.value
                                            ? `0 0 0 2px ${color.value}`
                                            : 'none',
                                        cursor: 'pointer',
                                        transition: 'all 0.2s',
                                    }}
                                    title={color.label}
                                />
                            ))}
                        </div>
                    </CardBody>
                </Card>

                {/* Other Settings */}
                <Card>
                    <CardHeader>
                        <CardTitle>Pengaturan Lainnya</CardTitle>
                    </CardHeader>
                    <CardBody>
                        <Checkbox
                            label="Sidebar Kompak"
                            checked={data.sidebar_compact}
                            onChange={(e) => setData('sidebar_compact', e.target.checked)}
                        />
                        <p className="text-sm text-muted mt-1 ml-6">
                            Tampilkan sidebar dalam mode kompak dengan ikon saja
                        </p>
                    </CardBody>
                </Card>

                <div className="flex justify-end">
                    <Button type="submit" isLoading={processing}>
                        Simpan Perubahan
                    </Button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
