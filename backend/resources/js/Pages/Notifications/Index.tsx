import React from 'react';
import { Head, router, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Card, CardBody, Badge, Button } from '@/Components/ui';
import { Bell, ShoppingCart, Package, Calendar, Clock, Users, CreditCard, Check, Trash2, CheckCheck } from 'lucide-react';

interface Notification {
    id: number;
    type: string;
    title: string;
    message: string;
    read: boolean;
    created_at: string;
    action_url?: string;
}

interface NotificationsIndexProps {
    notifications: Notification[];
    unreadCount: number;
}

const typeIcons: Record<string, React.ReactNode> = {
    order: <ShoppingCart size={20} />,
    stock: <Package size={20} />,
    reservation: <Calendar size={20} />,
    shift: <Clock size={20} />,
    payment: <CreditCard size={20} />,
    customer: <Users size={20} />,
};

const typeColors: Record<string, string> = {
    order: '#6366f1',
    stock: '#f59e0b',
    reservation: '#8b5cf6',
    shift: '#10b981',
    payment: '#3b82f6',
    customer: '#ec4899',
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

export default function NotificationsIndex({ notifications, unreadCount }: NotificationsIndexProps) {

    const handleMarkRead = (id: number) => {
        router.post(`/notifications/${id}/read`, {}, { preserveScroll: true });
    };

    const handleMarkAllRead = () => {
        router.post('/notifications/read-all', {}, { preserveScroll: true });
    };

    const handleDelete = (id: number) => {
        router.delete(`/notifications/${id}`, { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout
            title="Notifikasi"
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
                            <Bell size={24} />
                        </div>
                        <div>
                            <h1 className="page-title">Notifikasi</h1>
                            <p className="page-subtitle">{unreadCount} notifikasi belum dibaca</p>
                        </div>
                    </div>
                    {unreadCount > 0 && (
                        <Button
                            variant="secondary"
                            leftIcon={<CheckCheck size={18} />}
                            onClick={handleMarkAllRead}
                        >
                            Tandai Semua Dibaca
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Notifikasi" />

            <div className="space-y-3">
                {notifications.length === 0 ? (
                    <Card>
                        <CardBody className="text-center py-12">
                            <Bell size={48} style={{ color: '#6b7280', margin: '0 auto' }} />
                            <p className="text-muted mt-4">Tidak ada notifikasi</p>
                        </CardBody>
                    </Card>
                ) : (
                    notifications.map((notification) => (
                        <Card
                            key={notification.id}
                            style={{
                                borderLeft: `4px solid ${typeColors[notification.type] || '#6b7280'}`,
                                opacity: notification.read ? 0.7 : 1,
                            }}
                        >
                            <CardBody>
                                <div className="flex items-start gap-4">
                                    {/* Icon */}
                                    <div style={{
                                        width: '44px',
                                        height: '44px',
                                        background: `${typeColors[notification.type]}20`,
                                        borderRadius: '10px',
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'center',
                                        color: typeColors[notification.type],
                                        flexShrink: 0
                                    }}>
                                        {typeIcons[notification.type] || <Bell size={20} />}
                                    </div>

                                    {/* Content */}
                                    <div className="flex-1 min-w-0">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <h4 className="font-semibold flex items-center gap-2">
                                                    {notification.title}
                                                    {!notification.read && (
                                                        <span
                                                            className="w-2 h-2 rounded-full"
                                                            style={{ background: '#6366f1' }}
                                                        />
                                                    )}
                                                </h4>
                                                <p className="text-sm text-muted mt-1">{notification.message}</p>
                                                <p className="text-xs text-muted mt-2">
                                                    {formatTimeAgo(notification.created_at)}
                                                </p>
                                            </div>

                                            {/* Actions */}
                                            <div className="flex items-center gap-1 flex-shrink-0">
                                                {notification.action_url && (
                                                    <Link href={notification.action_url}>
                                                        <Button variant="ghost" size="sm">
                                                            Lihat
                                                        </Button>
                                                    </Link>
                                                )}
                                                {!notification.read && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() => handleMarkRead(notification.id)}
                                                    >
                                                        <Check size={16} />
                                                    </Button>
                                                )}
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => handleDelete(notification.id)}
                                                >
                                                    <Trash2 size={16} style={{ color: '#ef4444' }} />
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </CardBody>
                        </Card>
                    ))
                )}
            </div>
        </AuthenticatedLayout>
    );
}
