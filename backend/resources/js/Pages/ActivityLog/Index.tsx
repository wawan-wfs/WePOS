import React from 'react';
import { Head, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody, Badge, Button, Select } from '@/Components/ui';
import { Activity, ShoppingCart, Package, Clock, Users, User, Filter } from 'lucide-react';

interface ActivityItem {
    id: number;
    type: string;
    description: string;
    subject_type: string;
    subject_id: number;
    subject_name: string;
    causer_name: string;
    causer_id: number;
    properties: Record<string, any>;
    created_at: string;
}

interface ActivityLogIndexProps {
    activities: ActivityItem[];
    activityTypes: string[];
    currentFilter: string;
}

const typeIcons: Record<string, React.ReactNode> = {
    order: <ShoppingCart size={18} />,
    product: <Package size={18} />,
    stock: <Package size={18} />,
    shift: <Clock size={18} />,
    employee: <Users size={18} />,
    customer: <User size={18} />,
};

const typeColors: Record<string, string> = {
    order: '#6366f1',
    product: '#10b981',
    stock: '#f59e0b',
    shift: '#3b82f6',
    employee: '#8b5cf6',
    customer: '#ec4899',
};

const typeLabels: Record<string, string> = {
    order: 'Order',
    product: 'Produk',
    stock: 'Stok',
    shift: 'Shift',
    employee: 'Karyawan',
    customer: 'Pelanggan',
};

const formatTimeAgo = (dateString: string) => {
    const date = new Date(dateString);
    const now = new Date();
    const diff = now.getTime() - date.getTime();
    const minutes = Math.floor(diff / 60000);
    const hours = Math.floor(diff / 3600000);
    const days = Math.floor(diff / 86400000);

    if (minutes < 60) return `${minutes} menit lalu`;
    if (hours < 24) return `${hours} jam lalu`;
    return `${days} hari lalu`;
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

export default function ActivityLogIndex({ activities, activityTypes, currentFilter }: ActivityLogIndexProps) {

    const handleFilterChange = (type: string) => {
        router.get('/activity-log', type ? { type } : {}, { preserveState: true });
    };

    const renderProperty = (key: string, value: any) => {
        if (typeof value === 'number' && (key.includes('price') || key.includes('total') || key.includes('cash'))) {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(value);
        }
        return String(value);
    };

    return (
        <AuthenticatedLayout
            title="Log Aktivitas"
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
                            <Activity size={24} />
                        </div>
                        <div>
                            <h1 className="page-title">Log Aktivitas</h1>
                            <p className="page-subtitle">Riwayat perubahan sistem</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-3">
                        <Filter size={18} style={{ color: '#6b7280' }} />
                        <Select
                            options={[
                                { value: '', label: 'Semua Tipe' },
                                ...activityTypes.map(t => ({ value: t, label: typeLabels[t] || t })),
                            ]}
                            value={currentFilter}
                            onChange={(e) => handleFilterChange(e.target.value)}
                        />
                    </div>
                </div>
            }
        >
            <Head title="Log Aktivitas" />

            <Card>
                <CardBody className="p-0">
                    {activities.length === 0 ? (
                        <div className="text-center py-12">
                            <Activity size={48} style={{ color: '#6b7280', margin: '0 auto' }} />
                            <p className="text-muted mt-4">Tidak ada aktivitas</p>
                        </div>
                    ) : (
                        <div className="divide-y" style={{ borderColor: 'var(--border-primary)' }}>
                            {activities.map((activity) => (
                                <div
                                    key={activity.id}
                                    className="p-4 hover:bg-opacity-50 transition-colors"
                                    style={{ background: 'transparent' }}
                                >
                                    <div className="flex items-start gap-4">
                                        {/* Timeline dot */}
                                        <div className="flex flex-col items-center">
                                            <div style={{
                                                width: '36px',
                                                height: '36px',
                                                background: `${typeColors[activity.type]}20`,
                                                borderRadius: '50%',
                                                display: 'flex',
                                                alignItems: 'center',
                                                justifyContent: 'center',
                                                color: typeColors[activity.type],
                                            }}>
                                                {typeIcons[activity.type] || <Activity size={18} />}
                                            </div>
                                        </div>

                                        {/* Content */}
                                        <div className="flex-1">
                                            <div className="flex items-start justify-between">
                                                <div>
                                                    <p className="font-medium">
                                                        {activity.description}
                                                        <span className="text-muted font-normal"> - </span>
                                                        <span style={{ color: typeColors[activity.type] }}>
                                                            {activity.subject_name}
                                                        </span>
                                                    </p>
                                                    <p className="text-sm text-muted mt-1">
                                                        oleh <span className="font-medium">{activity.causer_name}</span>
                                                    </p>

                                                    {/* Properties */}
                                                    {Object.keys(activity.properties).length > 0 && (
                                                        <div className="mt-2 flex flex-wrap gap-2">
                                                            {Object.entries(activity.properties).map(([key, value]) => (
                                                                <span
                                                                    key={key}
                                                                    className="text-xs px-2 py-1 rounded"
                                                                    style={{ background: 'var(--bg-tertiary)' }}
                                                                >
                                                                    {key}: {renderProperty(key, value)}
                                                                </span>
                                                            ))}
                                                        </div>
                                                    )}
                                                </div>

                                                {/* Time */}
                                                <div className="text-right flex-shrink-0">
                                                    <Badge variant="neutral" className="text-xs">
                                                        {typeLabels[activity.type] || activity.type}
                                                    </Badge>
                                                    <p className="text-xs text-muted mt-1">
                                                        {formatTimeAgo(activity.created_at)}
                                                    </p>
                                                    <p className="text-xs text-muted">
                                                        {formatDateTime(activity.created_at)}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardBody>
            </Card>
        </AuthenticatedLayout>
    );
}
