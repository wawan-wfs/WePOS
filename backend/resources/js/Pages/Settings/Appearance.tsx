import React, { useEffect } from 'react';
import { Head, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import { SaveBar } from '@/Components/SaveBar';
import { Button, Card, CardBody, CardHeader, CardTitle, Switch, cn } from '@/Components/ui';
import { Check, Monitor, Moon, Palette, PanelLeftClose, Sun } from 'lucide-react';
import { ACCENT_PRESETS, DEFAULT_ACCENT, applyAccent, isHex } from '@/lib/appearance';
import { applyDefaultTheme, clearUserThemeOverride, useTheme } from '@/hooks/useTheme';
import type { Store } from '@/types';

interface AppearanceProps {
    store: Store;
    settings: { appearance?: { theme?: 'dark' | 'light' | 'auto'; primary_color?: string; sidebar_compact?: boolean } };
}

const themes = [
    { value: 'dark' as const, label: 'Gelap', icon: Moon, hint: 'Nyaman di outlet remang atau malam hari' },
    { value: 'light' as const, label: 'Terang', icon: Sun, hint: 'Kontras tinggi di ruangan terang' },
    { value: 'auto' as const, label: 'Otomatis', icon: Monitor, hint: 'Mengikuti pengaturan perangkat' },
];

export default function Appearance({ settings }: AppearanceProps) {
    const a = settings.appearance ?? {};
    const form = useForm({
        theme: a.theme ?? 'dark',
        primary_color: a.primary_color ?? DEFAULT_ACCENT,
        sidebar_compact: a.sidebar_compact ?? false,
    });
    const { data, setData } = form;
    const { setTheme } = useTheme();

    const previewTheme = (pref: 'dark' | 'light' | 'auto') => {
        setData('theme', pref);
        if (pref === 'auto') {
            clearUserThemeOverride();
            applyDefaultTheme('auto');
        } else {
            setTheme(pref);
        }
    };

    // Preview the accent live; restore the saved one if the user leaves without saving
    useEffect(() => {
        applyAccent(data.primary_color);
    }, [data.primary_color]);
    useEffect(() => () => applyAccent(a.primary_color), [a.primary_color]);

    const save = () =>
        form.put('/settings/appearance', {
            preserveScroll: true,
            onSuccess: () => {
                if (data.theme === 'auto') {
                    clearUserThemeOverride();
                    applyDefaultTheme('auto');
                } else {
                    setTheme(data.theme);
                }
            },
        });

    return (
        <SettingsLayout title="Tampilan" subtitle="Warna aksen dan tema bawaan toko" icon={<Palette size={24} />}>
            <Head title="Tampilan" />

            <Card>
                <CardHeader>
                    <CardTitle>Tema bawaan</CardTitle>
                </CardHeader>
                <CardBody>
                    <div className="theme-choices">
                        {themes.map((t) => {
                            const Icon = t.icon;
                            const active = data.theme === t.value;
                            return (
                                <button key={t.value} type="button" className={cn('theme-choice', active && 'is-active')} onClick={() => previewTheme(t.value)} aria-pressed={active}>
                                    <span className={cn('theme-swatch', `is-${t.value}`)}>
                                        <i />
                                        <i />
                                        <i />
                                    </span>
                                    <strong>
                                        <Icon size={15} /> {t.label}
                                    </strong>
                                    <small>{t.hint}</small>
                                    {active && (
                                        <span className="theme-check">
                                            <Check size={13} />
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                    <p className="text-xs text-muted" style={{ marginTop: 12 }}>
                        Ini hanya tema awal. Setiap pengguna tetap bisa memilih tema sendiri lewat tombol matahari/bulan di header, dan pilihannya diutamakan.
                    </p>
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Warna aksen</CardTitle>
                    <Button size="sm" variant="ghost" onClick={() => setData('primary_color', DEFAULT_ACCENT)} disabled={data.primary_color.toLowerCase() === DEFAULT_ACCENT}>
                        Kembalikan bawaan
                    </Button>
                </CardHeader>
                <CardBody>
                    <div className="accent-grid">
                        {ACCENT_PRESETS.map((c) => {
                            const active = data.primary_color.toLowerCase() === c.value;
                            return (
                                <button key={c.value} type="button" className={cn('accent-dot', active && 'is-active')} style={{ ['--c' as string]: c.value } as React.CSSProperties} onClick={() => setData('primary_color', c.value)} aria-label={c.label} aria-pressed={active} title={c.label}>
                                    {active && <Check size={16} />}
                                </button>
                            );
                        })}
                        <label className={cn('accent-dot is-custom', !ACCENT_PRESETS.some((c) => c.value === data.primary_color.toLowerCase()) && 'is-active')} style={{ ['--c' as string]: data.primary_color } as React.CSSProperties} title="Warna kustom">
                            <input type="color" value={isHex(data.primary_color) ? data.primary_color : DEFAULT_ACCENT} onChange={(e) => setData('primary_color', e.target.value)} aria-label="Pilih warna kustom" />
                            <Palette size={15} />
                        </label>
                    </div>
                    <div className="accent-preview">
                        <Button size="sm">Tombol utama</Button>
                        <Button size="sm" variant="secondary">
                            Sekunder
                        </Button>
                        <span className="accent-chip">Badge</span>
                        <span className="accent-bar">
                            <i />
                        </span>
                    </div>
                </CardBody>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>
                        <PanelLeftClose size={18} className="title-icon" /> Sidebar
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <Switch checked={data.sidebar_compact} onChange={(v) => setData('sidebar_compact', v)} label="Mulai dengan sidebar ringkas" description="Hanya ikon yang tampil. Pengguna bisa melebarkannya kapan saja (Ctrl/⌘ + B)." />
                </CardBody>
            </Card>

            <SaveBar dirty={form.isDirty} processing={form.processing} onSave={save} onReset={() => form.reset()} />
        </SettingsLayout>
    );
}
