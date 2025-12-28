import React from 'react';
import { Head, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardHeader, CardTitle, CardBody, Badge, Button } from '@/Components/ui';
import { Database, Download, Upload, Trash2, Clock, HardDrive, RefreshCw, Shield } from 'lucide-react';

interface Backup {
    id: string;
    filename: string;
    size: number;
    type: string;
    created_at: string;
    status: string;
}

interface BackupIndexProps {
    backups: Backup[];
    stats: {
        total_backups: number;
        total_size: number;
        last_backup?: string;
        next_backup?: string;
    };
}

const formatBytes = (bytes: number) => {
    if (bytes === 0) return '0 Bytes';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
};

const formatDateTime = (dateString: string) => {
    return new Date(dateString).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

export default function BackupIndex({ backups, stats }: BackupIndexProps) {

    const handleCreateBackup = () => {
        router.post('/backup/create', {}, { preserveScroll: true });
    };

    const handleDownload = (id: string) => {
        window.location.href = `/backup/${id}/download`;
    };

    const handleRestore = (id: string) => {
        if (confirm('Apakah Anda yakin ingin restore dari backup ini? Data saat ini akan ditimpa.')) {
            router.post(`/backup/${id}/restore`, {}, { preserveScroll: true });
        }
    };

    const handleDelete = (id: string) => {
        if (confirm('Hapus backup ini?')) {
            router.delete(`/backup/${id}`, { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout
            title="Backup & Restore"
            header={
                <div className="flex justify-between items-center">
                    <div className="flex items-center gap-3">
                        <div style={{
                            width: '48px',
                            height: '48px',
                            background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                            borderRadius: '12px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            color: 'white'
                        }}>
                            <Database size={24} />
                        </div>
                        <div>
                            <h1 className="page-title">Backup & Restore</h1>
                            <p className="page-subtitle">Kelola backup data sistem</p>
                        </div>
                    </div>
                    <Button leftIcon={<RefreshCw size={18} />} onClick={handleCreateBackup}>
                        Buat Backup
                    </Button>
                </div>
            }
        >
            <Head title="Backup & Restore" />

            {/* Stats */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                <Card>
                    <CardBody className="text-center p-4">
                        <Database size={24} style={{ color: '#6366f1', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{stats.total_backups}</p>
                        <p className="text-sm text-muted">Total Backup</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <HardDrive size={24} style={{ color: '#f59e0b', margin: '0 auto' }} />
                        <p className="text-2xl font-bold mt-2">{formatBytes(stats.total_size)}</p>
                        <p className="text-sm text-muted">Total Ukuran</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <Clock size={24} style={{ color: '#10b981', margin: '0 auto' }} />
                        <p className="text-lg font-bold mt-2">
                            {stats.last_backup ? formatDateTime(stats.last_backup) : '-'}
                        </p>
                        <p className="text-sm text-muted">Backup Terakhir</p>
                    </CardBody>
                </Card>
                <Card>
                    <CardBody className="text-center p-4">
                        <Shield size={24} style={{ color: '#8b5cf6', margin: '0 auto' }} />
                        <p className="text-lg font-bold mt-2">
                            {stats.next_backup ? formatDateTime(stats.next_backup) : '-'}
                        </p>
                        <p className="text-sm text-muted">Backup Berikutnya</p>
                    </CardBody>
                </Card>
            </div>

            {/* Backup List */}
            <Card>
                <CardHeader>
                    <CardTitle>Riwayat Backup</CardTitle>
                </CardHeader>
                <CardBody>
                    {backups.length === 0 ? (
                        <div className="text-center py-12">
                            <Database size={48} style={{ color: '#6b7280', margin: '0 auto' }} />
                            <p className="text-muted mt-4">Belum ada backup</p>
                            <Button className="mt-4" onClick={handleCreateBackup}>
                                Buat Backup Pertama
                            </Button>
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {backups.map((backup) => (
                                <div
                                    key={backup.id}
                                    className="flex items-center justify-between p-4 rounded-lg"
                                    style={{ background: 'var(--bg-tertiary)' }}
                                >
                                    <div className="flex items-center gap-4">
                                        <div style={{
                                            width: '44px',
                                            height: '44px',
                                            background: 'rgba(99, 102, 241, 0.15)',
                                            borderRadius: '10px',
                                            display: 'flex',
                                            alignItems: 'center',
                                            justifyContent: 'center'
                                        }}>
                                            <Database size={22} style={{ color: '#6366f1' }} />
                                        </div>
                                        <div>
                                            <p className="font-medium">{backup.filename}</p>
                                            <div className="flex items-center gap-3 text-sm text-muted">
                                                <span>{formatBytes(backup.size)}</span>
                                                <span>•</span>
                                                <span>{formatDateTime(backup.created_at)}</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge variant={backup.status === 'completed' ? 'success' : 'warning'}>
                                            {backup.status === 'completed' ? 'Selesai' : 'Proses'}
                                        </Badge>
                                        <Button variant="ghost" size="sm" onClick={() => handleDownload(backup.id)}>
                                            <Download size={16} />
                                        </Button>
                                        <Button variant="ghost" size="sm" onClick={() => handleRestore(backup.id)}>
                                            <Upload size={16} style={{ color: '#f59e0b' }} />
                                        </Button>
                                        <Button variant="ghost" size="sm" onClick={() => handleDelete(backup.id)}>
                                            <Trash2 size={16} style={{ color: '#ef4444' }} />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardBody>
            </Card>

            {/* Info */}
            <Card className="mt-6">
                <CardBody>
                    <div className="flex items-start gap-4">
                        <Shield size={24} style={{ color: '#6366f1', flexShrink: 0 }} />
                        <div>
                            <h4 className="font-semibold mb-2">Tentang Backup</h4>
                            <ul className="text-sm text-muted space-y-1">
                                <li>• Backup otomatis dilakukan setiap hari pukul 12:00</li>
                                <li>• Backup mencakup semua data transaksi, produk, dan pengaturan</li>
                                <li>• Backup disimpan selama 30 hari terakhir</li>
                                <li>• Restore akan menimpa semua data saat ini</li>
                            </ul>
                        </div>
                    </div>
                </CardBody>
            </Card>
        </AuthenticatedLayout>
    );
}
