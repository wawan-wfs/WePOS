import React, { useState, useEffect } from 'react';
import { Head, router } from '@inertiajs/react';
import { Card, CardBody, Badge, Button } from '@/Components/ui';
import { Clock, Check, ChefHat, Bell, Utensils, Package, RefreshCw } from 'lucide-react';

interface OrderItem {
    id: number;
    order_id: number;
    name: string;
    quantity: number;
    notes?: string;
}

interface KitchenOrder {
    id: number;
    order_number: string;
    order_type: string;
    table_number?: string;
    customer_name?: string;
    status: string;
    items: OrderItem[];
    created_at: string;
    minutes_ago: number;
}

interface ReadyOrder {
    id: number;
    order_number: string;
    table_number?: string;
    customer_name?: string;
}

interface KitchenIndexProps {
    orders: KitchenOrder[];
    readyOrders: ReadyOrder[];
}

export default function KitchenIndex({ orders, readyOrders }: KitchenIndexProps) {
    const [lastRefresh, setLastRefresh] = useState(new Date());

    // Auto refresh every 30 seconds
    useEffect(() => {
        const interval = setInterval(() => {
            router.reload({ only: ['orders', 'readyOrders'] });
            setLastRefresh(new Date());
        }, 30000);
        return () => clearInterval(interval);
    }, []);

    const handleStatusUpdate = (orderId: number, status: string) => {
        router.post(`/kitchen/${orderId}/status`, { status }, {
            preserveScroll: true,
        });
    };

    const getTimeColor = (minutes: number) => {
        if (minutes < 5) return '#10b981';
        if (minutes < 10) return '#f59e0b';
        return '#ef4444';
    };

    const orderTypeLabels: Record<string, string> = {
        dine_in: 'Dine In',
        takeaway: 'Take Away',
        delivery: 'Delivery',
    };

    return (
        <div style={{
            minHeight: '100vh',
            background: '#0f172a',
            color: 'white',
            padding: '1rem'
        }}>
            <Head title="Kitchen Display" />

            {/* Header */}
            <div className="flex justify-between items-center mb-6">
                <div className="flex items-center gap-3">
                    <div style={{
                        width: '48px',
                        height: '48px',
                        background: 'linear-gradient(135deg, #f59e0b, #ef4444)',
                        borderRadius: '12px',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center'
                    }}>
                        <ChefHat size={28} />
                    </div>
                    <div>
                        <h1 className="text-2xl font-bold">Kitchen Display</h1>
                        <p className="text-gray-400 text-sm">
                            {orders.length} order aktif • Refresh: {lastRefresh.toLocaleTimeString('id-ID')}
                        </p>
                    </div>
                </div>
                <Button
                    variant="secondary"
                    onClick={() => router.reload()}
                    leftIcon={<RefreshCw size={18} />}
                >
                    Refresh
                </Button>
            </div>

            {/* Main Grid */}
            <div className="grid grid-cols-1 lg:grid-cols-4 gap-4">
                {/* Orders Queue - 3 columns */}
                <div className="lg:col-span-3">
                    {orders.length === 0 ? (
                        <div className="flex flex-col items-center justify-center py-20" style={{ background: '#1e293b', borderRadius: '16px' }}>
                            <Utensils size={64} style={{ color: '#475569' }} />
                            <p className="text-xl text-gray-400 mt-4">Tidak ada order aktif</p>
                            <p className="text-gray-500">Order baru akan muncul otomatis</p>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                            {orders.map(order => (
                                <div
                                    key={order.id}
                                    className="rounded-xl overflow-hidden"
                                    style={{
                                        background: order.status === 'processing' ? '#1e3a5f' : '#1e293b',
                                        border: order.status === 'processing' ? '2px solid #3b82f6' : 'none'
                                    }}
                                >
                                    {/* Order Header */}
                                    <div
                                        className="p-3 flex justify-between items-center"
                                        style={{
                                            background: order.status === 'processing'
                                                ? 'linear-gradient(135deg, #3b82f6, #1d4ed8)'
                                                : 'linear-gradient(135deg, #475569, #334155)'
                                        }}
                                    >
                                        <div>
                                            <span className="font-bold text-lg">#{order.order_number}</span>
                                            <div className="flex items-center gap-2 text-sm opacity-80">
                                                <span>{orderTypeLabels[order.order_type] || order.order_type}</span>
                                                {order.table_number && <span>• {order.table_number}</span>}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-1" style={{ color: getTimeColor(order.minutes_ago) }}>
                                            <Clock size={16} />
                                            <span className="font-bold">{order.minutes_ago}m</span>
                                        </div>
                                    </div>

                                    {/* Customer */}
                                    {order.customer_name && (
                                        <div className="px-3 py-2 text-sm" style={{ background: '#334155' }}>
                                            👤 {order.customer_name}
                                        </div>
                                    )}

                                    {/* Items */}
                                    <div className="p-3 space-y-2">
                                        {order.items.map(item => (
                                            <div
                                                key={item.id}
                                                className="flex items-start gap-3 p-2 rounded-lg"
                                                style={{ background: '#0f172a' }}
                                            >
                                                <span
                                                    className="font-bold text-lg px-2 py-1 rounded"
                                                    style={{ background: '#3b82f6', minWidth: '32px', textAlign: 'center' }}
                                                >
                                                    {item.quantity}
                                                </span>
                                                <div className="flex-1">
                                                    <p className="font-medium">{item.name}</p>
                                                    {item.notes && (
                                                        <p className="text-xs text-yellow-400 mt-1">
                                                            📝 {item.notes}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    {/* Actions */}
                                    <div className="p-3 flex gap-2">
                                        {order.status === 'pending' && (
                                            <Button
                                                className="flex-1"
                                                onClick={() => handleStatusUpdate(order.id, 'processing')}
                                                style={{ background: '#3b82f6' }}
                                            >
                                                <ChefHat size={18} /> Mulai Proses
                                            </Button>
                                        )}
                                        {order.status === 'processing' && (
                                            <Button
                                                className="flex-1"
                                                onClick={() => handleStatusUpdate(order.id, 'ready')}
                                                style={{ background: '#10b981' }}
                                            >
                                                <Check size={18} /> Siap Antar
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {/* Ready Orders Panel */}
                <div>
                    <div
                        className="rounded-xl p-4"
                        style={{ background: 'linear-gradient(135deg, #10b981, #059669)' }}
                    >
                        <div className="flex items-center gap-2 mb-4">
                            <Bell size={24} />
                            <h2 className="text-xl font-bold">Siap Antar</h2>
                        </div>

                        {readyOrders.length === 0 ? (
                            <p className="text-center py-8 opacity-70">Tidak ada order siap</p>
                        ) : (
                            <div className="space-y-2">
                                {readyOrders.map(order => (
                                    <div
                                        key={order.id}
                                        className="p-3 rounded-lg flex justify-between items-center"
                                        style={{ background: 'rgba(255,255,255,0.2)' }}
                                    >
                                        <div>
                                            <span className="font-bold">#{order.order_number}</span>
                                            {order.table_number && (
                                                <p className="text-sm opacity-80">{order.table_number}</p>
                                            )}
                                            {order.customer_name && (
                                                <p className="text-xs opacity-70">{order.customer_name}</p>
                                            )}
                                        </div>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => handleStatusUpdate(order.id, 'completed')}
                                            style={{ background: 'rgba(255,255,255,0.3)' }}
                                        >
                                            <Check size={16} />
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Stats */}
                    <div className="mt-4 grid grid-cols-2 gap-2">
                        <div className="p-3 rounded-lg text-center" style={{ background: '#1e293b' }}>
                            <p className="text-2xl font-bold text-yellow-400">
                                {orders.filter(o => o.status === 'pending').length}
                            </p>
                            <p className="text-xs text-gray-400">Menunggu</p>
                        </div>
                        <div className="p-3 rounded-lg text-center" style={{ background: '#1e293b' }}>
                            <p className="text-2xl font-bold text-blue-400">
                                {orders.filter(o => o.status === 'processing').length}
                            </p>
                            <p className="text-xs text-gray-400">Diproses</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
