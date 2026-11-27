import React from 'react';
import { Head, router } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import { Badge, Button, Card, CardBody, CardHeader, CardTitle, Dropdown, EmptyState, Stagger, StatCard, Table, useConfirm } from '@/Components/ui';
import { AlertTriangle, Archive, CalendarClock, Database, Download, HardDrive, History, MoreVertical, Plus, RotateCcw, ShieldCheck, Trash2 } from 'lucide-react';
import { formatDateTime, timeAgo } from '@/lib/format';

interface Backup {
    id: string;
    filename: string;
    size: number;
    type: 'manual' | 'auto' | 'pre-restore';
    created_at: string;
    status: string;
}

interface BackupIndexProps {
    backups: Backup[];
    stats: { total_backups: number; total_size: number; last_backup: string | null; next_backup: string | null };
    supported: boolean;
    driver: string;
    restore_config_blocked: boolean;
}

const formatBytes = (bytes: number) => {
    if (!bytes) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    const i = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
    return `${(bytes / 1024 ** i).toFixed(i === 0 ? 0 : 1)} ${units[i]}`;
};

const typeMeta: Record<Backup['type'], { label: string; variant: 'neutral' | 'info' | 'warning' }> = {
    manual: { label: 'Manual', variant: 'neutral' },
    auto: { label: 'Otomatis', variant: 'info' },
    'pre-restore': { label: 'Pengaman restore', variant: 'warning' },
};

export default function BackupIndex({ backups, stats, supported, driver, restore_config_blocked }: BackupIndexProps) {
    const confirm = useConfirm();
    const [busy, setBusy] = React.useState(false);
    const [kind,setKind]=React.useState('all');
    const [search,setSearch]=React.useState('');
    const visible=backups.filter(b=>(kind==='all'||b.type===kind)&&b.filename.toLowerCase().includes(search.trim().toLowerCase()));
    const blocked=!supported||restore_config_blocked;

    const create = () => router.post('/backup/create', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    const restore = async (b: Backup) => {
        if(blocked||busy)return;
        const ok = await confirm({
            title: 'Pulihkan dari backup ini?',
            message: (
                <>
                    Seluruh data saat ini (pesanan, produk, pengguna) akan <strong>diganti</strong> dengan isi backup <strong>{formatDateTime(b.created_at)}</strong>. Transaksi setelah waktu itu akan hilang. Salinan pengaman otomatis dibuat sebelum proses berjalan.
                </>
            ),
            confirmText: 'Ya, pulihkan',
            variant: 'danger',
            icon: <RotateCcw size={22} />,
        });
        if (ok) router.post(`/backup/${b.id}/restore`, {}, { preserveScroll: true });
    };

    const remove = async (b: Backup) => {
        const ok = await confirm({ title: 'Hapus backup?', message: b.filename, confirmText: 'Ya, hapus' });
        if (ok) router.delete(`/backup/${b.id}`, { preserveScroll: true });
    };

    const columns = [
        {
            key: 'file',
            header: 'Backup',
            render: (b: Backup) => (
                <div className="flex items-center gap-3">
                    <div className="icon-tile icon-tile-primary" style={{ width: 40, height: 40 }}>
                        <Archive size={18} />
                    </div>
                    <div className="min-w-0">
                        <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                            {formatDateTime(b.created_at)}
                        </p>
                        <p className="text-xs text-muted" style={{ overflow: 'hidden', textOverflow: 'ellipsis' }}>
                            {b.filename}
                        </p>
                    </div>
                </div>
            ),
        },
        { key: 'type', header: 'Jenis', render: (b: Backup) => <Badge variant={typeMeta[b.type].variant}>{typeMeta[b.type].label}</Badge> },
        { key: 'evidence', header: 'Bukti', render: (_b: Backup) => <Badge variant="warning">File terdaftar · belum diuji</Badge> },
        { key: 'size', header: 'Ukuran', render: (b: Backup) => <span className="tabular-nums text-sm">{formatBytes(b.size)}</span> },
        { key: 'age', header: 'Umur', render: (b: Backup) => <span className="text-sm text-muted">{timeAgo(b.created_at)}</span> },
        {
            key: 'actions',
            header: '',
            className: 'text-right',
            render: (b: Backup) => (
                <Dropdown
                    trigger={
                        <span className="icon-btn" style={{ width: 34, height: 34 }} aria-label="Aksi backup">
                            <MoreVertical size={16} />
                        </span>
                    }
                    items={[
                        { label: 'Unduh', icon: <Download size={16} />, onClick: () => (window.location.href = `/backup/${b.id}/download`) },
                        ...(!blocked?[{ label: 'Pulihkan', icon: <RotateCcw size={16} />, onClick: () => restore(b) }]:[]),
                        { label: 'Hapus', icon: <Trash2 size={16} />, onClick: () => remove(b), variant: 'danger' as const, divider: true },
                    ]}
                />
            ),
        },
    ];

    return (
        <SettingsLayout
            title="Backup & restore"
            subtitle="Cadangan database dan foto produk"
            icon={<Database size={24} />}
            actions={
                supported ? (
                    <Button leftIcon={<Plus size={18} />} onClick={create} isLoading={busy}>
                        Buat backup
                    </Button>
                ) : undefined
            }
        >
            <Head title="Backup & restore" />
            <section className="rounded-2xl border p-5 space-y-3" style={{borderColor:'var(--border-primary)',background:'var(--bg-secondary)'}}>
                <div className="flex flex-wrap justify-between gap-3"><div><h2 className="text-lg font-semibold">Pusat kesiapan pemulihan</h2>
                    <p className="text-sm text-muted">Keberadaan arsip tidak membuktikan integritas atau keberhasilan restore.</p></div>
                    <Badge variant="warning">{blocked?'Restore diblokir konfigurasi':'Konfigurasi saja bukan izin restore'}</Badge></div>
                <div className="grid md:grid-cols-3 gap-3">
                    <div className="border rounded-xl p-3"><strong>1. Verifikasi arsip</strong><p className="text-sm text-muted">Unduh salinan dan jalankan pemeriksa offline pada komputer tepercaya.</p></div>
                    <div className="border rounded-xl p-3"><strong>2. Rekonsiliasi</strong><p className="text-sm text-muted">Cocokkan receipt, ledger, stok dan generasi server; simpan bukti pengujian.</p></div>
                    <div className="border rounded-xl p-3"><strong>3. Maintenance</strong><p className="text-sm text-muted">Hentikan penulis database. Uji pemulihan pada lingkungan terisolasi sebelum tindakan produksi.</p></div>
                </div>
                <p className="text-sm">Perintah dari folder backend pada salinan lokal:</p><code className="block break-all text-sm select-all">python3 scripts/verify-backup.py &quot;/path/backup.zip&quot;</code>
                <p className="text-xs text-muted">Verifier memeriksa struktur ZIP, CRC, SQLite quick_check dan tabel dasar; tidak melakukan restore. Backup mencakup database server, bukan hanya toko yang sedang dibuka.</p>
            </section>

            {!supported && (
                <div className="backup-warning anim-fade-up">
                    <AlertTriangle size={20} />
                    <div>
                        <strong>Backup bawaan hanya untuk SQLite</strong>
                        <span>Server ini memakai database “{driver}”. Gunakan mysqldump / pg_dump (atau snapshot dari penyedia hosting) untuk mencadangkan data.</span>
                    </div>
                </div>
            )}

            <Stagger className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <StatCard label="Jumlah backup" count={stats.total_backups} icon={<Archive size={22} />} iconColor="primary" />
                <StatCard label="Ukuran total" value={formatBytes(stats.total_size)} icon={<HardDrive size={22} />} iconColor="warning" />
                <StatCard label="Terakhir" value={stats.last_backup ? timeAgo(stats.last_backup) : 'Belum ada'} icon={<History size={22} />} iconColor={stats.last_backup ? 'success' : 'danger'} />
                <StatCard label="Berikutnya" value={stats.next_backup ? formatDateTime(stats.next_backup).split(',').pop()?.trim() ?? '—' : '—'} icon={<CalendarClock size={22} />} iconColor="primary" hint={stats.next_backup ? 'otomatis tiap malam' : undefined} />
            </Stagger>

            <Card>
                <CardHeader>
                    <CardTitle>
                        <ShieldCheck size={18} className="title-icon" /> Cara kerja
                    </CardTitle>
                </CardHeader>
                <CardBody>
                    <ul className="backup-notes">
                        <li>Backup berisi snapshot database yang konsisten (aman dibuat saat kasir sedang bertransaksi) dan folder foto produk.</li>
                        <li>
                            Jadwal yang dikonfigurasi adalah pukul 02.00 dengan retensi 14 backup otomatis; eksekusi belum diverifikasi. Butuh scheduler aktif: <code>* * * * * php artisan schedule:run</code>.
                        </li>
                        <li>Unduh backup secara berkala dan simpan di luar server (Google Drive, flashdisk) — backup yang hanya ada di server ikut hilang bila server rusak.</li>
                    </ul>
                </CardBody>
            </Card>

            <div className="flex flex-wrap gap-3 items-center">
                <label className="flex-1 min-w-[180px]"><span className="sr-only">Cari file backup</span><input className="w-full rounded-xl border bg-transparent p-3" placeholder="Cari nama arsip" maxLength={150} value={search} onChange={e=>setSearch(e.target.value)}/></label>
                <label><span className="sr-only">Jenis backup</span><select className="rounded-xl border bg-transparent p-3" value={kind} onChange={e=>setKind(e.target.value)}>
                    <option value="all">Semua jenis</option><option value="manual">Manual</option><option value="auto">Otomatis</option><option value="pre-restore">Pengaman restore</option>
                </select></label><span className="text-sm text-muted">{visible.length} / {backups.length} arsip</span>
            </div>
            {visible.length === 0 ? (
                <Card>
                    <EmptyState icon={<Archive size={30} />} title={backups.length?"Tidak ada arsip sesuai filter":"Belum ada backup"} description={backups.length?"Ubah pencarian atau jenis arsip.":"Buat backup pertama dan verifikasi secara offline."} action={supported ? <Button leftIcon={<Plus size={18} />} onClick={create}>Buat backup</Button> : undefined} />
                </Card>
            ) : (
                <Table columns={columns} data={visible} keyExtractor={(b) => b.id} />
            )}
        </SettingsLayout>
    );
}
