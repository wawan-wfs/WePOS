import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { apiRequest } from '@/lib/api';
import { useTheme } from '@/hooks/useTheme';
import { formatDateTime } from '@/lib/format';
import {
    ArrowLeft,
    Camera,
    CameraOff,
    CheckCircle2,
    Clock,
    Delete,
    Fingerprint,
    KeyRound,
    LogIn,
    LogOut,
    Moon,
    RefreshCw,
    ScanFace,
    ShieldCheck,
    Sun,
    UserCheck,
    UserPlus,
    AlertCircle,
} from 'lucide-react';

interface StaffMember {
    id: number;
    name: string;
    has_pin: boolean;
    has_face: boolean;
    face_photo: string | null;
    is_clocked_in: boolean;
}

interface AttendanceRecord {
    id: number;
    user_id: number;
    user_name: string;
    clock_in_at: string | null;
    clock_out_at: string | null;
    duration_minutes: number | null;
    method: string;
    match_score: number | null;
    photo_path: string | null;
    notes: string | null;
}

interface KioskProps {
    staffList: StaffMember[];
    recentRecords: AttendanceRecord[];
    canManageUsers: boolean;
}

type KioskTab = 'face' | 'pin' | 'enroll';

interface FeedbackState {
    type: 'success' | 'error';
    title: string;
    detail: string;
    score?: number | null;
}

/**
 * Extracts a normalized 256-dimensional visual descriptor (16x16 luma grid)
 * and a compressed JPEG snapshot from a video element center crop.
 */
function captureVideoFeatures(video: HTMLVideoElement): { descriptor: number[]; photo: string } | null {
    if (video.readyState < 2 || video.videoWidth === 0 || video.videoHeight === 0) {
        return null;
    }

    const vw = video.videoWidth;
    const vh = video.videoHeight;
    const size = Math.min(vw, vh);
    const sx = (vw - size) / 2;
    const sy = (vh - size) / 2;

    const featureCanvas = document.createElement('canvas');
    featureCanvas.width = 16;
    featureCanvas.height = 16;
    const fCtx = featureCanvas.getContext('2d');
    if (!fCtx) return null;

    fCtx.drawImage(video, sx, sy, size, size, 0, 0, 16, 16);
    const pixels = fCtx.getImageData(0, 0, 16, 16).data;

    const raw: number[] = [];
    for (let i = 0; i < pixels.length; i += 4) {
        const luma = 0.299 * pixels[i] + 0.587 * pixels[i + 1] + 0.114 * pixels[i + 2];
        raw.push(luma / 255);
    }

    const mean = raw.reduce((sum, v) => sum + v, 0) / raw.length;
    const centered = raw.map((v) => v - mean);
    const norm = Math.sqrt(centered.reduce((sum, v) => sum + v * v, 0)) || 1;
    const descriptor = centered.map((v) => Number((v / norm).toFixed(5)));

    const photoCanvas = document.createElement('canvas');
    photoCanvas.width = 320;
    photoCanvas.height = 320;
    const pCtx = photoCanvas.getContext('2d');
    let photo = '';
    if (pCtx) {
        pCtx.drawImage(video, sx, sy, size, size, 0, 0, 320, 320);
        photo = photoCanvas.toDataURL('image/jpeg', 0.8);
    }

    return { descriptor, photo };
}

export default function AttendanceKiosk({ staffList, recentRecords, canManageUsers }: KioskProps) {
    const { isDark, toggleTheme } = useTheme();
    const [tab, setTab] = useState<KioskTab>('face');
    const [now, setNow] = useState(() => new Date());

    // Camera state
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const [cameraStatus, setCameraStatus] = useState<'initializing' | 'ready' | 'unavailable'>('initializing');
    const [cameraMessage, setCameraMessage] = useState('');

    // Form & selection states
    const [selectedStaffId, setSelectedStaffId] = useState<number | null>(() => staffList[0]?.id ?? null);
    const [pin, setPin] = useState('');
    const [enrollPin, setEnrollPin] = useState('');
    const [notes, setNotes] = useState('');
    const [busy, setBusy] = useState(false);
    const [feedback, setFeedback] = useState<FeedbackState | null>(null);

    // Live clock
    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 1000);
        return () => window.clearInterval(timer);
    }, []);

    const stopCamera = useCallback(() => {
        if (streamRef.current) {
            streamRef.current.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        }
        if (videoRef.current) {
            videoRef.current.srcObject = null;
        }
    }, []);

    const startCamera = useCallback(async () => {
        if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            setCameraStatus('unavailable');
            setCameraMessage('Browser atau perangkat tidak mendukung akses kamera.');
            return;
        }

        setCameraStatus('initializing');
        setCameraMessage('');

        try {
            const mediaPromise = navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
                audio: false,
            });
            const timeoutPromise = new Promise<never>((_, reject) => {
                window.setTimeout(() => reject(new Error('camera-timeout')), 3500);
            });
            const stream = await Promise.race([mediaPromise, timeoutPromise]);
            streamRef.current = stream;
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play().catch(() => undefined);
            }
            setCameraStatus('ready');
        } catch {
            setCameraStatus('unavailable');
            setCameraMessage('Izin kamera belum aktif. Anda dapat memilih nama staf langsung atau beralih ke PIN 6 digit.');
        }
    }, []);

    useEffect(() => {
        if (tab === 'face' || tab === 'enroll') {
            void startCamera();
        } else {
            stopCamera();
        }
        return () => stopCamera();
    }, [tab, startCamera, stopCamera]);

    const refreshData = () => {
        router.reload({ only: ['staffList', 'recentRecords'] });
    };

    const handleFaceClock = async (mode: 'in' | 'out') => {
        if (busy) return;
        setBusy(true);
        setFeedback(null);

        const captured = cameraStatus === 'ready' && videoRef.current ? captureVideoFeatures(videoRef.current) : null;

        if (!captured && !selectedStaffId) {
            setBusy(false);
            setFeedback({
                type: 'error',
                title: 'Pilih staf atau aktifkan kamera',
                detail: 'Kamera belum aktif. Pilih staf pada daftar atau gunakan tab PIN 6 digit.',
            });
            return;
        }

        const payload: Record<string, unknown> = {
            mode,
            notes: notes.trim() || null,
        };

        if (captured) {
            payload.descriptor = captured.descriptor;
            if (captured.photo) {
                payload.photo = captured.photo;
            }
            // Fallback employee_id only if user explicitly wants to check against selected staff?
            // Keeping descriptor primary so face matching works automatically when camera is live.
        } else if (selectedStaffId) {
            payload.employee_id = selectedStaffId;
            payload.match_score = 1;
        }

        const res = await apiRequest<{
            staff?: { id: number; name: string };
            match_score?: number | null;
            message?: string;
        }>('/attendance/face', 'POST', payload);

        if (res.ok) {
            setNotes('');
            setFeedback({
                type: 'success',
                title: mode === 'in' ? 'Clock-In Wajah Berhasil' : 'Clock-Out Wajah Berhasil',
                detail: res.data.message || `Presensi ${res.data.staff?.name ?? 'staf'} tercatat.`,
                score: res.data.match_score ?? null,
            });
            refreshData();
        } else {
            // If descriptor match failed on live camera but staff was explicitly chosen and had no match, surface clearly
            setFeedback({
                type: 'error',
                title: 'Verifikasi Wajah Gagal',
                detail: res.error || 'Wajah belum dikenali. Daftarkan wajah terlebih dahulu atau gunakan PIN 6 digit.',
            });
        }
        setBusy(false);
    };

    const handlePinClock = async (mode: 'in' | 'out') => {
        if (busy || pin.length !== 6) {
            setFeedback({
                type: 'error',
                title: 'PIN Belum Lengkap',
                detail: 'Masukkan tepat 6 digit PIN karyawan sebelum absen.',
            });
            return;
        }

        setBusy(true);
        setFeedback(null);

        const res = await apiRequest<{ message?: string }>('/attendance/clock', 'POST', {
            pin,
            mode,
            notes: notes.trim() || null,
        });

        if (res.ok) {
            setPin('');
            setNotes('');
            setFeedback({
                type: 'success',
                title: mode === 'in' ? 'Clock-In PIN Berhasil' : 'Clock-Out PIN Berhasil',
                detail: res.data.message || 'Presensi PIN tersimpan.',
            });
            refreshData();
        } else {
            setFeedback({
                type: 'error',
                title: 'PIN Ditolak',
                detail: res.error || 'PIN 6 digit tidak valid atau status shift bertentangan.',
            });
        }
        setBusy(false);
    };

    const handleEnrollFace = async () => {
        if (busy) return;
        setBusy(true);
        setFeedback(null);

        const captured = cameraStatus === 'ready' && videoRef.current ? captureVideoFeatures(videoRef.current) : null;
        if (!captured) {
            setBusy(false);
            setFeedback({
                type: 'error',
                title: 'Kamera Diperlukan untuk Daftar Wajah',
                detail: 'Aktifkan kamera perangkat terlebih dahulu untuk mengambil sampel wajah staf.',
            });
            return;
        }

        const payload: Record<string, unknown> = {
            descriptor: captured.descriptor,
            photo: captured.photo || null,
        };
        if (canManageUsers && selectedStaffId) {
            payload.user_id = selectedStaffId;
        } else if (enrollPin.length === 6) {
            payload.pin = enrollPin;
        } else {
            setBusy(false);
            setFeedback({
                type: 'error',
                title: 'Identitas Staf Dibutuhkan',
                detail: 'Pilih staf atau masukkan 6 digit PIN staf untuk menautkan wajah.',
            });
            return;
        }

        const res = await apiRequest<{ message?: string; staff?: { name: string } }>('/attendance/enroll-face', 'POST', payload);

        if (res.ok) {
            setEnrollPin('');
            setFeedback({
                type: 'success',
                title: 'Wajah Terdaftar',
                detail: res.data.message || 'Template wajah staf siap dipakai untuk kiosk & mobile.',
            });
            refreshData();
        } else {
            setFeedback({
                type: 'error',
                title: 'Gagal Mendaftarkan Wajah',
                detail: res.error || 'Periksa kembali PIN atau staf yang dipilih.',
            });
        }
        setBusy(false);
    };

    const appendDigit = (digit: string) => {
        if (pin.length < 6) {
            setPin((prev) => `${prev}${digit}`);
        }
    };

    const formattedTime = now.toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });

    const formattedDate = now.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

    const clockedInCount = staffList.filter((s) => s.is_clocked_in).length;
    const enrolledFaceCount = staffList.filter((s) => s.has_face).length;

    return (
        <div
            className="min-h-screen transition-colors"
            style={{ background: 'var(--bg-primary)', color: 'var(--text-primary)' }}
        >
            <Head title="Kiosk Presensi & Face Recognition" />

            {/* Top Kiosk Bar */}
            <header
                className="sticky top-0 z-20 border-b backdrop-blur-md"
                style={{
                    background: 'var(--bg-secondary)',
                    borderColor: 'var(--border-color)',
                }}
            >
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-3 sm:px-6">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/attendance"
                            className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition-colors hover:opacity-90"
                            style={{
                                background: 'var(--bg-tertiary)',
                                borderColor: 'var(--border-color)',
                                color: 'var(--text-primary)',
                            }}
                        >
                            <ArrowLeft size={16} />
                            <span className="hidden sm:inline">Kelola Absensi</span>
                        </Link>
                        <div>
                            <div className="flex items-center gap-2">
                                <ScanFace size={20} style={{ color: 'var(--color-primary-500)' }} />
                                <h1 className="text-base font-bold sm:text-lg">Kiosk Presensi WePOS</h1>
                            </div>
                            <p className="text-xs" style={{ color: 'var(--text-muted)' }}>
                                {formattedDate} • {clockedInCount}/{staffList.length} bertugas • {enrolledFaceCount} wajah terdaftar
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        <div
                            className="rounded-lg border px-3.5 py-1.5 text-right tabular-nums"
                            style={{
                                background: 'var(--bg-tertiary)',
                                borderColor: 'var(--border-color)',
                            }}
                        >
                            <div className="text-lg font-bold tracking-tight">{formattedTime}</div>
                        </div>
                        <button
                            type="button"
                            onClick={toggleTheme}
                            aria-label="Ubah tema"
                            className="inline-flex h-10 w-10 items-center justify-center rounded-lg border transition-colors"
                            style={{
                                background: 'var(--bg-tertiary)',
                                borderColor: 'var(--border-color)',
                                color: 'var(--text-primary)',
                            }}
                        >
                            {isDark ? <Sun size={18} /> : <Moon size={18} />}
                        </button>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-7xl px-4 py-6 sm:px-6">
                {/* Mode Tabs */}
                <div className="mb-6 flex flex-wrap gap-2">
                    {(
                        [
                            { id: 'face', label: 'Absen Wajah', icon: <ScanFace size={17} /> },
                            { id: 'pin', label: 'PIN 6 Digit', icon: <KeyRound size={17} /> },
                            { id: 'enroll', label: 'Daftar Wajah', icon: <UserPlus size={17} /> },
                        ] as const
                    ).map((item) => {
                        const active = tab === item.id;
                        return (
                            <button
                                key={item.id}
                                type="button"
                                onClick={() => {
                                    setTab(item.id);
                                    setFeedback(null);
                                }}
                                className="inline-flex items-center gap-2 rounded-xl border px-4 py-2.5 text-sm font-semibold transition-all"
                                style={{
                                    background: active ? 'var(--color-primary-600)' : 'var(--bg-secondary)',
                                    borderColor: active ? 'var(--color-primary-500)' : 'var(--border-color)',
                                    color: active ? '#ffffff' : 'var(--text-secondary)',
                                }}
                            >
                                {item.icon}
                                {item.label}
                            </button>
                        );
                    })}
                </div>

                {feedback && (
                    <div
                        className="mb-6 flex items-start gap-3 rounded-xl border px-4 py-3.5"
                        role="status"
                        style={{
                            background:
                                feedback.type === 'success'
                                    ? 'color-mix(in srgb, var(--color-success-500) 12%, var(--bg-secondary))'
                                    : 'color-mix(in srgb, var(--color-danger-500) 12%, var(--bg-secondary))',
                            borderColor:
                                feedback.type === 'success' ? 'var(--color-success-500)' : 'var(--color-danger-500)',
                        }}
                    >
                        {feedback.type === 'success' ? (
                            <CheckCircle2 size={20} className="mt-0.5 shrink-0" style={{ color: 'var(--color-success-500)' }} />
                        ) : (
                            <AlertCircle size={20} className="mt-0.5 shrink-0" style={{ color: 'var(--color-danger-500)' }} />
                        )}
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <strong className="text-sm font-semibold">{feedback.title}</strong>
                                {typeof feedback.score === 'number' && (
                                    <span
                                        className="rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums"
                                        style={{
                                            background: 'var(--color-primary-600)',
                                            color: '#ffffff',
                                        }}
                                    >
                                        Kecocokan {Math.round(feedback.score * 100)}%
                                    </span>
                                )}
                            </div>
                            <p className="mt-0.5 text-sm" style={{ color: 'var(--text-secondary)' }}>
                                {feedback.detail}
                            </p>
                        </div>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    {/* Left Stage: Active Terminal */}
                    <section
                        className="rounded-2xl border p-5 sm:p-6 lg:col-span-7"
                        style={{
                            background: 'var(--bg-secondary)',
                            borderColor: 'var(--border-color)',
                        }}
                    >
                        {(tab === 'face' || tab === 'enroll') && (
                            <div className="space-y-5">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <h2 className="text-lg font-bold">
                                            {tab === 'face' ? 'Pemindaian Wajah Otomatis' : 'Registrasi Wajah Karyawan'}
                                        </h2>
                                        <p className="text-xs" style={{ color: 'var(--text-muted)' }}>
                                            {tab === 'face'
                                                ? 'Hadapkan wajah ke kamera lalu tekan Masuk atau Keluar.'
                                                : 'Pilih karyawan atau masukkan PIN 6 digit lalu ambil foto wajah.'}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span
                                            className="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium"
                                            style={{
                                                background: 'var(--bg-tertiary)',
                                                borderColor: 'var(--border-color)',
                                                color:
                                                    cameraStatus === 'ready'
                                                        ? 'var(--color-success-500)'
                                                        : 'var(--text-muted)',
                                            }}
                                        >
                                            {cameraStatus === 'ready' ? <Camera size={13} /> : <CameraOff size={13} />}
                                            {cameraStatus === 'ready'
                                                ? 'Kamera Aktif'
                                                : cameraStatus === 'initializing'
                                                  ? 'Menyiapkan Kamera...'
                                                  : 'Kamera Tidak Tersedia'}
                                        </span>
                                        {cameraStatus === 'unavailable' && (
                                            <button
                                                type="button"
                                                onClick={() => void startCamera()}
                                                className="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-medium"
                                                style={{
                                                    background: 'var(--bg-tertiary)',
                                                    borderColor: 'var(--border-color)',
                                                }}
                                            >
                                                <RefreshCw size={12} /> Coba Lagi
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {/* Camera Viewport */}
                                <div
                                    className="relative aspect-video w-full overflow-hidden rounded-2xl border"
                                    style={{
                                        background: 'var(--bg-tertiary)',
                                        borderColor: 'var(--border-color)',
                                    }}
                                >
                                    <video
                                        ref={videoRef}
                                        playsInline
                                        muted
                                        className={`h-full w-full object-cover ${cameraStatus === 'ready' ? 'block' : 'hidden'}`}
                                        style={{ transform: 'scaleX(-1)' }}
                                    />

                                    {cameraStatus === 'ready' && (
                                        <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                                            <div
                                                className="h-44 w-44 rounded-full border-2 border-dashed sm:h-52 sm:w-52"
                                                style={{ borderColor: 'rgba(20, 184, 166, 0.8)' }}
                                            />
                                        </div>
                                    )}

                                    {cameraStatus !== 'ready' && (
                                        <div className="flex h-full flex-col items-center justify-center p-6 text-center">
                                            <CameraOff size={36} style={{ color: 'var(--text-muted)' }} />
                                            <p className="mt-3 max-w-md text-sm font-medium">
                                                {cameraMessage || 'Menghubungkan ke kamera perangkat...'}
                                            </p>
                                            {tab === 'face' && (
                                                <p className="mt-1 text-xs" style={{ color: 'var(--text-muted)' }}>
                                                    Mode cadangan aktif: pilih nama staf di bawah untuk verifikasi 1-ketuk atau beralih ke tab PIN.
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>

                                {/* Staff selection for fallback or enrollment */}
                                {(tab === 'enroll' || cameraStatus !== 'ready') && (
                                    <div>
                                        <label className="mb-2 block text-xs font-semibold uppercase tracking-wide" style={{ color: 'var(--text-muted)' }}>
                                            {tab === 'enroll' ? 'Pilih Karyawan' : 'Pilih Staf (Mode Tanpa Kamera)'}
                                        </label>
                                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                            {staffList.map((member) => {
                                                const active = selectedStaffId === member.id;
                                                return (
                                                    <button
                                                        key={member.id}
                                                        type="button"
                                                        onClick={() => setSelectedStaffId(member.id)}
                                                        className="flex items-center justify-between gap-2 rounded-xl border px-3 py-2.5 text-left text-sm transition-colors"
                                                        style={{
                                                            background: active ? 'color-mix(in srgb, var(--color-primary-500) 14%, var(--bg-tertiary))' : 'var(--bg-tertiary)',
                                                            borderColor: active ? 'var(--color-primary-500)' : 'var(--border-color)',
                                                        }}
                                                    >
                                                        <span className="truncate font-medium">{member.name}</span>
                                                        {member.has_face && (
                                                            <ShieldCheck size={14} className="shrink-0" style={{ color: 'var(--color-primary-500)' }} />
                                                        )}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                {tab === 'enroll' && !canManageUsers && (
                                    <div>
                                        <label htmlFor="kiosk-enroll-pin" className="mb-1.5 block text-xs font-semibold uppercase tracking-wide" style={{ color: 'var(--text-muted)' }}>
                                            Konfirmasi PIN 6 Digit Staf
                                        </label>
                                        <input
                                            id="kiosk-enroll-pin"
                                            name="enroll_pin"
                                            type="password"
                                            inputMode="numeric"
                                            maxLength={6}
                                            value={enrollPin}
                                            onChange={(e) => setEnrollPin(e.target.value.replace(/\D/g, '').slice(0, 6))}
                                            placeholder="Masukkan 6 digit PIN"
                                            className="w-full rounded-xl border px-3.5 py-2.5 text-sm outline-none"
                                            style={{
                                                background: 'var(--bg-tertiary)',
                                                borderColor: 'var(--border-color)',
                                                color: 'var(--text-primary)',
                                            }}
                                        />
                                    </div>
                                )}

                                {tab === 'face' ? (
                                    <>
                                        <input
                                            id="kiosk-face-notes"
                                            name="face_notes"
                                            aria-label="Catatan shift wajah"
                                            type="text"
                                            value={notes}
                                            onChange={(e) => setNotes(e.target.value)}
                                            placeholder="Catatan shift (opsional, mis. Shift Pagi)"
                                            className="w-full rounded-xl border px-3.5 py-2.5 text-sm outline-none"
                                            style={{
                                                background: 'var(--bg-tertiary)',
                                                borderColor: 'var(--border-color)',
                                                color: 'var(--text-primary)',
                                            }}
                                        />
                                        <div className="grid grid-cols-2 gap-3">
                                            <button
                                                type="button"
                                                disabled={busy}
                                                onClick={() => void handleFaceClock('in')}
                                                className="inline-flex items-center justify-center gap-2 rounded-xl px-4 py-3.5 text-sm font-bold text-white transition-opacity disabled:opacity-60"
                                                style={{ background: 'var(--color-primary-600)' }}
                                            >
                                                <LogIn size={18} />
                                                {busy ? 'Memproses...' : 'Clock In Wajah'}
                                            </button>
                                            <button
                                                type="button"
                                                disabled={busy}
                                                onClick={() => void handleFaceClock('out')}
                                                className="inline-flex items-center justify-center gap-2 rounded-xl border px-4 py-3.5 text-sm font-bold transition-colors disabled:opacity-60"
                                                style={{
                                                    background: 'var(--bg-tertiary)',
                                                    borderColor: 'var(--border-color)',
                                                    color: 'var(--text-primary)',
                                                }}
                                            >
                                                <LogOut size={18} />
                                                Clock Out Wajah
                                            </button>
                                        </div>
                                    </>
                                ) : (
                                    <button
                                        type="button"
                                        disabled={busy || cameraStatus !== 'ready'}
                                        onClick={() => void handleEnrollFace()}
                                        className="inline-flex w-full items-center justify-center gap-2 rounded-xl px-4 py-3.5 text-sm font-bold text-white transition-opacity disabled:opacity-50"
                                        style={{ background: 'var(--color-primary-600)' }}
                                    >
                                        <UserPlus size={18} />
                                        {busy ? 'Menyimpan Sampel...' : 'Simpan Template Wajah'}
                                    </button>
                                )}
                            </div>
                        )}

                        {tab === 'pin' && (
                            <div className="mx-auto max-w-md space-y-5">
                                <div className="text-center">
                                    <Fingerprint size={30} className="mx-auto mb-2" style={{ color: 'var(--color-primary-500)' }} />
                                    <h2 className="text-lg font-bold">Absensi Keypad PIN 6 Digit</h2>
                                    <p className="text-xs" style={{ color: 'var(--text-muted)' }}>
                                        Ketuk 6 digit PIN personal lalu pilih Masuk atau Keluar.
                                    </p>
                                </div>

                                {/* 6-dot PIN Display */}
                                <div className="flex justify-center gap-3 py-2" aria-label={`PIN ${pin.length} dari 6 digit`}>
                                    {Array.from({ length: 6 }).map((_, idx) => {
                                        const filled = idx < pin.length;
                                        return (
                                            <div
                                                key={idx}
                                                className="flex h-12 w-10 items-center justify-center rounded-xl border text-lg font-bold transition-all"
                                                style={{
                                                    background: 'var(--bg-tertiary)',
                                                    borderColor: filled ? 'var(--color-primary-500)' : 'var(--border-color)',
                                                    color: 'var(--color-primary-500)',
                                                }}
                                            >
                                                {filled ? '•' : ''}
                                            </div>
                                        );
                                    })}
                                </div>

                                {/* Touch Keypad */}
                                <div className="grid grid-cols-3 gap-2.5">
                                    {['1', '2', '3', '4', '5', '6', '7', '8', '9'].map((digit) => (
                                        <button
                                            key={digit}
                                            type="button"
                                            onClick={() => appendDigit(digit)}
                                            className="h-14 rounded-xl border text-lg font-bold tabular-nums transition-colors active:scale-95"
                                            style={{
                                                background: 'var(--bg-tertiary)',
                                                borderColor: 'var(--border-color)',
                                            }}
                                        >
                                            {digit}
                                        </button>
                                    ))}
                                    <button
                                        type="button"
                                        onClick={() => setPin('')}
                                        className="h-14 rounded-xl border text-xs font-semibold uppercase tracking-wide transition-colors"
                                        style={{
                                            background: 'var(--bg-tertiary)',
                                            borderColor: 'var(--border-color)',
                                            color: 'var(--text-muted)',
                                        }}
                                    >
                                        Clear
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => appendDigit('0')}
                                        className="h-14 rounded-xl border text-lg font-bold tabular-nums transition-colors active:scale-95"
                                        style={{
                                            background: 'var(--bg-tertiary)',
                                            borderColor: 'var(--border-color)',
                                        }}
                                    >
                                        0
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setPin((prev) => prev.slice(0, -1))}
                                        aria-label="Hapus satu digit"
                                        className="inline-flex h-14 items-center justify-center rounded-xl border transition-colors"
                                        style={{
                                            background: 'var(--bg-tertiary)',
                                            borderColor: 'var(--border-color)',
                                            color: 'var(--text-secondary)',
                                        }}
                                    >
                                        <Delete size={18} />
                                    </button>
                                </div>

                                <input
                                    id="kiosk-pin-notes"
                                    name="pin_notes"
                                    aria-label="Catatan shift PIN"
                                    type="text"
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    placeholder="Catatan opsional (mis. Shift Sore)"
                                    className="w-full rounded-xl border px-3.5 py-2.5 text-sm outline-none"
                                    style={{
                                        background: 'var(--bg-tertiary)',
                                        borderColor: 'var(--border-color)',
                                        color: 'var(--text-primary)',
                                    }}
                                />

                                <div className="grid grid-cols-2 gap-3">
                                    <button
                                        type="button"
                                        disabled={busy || pin.length !== 6}
                                        onClick={() => void handlePinClock('in')}
                                        className="inline-flex items-center justify-center gap-2 rounded-xl px-4 py-3.5 text-sm font-bold text-white transition-opacity disabled:opacity-50"
                                        style={{ background: 'var(--color-primary-600)' }}
                                    >
                                        <LogIn size={18} />
                                        Masuk (Clock In)
                                    </button>
                                    <button
                                        type="button"
                                        disabled={busy || pin.length !== 6}
                                        onClick={() => void handlePinClock('out')}
                                        className="inline-flex items-center justify-center gap-2 rounded-xl border px-4 py-3.5 text-sm font-bold transition-colors disabled:opacity-50"
                                        style={{
                                            background: 'var(--bg-tertiary)',
                                            borderColor: 'var(--border-color)',
                                        }}
                                    >
                                        <LogOut size={18} />
                                        Keluar (Clock Out)
                                    </button>
                                </div>
                            </div>
                        )}
                    </section>

                    {/* Right Column: Live Roster + Recent Logs */}
                    <aside className="space-y-6 lg:col-span-5">
                        <div
                            className="rounded-2xl border p-5"
                            style={{
                                background: 'var(--bg-secondary)',
                                borderColor: 'var(--border-color)',
                            }}
                        >
                            <div className="mb-4 flex items-center justify-between">
                                <h2 className="flex items-center gap-2 text-base font-bold">
                                    <UserCheck size={18} style={{ color: 'var(--color-primary-500)' }} />
                                    Status Staf Outlet
                                </h2>
                                <span className="text-xs" style={{ color: 'var(--text-muted)' }}>
                                    {staffList.length} aktif
                                </span>
                            </div>

                            <div className="space-y-2.5 max-h-72 overflow-y-auto pr-1">
                                {staffList.map((member) => (
                                    <div
                                        key={member.id}
                                        className="flex items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5"
                                        style={{
                                            background: 'var(--bg-tertiary)',
                                            borderColor: 'var(--border-color)',
                                        }}
                                    >
                                        <div className="flex min-w-0 items-center gap-3">
                                            {member.face_photo ? (
                                                <img
                                                    src={member.face_photo}
                                                    alt={member.name}
                                                    className="h-9 w-9 shrink-0 rounded-full object-cover border"
                                                    style={{ borderColor: 'var(--border-color)' }}
                                                />
                                            ) : (
                                                <div
                                                    className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                                                    style={{
                                                        background: 'var(--color-primary-600)',
                                                        color: '#ffffff',
                                                    }}
                                                >
                                                    {member.name.slice(0, 2).toUpperCase()}
                                                </div>
                                            )}
                                            <div className="min-w-0">
                                                <div className="truncate text-sm font-semibold">{member.name}</div>
                                                <div className="flex flex-wrap gap-1.5 mt-0.5">
                                                    {member.has_face && (
                                                        <span className="text-[11px] font-medium" style={{ color: 'var(--color-primary-500)' }}>
                                                            • Wajah Siap
                                                        </span>
                                                    )}
                                                    {member.has_pin && (
                                                        <span className="text-[11px]" style={{ color: 'var(--text-muted)' }}>
                                                            • PIN Aktif
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        <span
                                            className="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                            style={{
                                                background: member.is_clocked_in
                                                    ? 'color-mix(in srgb, var(--color-success-500) 18%, transparent)'
                                                    : 'var(--bg-secondary)',
                                                color: member.is_clocked_in ? 'var(--color-success-500)' : 'var(--text-muted)',
                                            }}
                                        >
                                            {member.is_clocked_in ? 'Bertugas' : 'Off Shift'}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div
                            className="rounded-2xl border p-5"
                            style={{
                                background: 'var(--bg-secondary)',
                                borderColor: 'var(--border-color)',
                            }}
                        >
                            <h2 className="mb-4 flex items-center gap-2 text-base font-bold">
                                <Clock size={18} style={{ color: 'var(--color-primary-500)' }} />
                                Log Presensi Terbaru
                            </h2>

                            <div className="space-y-2.5 max-h-72 overflow-y-auto pr-1">
                                {recentRecords.length === 0 ? (
                                    <p className="py-4 text-center text-sm" style={{ color: 'var(--text-muted)' }}>
                                        Belum ada catatan presensi.
                                    </p>
                                ) : (
                                    recentRecords.map((rec) => (
                                        <div
                                            key={rec.id}
                                            className="flex items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5"
                                            style={{
                                                background: 'var(--bg-tertiary)',
                                                borderColor: 'var(--border-color)',
                                            }}
                                        >
                                            <div className="min-w-0">
                                                <div className="flex items-center gap-2">
                                                    <span className="truncate text-sm font-semibold">{rec.user_name}</span>
                                                    <span
                                                        className="rounded px-1.5 py-0.5 text-[10px] font-bold uppercase"
                                                        style={{
                                                            background:
                                                                rec.method === 'face'
                                                                    ? 'color-mix(in srgb, var(--color-primary-500) 20%, transparent)'
                                                                    : 'var(--bg-secondary)',
                                                            color:
                                                                rec.method === 'face'
                                                                    ? 'var(--color-primary-500)'
                                                                    : 'var(--text-secondary)',
                                                        }}
                                                    >
                                                        {rec.method === 'face'
                                                            ? `Wajah${typeof rec.match_score === 'number' ? ` ${Math.round(rec.match_score * 100)}%` : ''}`
                                                            : 'PIN'}
                                                    </span>
                                                </div>
                                                <div className="mt-0.5 text-xs tabular-nums" style={{ color: 'var(--text-muted)' }}>
                                                    Masuk: {formatDateTime(rec.clock_in_at)}
                                                    {rec.clock_out_at ? ` • Keluar: ${formatDateTime(rec.clock_out_at)}` : ''}
                                                </div>
                                            </div>
                                        </div>
                                    ))
                                )}
                            </div>
                        </div>
                    </aside>
                </div>
            </main>
        </div>
    );
}
