import React, { useState, useMemo, useCallback } from 'react';
import { Head, router } from '@inertiajs/react';
import {
    Search,
    Plus,
    Minus,
    Trash2,
    ShoppingCart,
    Clock,
    CreditCard,
    Banknote,
    QrCode,
    Check,
    ArrowLeft,
    Play,
    Receipt,
    Users,
    X
} from 'lucide-react';
import { Button, Modal, Input, Badge, cn, useToast } from '@/Components/ui';
import { ProductImage } from '@/Components/ProductImage';
import type { Product, Category, Customer, Shift, Store } from '@/types';

interface CartItem {
    id: string;
    product: Product;
    quantity: number;
    unit_price: number;
    discount: number;
    modifiers: Array<{
        modifier_option_id: number;
        name: string;
        price: number;
    }>;
    notes?: string;
}

interface TableOption {
    id: number;
    name: string;
    capacity: number;
    zone: string;
}

interface DiscountOption {
    id: number;
    name: string;
    code: string;
    type: 'percentage' | 'fixed';
    value: number;
    min_order_amount: number | null;
}

interface POSProps {
    categories: Category[];
    products: Product[];
    customers: Customer[];
    openOrders: any[];
    currentShift: Shift | null;
    store: Store;
    tables: TableOption[];
    discounts: DiscountOption[];
}

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(amount);
};

export default function POSIndex({
    categories = [],
    products = [],
    customers = [],
    openOrders = [],
    currentShift,
    store,
    tables = [],
    discounts = [],
}: POSProps) {
    const [cart, setCart] = useState<CartItem[]>([]);
    const [selectedCategory, setSelectedCategory] = useState<number | null>(null);
    const [searchQuery, setSearchQuery] = useState('');
    const [selectedCustomer, setSelectedCustomer] = useState<Customer | null>(null);
    const [orderType, setOrderType] = useState<'dine_in' | 'takeaway' | 'delivery'>('dine_in');
    const [tableNumber, setTableNumber] = useState('');
    const [selectedTable, setSelectedTable] = useState<TableOption | null>(null);
    const [selectedDiscount, setSelectedDiscount] = useState<DiscountOption | null>(null);
    const [voucherCode, setVoucherCode] = useState('');
    const [voucherError, setVoucherError] = useState('');
    const [orderNotes, setOrderNotes] = useState('');
    const [isPaymentModalOpen, setIsPaymentModalOpen] = useState(false);
    const [isShiftModalOpen, setIsShiftModalOpen] = useState(!currentShift);
    const [isCloseShiftModalOpen, setIsCloseShiftModalOpen] = useState(false);
    const [isSuccessModalOpen, setIsSuccessModalOpen] = useState(false);
    const [successData, setSuccessData] = useState<{ change: number; orderId: number } | null>(null);
    const [isShiftClosedModalOpen, setIsShiftClosedModalOpen] = useState(false);
    const [shiftSummary, setShiftSummary] = useState<{ expected: number; actual: number; difference: number } | null>(null);
    const [isProcessing, setIsProcessing] = useState(false);
    const [paymentMethod, setPaymentMethod] = useState<'cash' | 'card' | 'transfer' | 'qris'>('cash');
    const [paidAmount, setPaidAmount] = useState('');
    const [openingCash, setOpeningCash] = useState('');
    const [closingCash, setClosingCash] = useState('');
    const [shiftError, setShiftError] = useState('');
    const [isCustomerModalOpen, setIsCustomerModalOpen] = useState(false);
    const [customerSearch, setCustomerSearch] = useState('');

    // Modifier Modal
    const [isModifierModalOpen, setIsModifierModalOpen] = useState(false);
    const [selectedProductForModifier, setSelectedProductForModifier] = useState<Product | null>(null);
    const [selectedModifierOptions, setSelectedModifierOptions] = useState<Map<number, number[]>>(new Map());

    // Apply voucher code
    const applyVoucher = () => {
        if (!voucherCode.trim()) {
            setVoucherError('Masukkan kode voucher');
            return;
        }
        const foundDiscount = discounts.find(d => d.code.toLowerCase() === voucherCode.trim().toLowerCase());
        if (foundDiscount) {
            if (foundDiscount.min_order_amount && cartSummary.subtotal < foundDiscount.min_order_amount) {
                setVoucherError(`Min. order ${formatCurrency(foundDiscount.min_order_amount)}`);
                return;
            }
            setSelectedDiscount(foundDiscount);
            setVoucherError('');
        } else {
            setVoucherError('Kode voucher tidak valid');
            setSelectedDiscount(null);
        }
    };

    const removeVoucher = () => {
        setSelectedDiscount(null);
        setVoucherCode('');
        setVoucherError('');
    };

    const filteredCustomers = useMemo(() => {
        if (!customerSearch) return customers.slice(0, 10);
        return customers.filter(c =>
            c.name.toLowerCase().includes(customerSearch.toLowerCase()) ||
            c.phone?.toLowerCase().includes(customerSearch.toLowerCase())
        ).slice(0, 10);
    }, [customers, customerSearch]);

    const filteredProducts = useMemo(() => {
        let filtered = products || [];
        if (selectedCategory) {
            filtered = filtered.filter(p => p.category_id === selectedCategory);
        }
        if (searchQuery) {
            const query = searchQuery.toLowerCase();
            filtered = filtered.filter(p =>
                p.name.toLowerCase().includes(query) ||
                p.sku?.toLowerCase().includes(query) ||
                p.barcode?.toLowerCase().includes(query)
            );
        }
        return filtered.filter(p => p.is_active);
    }, [products, selectedCategory, searchQuery]);

    const cartSummary = useMemo(() => {
        let subtotal = 0;
        let itemsCount = 0;
        cart.forEach(item => {
            const modifiersTotal = item.modifiers.reduce((sum, m) => sum + (Number(m.price) || 0), 0);
            subtotal += ((Number(item.unit_price) || 0) + modifiersTotal) * item.quantity - (Number(item.discount) || 0);
            itemsCount += item.quantity;
        });

        // Calculate discount from selected discount
        let discountAmount = 0;
        if (selectedDiscount) {
            if (selectedDiscount.min_order_amount && subtotal < selectedDiscount.min_order_amount) {
                // Minimum not met, no discount
                discountAmount = 0;
            } else if (selectedDiscount.type === 'percentage') {
                discountAmount = subtotal * (selectedDiscount.value / 100);
            } else {
                discountAmount = selectedDiscount.value;
            }
        }

        const afterDiscount = subtotal - discountAmount;

        // Calculate tax based on store settings
        const taxEnabled = store?.settings?.tax_enabled ?? false;
        const taxRate = store?.tax_rate ?? 0;
        const tax = taxEnabled && taxRate > 0 ? afterDiscount * (taxRate / 100) : 0;

        // Calculate service charge if enabled
        const serviceChargeEnabled = store?.settings?.service_charge_enabled ?? false;
        const serviceChargeRate = store?.settings?.service_charge_percentage ?? (store?.service_charge ?? 0);
        const serviceCharge = serviceChargeEnabled && serviceChargeRate > 0 ? afterDiscount * (serviceChargeRate / 100) : 0;

        const total = afterDiscount + tax + serviceCharge;
        return { subtotal, discountAmount, tax, serviceCharge, total, itemsCount, taxRate, serviceChargeRate, taxEnabled, serviceChargeEnabled };
    }, [cart, store, selectedDiscount]);

    // Handle product click - check if has modifiers
    const handleProductClick = useCallback((product: Product) => {
        const productModifiers = (product as any).modifiers;
        if (productModifiers && productModifiers.length > 0) {
            // Open modifier modal
            setSelectedProductForModifier(product);
            setSelectedModifierOptions(new Map());
            setIsModifierModalOpen(true);
        } else {
            // Directly add to cart
            addToCartDirect(product, []);
        }
    }, []);

    // Add to cart directly (without modifiers or after modifier selection)
    const addToCartDirect = useCallback((product: Product, modifiers: Array<{ modifier_option_id: number; name: string; price: number }>) => {
        setCart(prev => {
            // Create a sorted key from modifier option IDs to compare
            const modifierKey = modifiers.map(m => m.modifier_option_id).sort((a, b) => a - b).join('-');

            // Find existing item with same product AND same modifiers
            const existingItem = prev.find(item => {
                if (item.product.id !== product.id) return false;
                const itemModifierKey = item.modifiers.map(m => m.modifier_option_id).sort((a, b) => a - b).join('-');
                return modifierKey === itemModifierKey;
            });

            // Calculate current quantity in cart for this product
            const currentQtyInCart = prev
                .filter(item => item.product.id === product.id)
                .reduce((sum, item) => sum + item.quantity, 0);

            // Check stock if product tracks stock
            if (product.track_stock && product.stock_quantity !== undefined) {
                const newQty = currentQtyInCart + 1;
                if (newQty > product.stock_quantity) {
                    setShiftError(`Stok ${product.name} tidak mencukupi (tersedia: ${product.stock_quantity})`);
                    return prev; // Don't add to cart
                }
            }

            if (existingItem) {
                // Increment quantity of existing item
                return prev.map(item =>
                    item.id === existingItem.id
                        ? { ...item, quantity: item.quantity + 1 }
                        : item
                );
            }

            // Add new item with modifiers
            return [...prev, {
                id: `${product.id}-${Date.now()}`,
                product,
                quantity: 1,
                unit_price: product.price,
                discount: 0,
                modifiers,
            }];
        });
    }, []);

    // Confirm modifier selection and add to cart
    const confirmModifierSelection = useCallback(() => {
        if (!selectedProductForModifier) return;

        const productModifiers = (selectedProductForModifier as any).modifiers || [];
        const selectedMods: Array<{ modifier_option_id: number; name: string; price: number }> = [];

        // Collect selected options
        selectedModifierOptions.forEach((optionIds, modifierId) => {
            const modifier = productModifiers.find((m: any) => m.id === modifierId);
            if (modifier) {
                optionIds.forEach(optId => {
                    const option = modifier.options.find((o: any) => o.id === optId);
                    if (option) {
                        selectedMods.push({
                            modifier_option_id: option.id,
                            name: `${modifier.name}: ${option.name}`,
                            price: option.price,
                        });
                    }
                });
            }
        });

        addToCartDirect(selectedProductForModifier, selectedMods);
        setIsModifierModalOpen(false);
        setSelectedProductForModifier(null);
        setSelectedModifierOptions(new Map());
    }, [selectedProductForModifier, selectedModifierOptions, addToCartDirect]);

    // Toggle modifier option selection
    const toggleModifierOption = useCallback((modifierId: number, optionId: number, maxSelections: number) => {
        setSelectedModifierOptions(prev => {
            const newMap = new Map(prev);
            const current = newMap.get(modifierId) || [];

            if (current.includes(optionId)) {
                // Remove option
                newMap.set(modifierId, current.filter(id => id !== optionId));
            } else {
                // Add option (respect max selections)
                if (maxSelections === 1) {
                    newMap.set(modifierId, [optionId]);
                } else if (current.length < maxSelections) {
                    newMap.set(modifierId, [...current, optionId]);
                }
            }
            return newMap;
        });
    }, []);

    // Legacy addToCart for compatibility
    const addToCart = useCallback((product: Product) => {
        handleProductClick(product);
    }, [handleProductClick]);

    const updateQuantity = useCallback((itemId: string, delta: number) => {
        setCart(prev => prev.map(item => {
            if (item.id === itemId) {
                const newQty = Math.max(0, item.quantity + delta);

                // Check stock when increasing quantity
                if (delta > 0 && item.product.track_stock && item.product.stock_quantity !== undefined) {
                    // Calculate total quantity of this product in cart
                    const otherItemsQty = prev
                        .filter(i => i.product.id === item.product.id && i.id !== itemId)
                        .reduce((sum, i) => sum + i.quantity, 0);

                    if (newQty + otherItemsQty > item.product.stock_quantity) {
                        setShiftError(`Stok ${item.product.name} tidak mencukupi (tersedia: ${item.product.stock_quantity})`);
                        return item; // Don't change quantity
                    }
                }

                return { ...item, quantity: newQty };
            }
            return item;
        }).filter(item => item.quantity > 0));
    }, []);

    const removeFromCart = useCallback((itemId: string) => {
        setCart(prev => prev.filter(item => item.id !== itemId));
    }, []);

    const clearCart = useCallback(() => {
        setCart([]);
        setSelectedCustomer(null);
        setOrderNotes('');
        setTableNumber('');
    }, []);

    const handleOpenShift = async () => {
        if (!openingCash) return;
        setIsProcessing(true);
        setShiftError('');
        try {
            const response = await fetch('/shifts/open', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ opening_cash: parseFloat(openingCash) }),
            });
            const data = await response.json();
            if (data.success) {
                setIsShiftModalOpen(false);
                window.location.reload();
            } else {
                setShiftError(data.message || 'Gagal membuka shift');
            }
        } catch (error) {
            console.error('Error opening shift:', error);
            setShiftError('Terjadi kesalahan saat membuka shift');
        } finally {
            setIsProcessing(false);
        }
    };

    const handleCloseShift = async () => {
        if (!closingCash) return;
        setIsProcessing(true);
        setShiftError('');
        try {
            const response = await fetch('/shifts/close', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ closing_cash: parseFloat(closingCash) }),
            });
            const data = await response.json();
            if (data.success) {
                setIsCloseShiftModalOpen(false);
                // Calculate shift summary
                const actual = parseFloat(closingCash);
                const expected = data.shift?.expected_cash || actual;
                const difference = actual - expected;
                setShiftSummary({ expected, actual, difference });
                setIsShiftClosedModalOpen(true);
            } else {
                setShiftError(data.message || 'Gagal menutup shift');
            }
        } catch (error) {
            console.error('Error closing shift:', error);
            setShiftError('Terjadi kesalahan saat menutup shift');
        } finally {
            setIsProcessing(false);
        }
    };

    const handlePayment = async () => {
        if (cart.length === 0) return;
        setIsProcessing(true);
        setShiftError('');
        try {
            const orderResponse = await fetch('/pos/orders', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                body: JSON.stringify({
                    items: cart.map(item => ({
                        product_id: item.product.id,
                        quantity: item.quantity,
                        unit_price: item.unit_price,
                        discount_amount: item.discount,
                        notes: item.notes,
                        modifiers: item.modifiers,
                    })),
                    customer_id: selectedCustomer?.id,
                    order_type: orderType,
                    table_number: tableNumber || null,
                    discount_id: selectedDiscount?.id || null,
                    discount_amount: cartSummary.discountAmount,
                    notes: orderNotes || null,
                    idempotency_key: `order-${Date.now()}-${Math.random().toString(36).substr(2, 9)}`,
                }),
            });
            const orderData = await orderResponse.json();
            if (!orderData.success) {
                // Show error message to user
                setShiftError(orderData.message || 'Gagal membuat order');
                setIsPaymentModalOpen(false);
                return;
            }
            const paid = parseFloat(paidAmount) || cartSummary.total;
            const paymentResponse = await fetch(`/pos/orders/${orderData.order.id}/pay`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                body: JSON.stringify({
                    payments: [{ payment_method: paymentMethod, amount: paid }],
                }),
            });
            const paymentData = await paymentResponse.json();
            if (paymentData.success) {
                const orderId = orderData.order.id;
                const change = paid - cartSummary.total;

                // Clear cart first
                clearCart();
                setIsPaymentModalOpen(false);
                setPaidAmount('')
                removeVoucher();

                // Open receipt in new window for printing
                const receiptWindow = window.open(`/receipt/${orderId}`, '_blank', 'width=400,height=600');

                // Auto print after short delay
                if (receiptWindow) {
                    receiptWindow.onload = () => {
                        setTimeout(() => {
                            receiptWindow.print();
                        }, 500);
                    };
                }

                // Show success modal instead of alert
                setSuccessData({ change, orderId });
                setIsSuccessModalOpen(true);

                // Reload the page after 2 seconds to refresh stock data
                setTimeout(() => {
                    window.location.reload();
                }, 2000);
            } else {
                setShiftError(paymentData.message || 'Pembayaran gagal');
            }
        } catch (error) {
            console.error('Error processing payment:', error);
            setShiftError('Terjadi kesalahan saat memproses pembayaran.');
        } finally {
            setIsProcessing(false);
        }
    };

    const quickCashAmounts = [50000, 100000, 150000, 200000, 250000, 300000];

    return (
        <>
            <Head title="POS - Kasir" />

            <div className="h-screen flex overflow-hidden" style={{ background: 'var(--bg-primary)' }}>
                {/* Left Panel - Products */}
                <div className="flex-1 flex flex-col min-w-0">
                    {/* Header */}
                    <header className="h-16 flex items-center justify-between px-4 border-b"
                        style={{ background: 'var(--bg-secondary)', borderColor: 'var(--border-primary)' }}>
                        <div className="flex items-center gap-4">
                            <Button variant="ghost" size="sm" onClick={() => router.visit('/dashboard')}>
                                <ArrowLeft size={20} />
                            </Button>
                            <div className="flex items-center gap-2">
                                <div className="w-8 h-8 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-lg flex items-center justify-center">
                                    <span className="text-white font-bold text-sm">W</span>
                                </div>
                                <span className="font-semibold text-lg hidden sm:inline">WePOS Kasir</span>
                            </div>
                        </div>

                        <div style={{ flex: 1, maxWidth: '28rem', margin: '0 1rem' }}>
                            <div style={{ position: 'relative', display: 'flex', alignItems: 'center' }}>
                                <Search
                                    size={18}
                                    style={{
                                        position: 'absolute',
                                        left: '12px',
                                        color: '#9ca3af',
                                        pointerEvents: 'none'
                                    }}
                                />
                                <input
                                    type="text"
                                    placeholder="Cari produk..."
                                    style={{
                                        width: '100%',
                                        padding: '10px 16px 10px 40px',
                                        borderRadius: '12px',
                                        border: '1px solid var(--border-primary)',
                                        background: 'var(--bg-tertiary)',
                                        color: 'var(--text-primary)',
                                        fontSize: '14px',
                                        outline: 'none'
                                    }}
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                />
                            </div>
                        </div>

                        <div style={{ display: 'flex', alignItems: 'center', gap: '12px' }}>
                            {currentShift ? (
                                <button
                                    onClick={() => setIsCloseShiftModalOpen(true)}
                                    style={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: '8px',
                                        padding: '6px 12px',
                                        borderRadius: '8px',
                                        background: 'rgba(16, 185, 129, 0.15)',
                                        border: 'none',
                                        cursor: 'pointer'
                                    }}
                                    title="Klik untuk tutup shift"
                                >
                                    <div style={{
                                        width: '8px',
                                        height: '8px',
                                        borderRadius: '50%',
                                        background: '#10b981',
                                        animation: 'pulse 2s infinite'
                                    }} />
                                    <span style={{ fontSize: '14px', color: '#10b981' }}>
                                        Shift Aktif
                                    </span>
                                </button>
                            ) : (
                                <button
                                    onClick={() => setIsShiftModalOpen(true)}
                                    style={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: '8px',
                                        padding: '6px 12px',
                                        borderRadius: '8px',
                                        background: 'rgba(239, 68, 68, 0.15)',
                                        border: 'none',
                                        cursor: 'pointer'
                                    }}
                                    title="Klik untuk buka shift"
                                >
                                    <div style={{
                                        width: '8px',
                                        height: '8px',
                                        borderRadius: '50%',
                                        background: '#ef4444'
                                    }} />
                                    <span style={{ fontSize: '14px', color: '#ef4444' }}>
                                        Belum Buka Shift
                                    </span>
                                </button>
                            )}
                        </div>
                    </header>

                    {/* Categories */}
                    <div className="px-4 py-3 border-b overflow-x-auto"
                        style={{ background: 'var(--bg-secondary)', borderColor: 'var(--border-primary)' }}>
                        <div className="flex gap-2 min-w-max">
                            <button
                                className={cn(
                                    'px-4 py-2 rounded-full text-sm font-medium whitespace-nowrap transition-all',
                                    selectedCategory === null
                                        ? 'bg-gradient-to-r from-indigo-500 to-purple-600 text-white shadow-lg'
                                        : 'text-secondary hover:text-primary'
                                )}
                                style={selectedCategory !== null ? { background: 'var(--bg-tertiary)' } : {}}
                                onClick={() => setSelectedCategory(null)}
                            >
                                Semua
                            </button>
                            {(categories || []).map((category) => (
                                <button
                                    key={category.id}
                                    className={cn(
                                        'px-4 py-2 rounded-full text-sm font-medium whitespace-nowrap transition-all',
                                        selectedCategory === category.id
                                            ? 'bg-gradient-to-r from-indigo-500 to-purple-600 text-white shadow-lg'
                                            : 'text-secondary hover:text-primary'
                                    )}
                                    style={selectedCategory !== category.id ? { background: 'var(--bg-tertiary)' } : {}}
                                    onClick={() => setSelectedCategory(category.id)}
                                >
                                    {category.name}
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Products Grid */}
                    <div className="flex-1 overflow-y-auto p-4">
                        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-3">
                            {filteredProducts.map((product) => {
                                const isOutOfStock = product.track_stock && product.stock_quantity <= 0;
                                const cartQty = cart
                                    .filter(item => item.product.id === product.id)
                                    .reduce((sum, item) => sum + item.quantity, 0);
                                const remainingStock = product.track_stock ? product.stock_quantity - cartQty : Infinity;

                                return (
                                    <button
                                        key={product.id}
                                        onClick={() => !isOutOfStock && remainingStock > 0 && addToCart(product)}
                                        disabled={isOutOfStock || remainingStock <= 0}
                                        className={cn(
                                            "rounded-xl text-left transition-all overflow-hidden group",
                                            isOutOfStock || remainingStock <= 0
                                                ? "opacity-50 cursor-not-allowed"
                                                : "hover:scale-[1.02] active:scale-[0.98]"
                                        )}
                                        style={{
                                            background: 'var(--bg-secondary)',
                                            border: '1px solid var(--border-primary)'
                                        }}
                                    >
                                        <div className="aspect-square overflow-hidden relative">
                                            <ProductImage
                                                src={product.image}
                                                name={product.name}
                                                className="group-hover:scale-105 transition-transform duration-300"
                                            />
                                            {isOutOfStock && (
                                                <div className="absolute inset-0 bg-black/60 flex items-center justify-center">
                                                    <span className="text-white font-bold text-sm bg-red-500 px-3 py-1 rounded-full">
                                                        Habis
                                                    </span>
                                                </div>
                                            )}
                                            {cartQty > 0 && (
                                                <div className="absolute top-2 right-2 bg-indigo-500 text-white text-xs font-bold w-6 h-6 rounded-full flex items-center justify-center">
                                                    {cartQty}
                                                </div>
                                            )}
                                        </div>
                                        <div className="p-3">
                                            <h3 className="font-medium text-sm truncate group-hover:text-indigo-400 transition-colors"
                                                style={{ color: 'var(--text-primary)' }}>
                                                {product.name}
                                            </h3>
                                            <div className="flex items-center justify-between mt-1">
                                                <p className="font-bold" style={{ color: 'var(--color-primary-400)' }}>
                                                    {formatCurrency(product.price)}
                                                </p>
                                                {product.track_stock && (
                                                    <span className={cn(
                                                        "text-xs px-2 py-0.5 rounded-full",
                                                        product.stock_quantity <= 0
                                                            ? "bg-red-500/20 text-red-400"
                                                            : product.stock_quantity <= (product.low_stock_threshold || 10)
                                                                ? "bg-yellow-500/20 text-yellow-400"
                                                                : "bg-green-500/20 text-green-400"
                                                    )}>
                                                        {product.stock_quantity}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>

                        {filteredProducts.length === 0 && (
                            <div className="flex flex-col items-center justify-center h-64"
                                style={{ color: 'var(--text-muted)' }}>
                                <ShoppingCart size={48} className="mb-4 opacity-50" />
                                <p>Tidak ada produk ditemukan</p>
                            </div>
                        )}
                    </div>
                </div>

                {/* Right Panel - Cart */}
                <div className="w-80 lg:w-96 flex flex-col border-l"
                    style={{ background: 'var(--bg-secondary)', borderColor: 'var(--border-primary)' }}>
                    {/* Cart Header */}
                    <div className="p-4 border-b" style={{ borderColor: 'var(--border-primary)' }}>
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-lg font-semibold flex items-center gap-2">
                                <ShoppingCart size={20} />
                                Keranjang
                                {cartSummary.itemsCount > 0 && (
                                    <Badge variant="primary">{cartSummary.itemsCount}</Badge>
                                )}
                            </h2>
                            {cart.length > 0 && (
                                <Button variant="ghost" size="sm" onClick={clearCart}>
                                    <Trash2 size={16} />
                                </Button>
                            )}
                        </div>
                        <div className="flex gap-2">
                            {(['dine_in', 'takeaway', 'delivery'] as const).map((type) => (
                                <button
                                    key={type}
                                    className={cn(
                                        'flex-1 py-2 rounded-lg text-xs font-medium transition-all',
                                        orderType === type
                                            ? 'bg-gradient-to-r from-indigo-500 to-purple-600 text-white'
                                            : ''
                                    )}
                                    style={orderType !== type ? {
                                        background: 'var(--bg-tertiary)',
                                        color: 'var(--text-secondary)'
                                    } : {}}
                                    onClick={() => setOrderType(type)}
                                >
                                    {type === 'dine_in' ? 'Dine In' : type === 'takeaway' ? 'Take Away' : 'Delivery'}
                                </button>
                            ))}
                        </div>

                        {/* Customer Selection */}
                        <div className="mt-3">
                            <button
                                onClick={() => setIsCustomerModalOpen(true)}
                                className="w-full flex items-center gap-2 px-3 py-2 rounded-lg text-xs transition-all"
                                style={{
                                    background: selectedCustomer ? 'rgba(99, 102, 241, 0.15)' : 'var(--bg-tertiary)',
                                    border: selectedCustomer ? '1px solid rgba(99, 102, 241, 0.3)' : '1px solid transparent'
                                }}
                            >
                                <Users size={14} style={{ color: selectedCustomer ? 'var(--color-primary-400)' : 'var(--text-muted)' }} />
                                <span className="truncate" style={{ color: selectedCustomer ? 'var(--color-primary-400)' : 'var(--text-muted)' }}>
                                    {selectedCustomer ? selectedCustomer.name : 'Pilih Pelanggan'}
                                </span>
                            </button>
                        </div>

                        {/* Table Selection for Dine In */}
                        {orderType === 'dine_in' && (
                            <div className="mt-2">
                                <select
                                    value={selectedTable?.id || ''}
                                    onChange={(e) => {
                                        const table = tables.find(t => t.id === parseInt(e.target.value));
                                        setSelectedTable(table || null);
                                        setTableNumber(table?.name || '');
                                    }}
                                    className="w-full px-3 py-2 rounded-lg text-xs"
                                    style={{
                                        background: selectedTable ? 'rgba(99, 102, 241, 0.15)' : 'var(--bg-tertiary)',
                                        border: selectedTable ? '1px solid rgba(99, 102, 241, 0.3)' : '1px solid transparent',
                                        color: selectedTable ? 'var(--color-primary-400)' : 'var(--text-secondary)'
                                    }}
                                >
                                    <option value="">🪑 Pilih Meja</option>
                                    {tables.map((table) => (
                                        <option key={table.id} value={table.id}>
                                            {table.name} ({table.capacity} orang) {table.zone && `- ${table.zone}`}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}

                        {/* Voucher Code Input */}
                        {cart.length > 0 && (
                            <div className="mt-3">
                                {selectedDiscount ? (
                                    <div className="flex items-center gap-2 px-3 py-2 rounded-lg"
                                        style={{ background: 'rgba(16, 185, 129, 0.15)', border: '1px solid rgba(16, 185, 129, 0.3)' }}>
                                        <span className="text-xs flex-1" style={{ color: 'var(--color-success-500)' }}>
                                            ✓ <strong>{selectedDiscount.code}</strong> - {selectedDiscount.name}
                                            <span className="ml-1 opacity-75">
                                                ({selectedDiscount.type === 'percentage' ? `${selectedDiscount.value}%` : formatCurrency(selectedDiscount.value)})
                                            </span>
                                        </span>
                                        <button
                                            onClick={removeVoucher}
                                            className="p-1 rounded hover:opacity-75"
                                            style={{ color: 'var(--color-danger-500)' }}
                                        >
                                            <X size={14} />
                                        </button>
                                    </div>
                                ) : (
                                    <div>
                                        <div className="flex gap-2">
                                            <input
                                                type="text"
                                                value={voucherCode}
                                                onChange={(e) => {
                                                    setVoucherCode(e.target.value.toUpperCase());
                                                    setVoucherError('');
                                                }}
                                                placeholder="Kode Voucher"
                                                className="flex-1 px-3 py-2 rounded-lg text-xs"
                                                style={{
                                                    background: 'var(--bg-tertiary)',
                                                    border: voucherError ? '1px solid var(--color-danger-500)' : '1px solid transparent',
                                                    color: 'inherit'
                                                }}
                                                onKeyDown={(e) => e.key === 'Enter' && applyVoucher()}
                                            />
                                            <button
                                                onClick={applyVoucher}
                                                className="px-4 py-2 rounded-lg text-xs font-medium transition-all"
                                                style={{ background: 'var(--color-primary-500)', color: 'white' }}
                                            >
                                                Pakai
                                            </button>
                                        </div>
                                        {voucherError && (
                                            <p className="text-xs mt-1" style={{ color: 'var(--color-danger-500)' }}>
                                                {voucherError}
                                            </p>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}
                    </div>

                    {/* Cart Items */}
                    <div className="flex-1 overflow-y-auto p-4">
                        {cart.length === 0 ? (
                            <div className="flex flex-col items-center justify-center h-full"
                                style={{ color: 'var(--text-muted)' }}>
                                <ShoppingCart size={48} className="mb-4 opacity-50" />
                                <p className="text-center">Keranjang kosong</p>
                                <p className="text-sm text-center mt-1">Tap produk untuk menambahkan</p>
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {cart.map((item) => (
                                    <div key={item.id} className="rounded-xl p-3"
                                        style={{ background: 'var(--bg-tertiary)' }}>
                                        <div className="flex gap-3">
                                            <div className="w-12 h-12 rounded-lg overflow-hidden flex-shrink-0">
                                                <ProductImage src={item.product.image} name={item.product.name} size="sm" />
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <h4 className="font-medium text-sm truncate">{item.product.name}</h4>
                                                <p className="text-xs" style={{ color: 'var(--text-muted)' }}>
                                                    {formatCurrency(Number(item.unit_price) || 0)}
                                                    {item.modifiers.length > 0 && (
                                                        <span className="ml-1" style={{ color: 'var(--color-success-500)' }}>
                                                            +{formatCurrency(item.modifiers.reduce((s, m) => s + (Number(m.price) || 0), 0))}
                                                        </span>
                                                    )}
                                                </p>
                                                {item.modifiers.length > 0 && (
                                                    <div className="flex flex-wrap gap-1 mt-1">
                                                        {item.modifiers.map((mod, idx) => (
                                                            <span key={idx} className="text-xs px-1.5 py-0.5 rounded"
                                                                style={{ background: 'rgba(99, 102, 241, 0.15)', color: 'var(--color-primary-400)' }}>
                                                                {mod.name.split(': ')[1] || mod.name}
                                                            </span>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>
                                            <button
                                                onClick={() => removeFromCart(item.id)}
                                                className="p-1 hover:opacity-75 transition-opacity"
                                                style={{ color: 'var(--color-danger-500)' }}
                                            >
                                                <Trash2 size={16} />
                                            </button>
                                        </div>
                                        <div className="flex items-center justify-between mt-3">
                                            <div className="flex items-center gap-2">
                                                <button
                                                    onClick={() => updateQuantity(item.id, -1)}
                                                    className="w-8 h-8 rounded-lg flex items-center justify-center transition-colors hover:opacity-75"
                                                    style={{ background: 'var(--bg-secondary)' }}
                                                >
                                                    <Minus size={16} />
                                                </button>
                                                <span className="w-8 text-center font-semibold">{item.quantity}</span>
                                                <button
                                                    onClick={() => updateQuantity(item.id, 1)}
                                                    className="w-8 h-8 rounded-lg flex items-center justify-center transition-colors hover:opacity-75"
                                                    style={{ background: 'var(--bg-secondary)' }}
                                                >
                                                    <Plus size={16} />
                                                </button>
                                            </div>
                                            <span className="font-semibold">
                                                {formatCurrency(((Number(item.unit_price) || 0) + item.modifiers.reduce((s, m) => s + (Number(m.price) || 0), 0)) * item.quantity)}
                                            </span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Cart Summary */}
                    <div className="border-t p-4"
                        style={{ background: 'var(--bg-tertiary)', borderColor: 'var(--border-primary)' }}>
                        <div className="space-y-2 mb-4">
                            <div className="flex justify-between text-sm">
                                <span style={{ color: 'var(--text-muted)' }}>Subtotal</span>
                                <span>{formatCurrency(cartSummary.subtotal)}</span>
                            </div>
                            {cartSummary.discountAmount > 0 && (
                                <div className="flex justify-between text-sm">
                                    <span style={{ color: 'var(--color-success-500)' }}>
                                        Diskon {selectedDiscount?.code && `(${selectedDiscount.code})`}
                                    </span>
                                    <span style={{ color: 'var(--color-success-500)' }}>
                                        -{formatCurrency(cartSummary.discountAmount)}
                                    </span>
                                </div>
                            )}
                            {cartSummary.taxEnabled && cartSummary.tax > 0 && (
                                <div className="flex justify-between text-sm">
                                    <span style={{ color: 'var(--text-muted)' }}>
                                        Pajak ({cartSummary.taxRate}%)
                                    </span>
                                    <span>{formatCurrency(cartSummary.tax)}</span>
                                </div>
                            )}
                            {cartSummary.serviceChargeEnabled && cartSummary.serviceCharge > 0 && (
                                <div className="flex justify-between text-sm">
                                    <span style={{ color: 'var(--text-muted)' }}>
                                        Service ({cartSummary.serviceChargeRate}%)
                                    </span>
                                    <span>{formatCurrency(cartSummary.serviceCharge)}</span>
                                </div>
                            )}
                            <div className="flex justify-between text-lg font-bold pt-2 border-t"
                                style={{ borderColor: 'var(--border-primary)' }}>
                                <span>Total</span>
                                <span style={{ color: 'var(--color-primary-400)' }}>
                                    {formatCurrency(cartSummary.total)}
                                </span>
                            </div>
                        </div>
                        <Button
                            variant="primary"
                            size="lg"
                            className="w-full"
                            disabled={cart.length === 0 || !currentShift}
                            onClick={() => setIsPaymentModalOpen(true)}
                        >
                            <CreditCard size={20} />
                            Bayar {formatCurrency(cartSummary.total)}
                        </Button>
                        {!currentShift && (
                            <p className="text-xs text-center mt-2" style={{ color: 'var(--color-warning-500)' }}>
                                Buka shift terlebih dahulu
                            </p>
                        )}
                    </div>
                </div>
            </div>

            {/* Shift Modal */}
            <Modal isOpen={isShiftModalOpen} onClose={() => router.visit('/dashboard')} title="Buka Shift" size="sm">
                <div className="space-y-4">
                    <div className="text-center mb-6">
                        <div className="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4"
                            style={{ background: 'rgba(99, 102, 241, 0.15)' }}>
                            <Clock size={32} style={{ color: 'var(--color-primary-400)' }} />
                        </div>
                        <h3 className="text-lg font-semibold">Mulai Shift Baru</h3>
                        <p className="text-sm mt-1" style={{ color: 'var(--text-muted)' }}>
                            Masukkan jumlah kas awal di laci
                        </p>
                    </div>

                    {shiftError && (
                        <div className="p-3 rounded-lg text-sm" style={{ background: 'rgba(239, 68, 68, 0.15)', color: 'var(--color-danger-500)' }}>
                            {shiftError}
                        </div>
                    )}

                    <Input
                        label="Kas Awal (Rp)"
                        type="number"
                        value={openingCash}
                        onChange={(e) => setOpeningCash(e.target.value)}
                        placeholder="100000"
                    />
                    <div className="flex gap-2 flex-wrap">
                        {[100000, 200000, 300000, 500000].map((amount) => (
                            <button
                                key={amount}
                                onClick={() => setOpeningCash(amount.toString())}
                                className="px-3 py-2 rounded-lg text-sm hover:opacity-75 transition-opacity"
                                style={{ background: 'var(--bg-tertiary)' }}
                            >
                                {formatCurrency(amount)}
                            </button>
                        ))}
                    </div>
                    <Button
                        variant="primary"
                        size="lg"
                        className="w-full mt-4"
                        onClick={handleOpenShift}
                        isLoading={isProcessing}
                        disabled={!openingCash}
                    >
                        <Play size={20} />
                        Buka Shift
                    </Button>
                    <Button variant="ghost" className="w-full" onClick={() => router.visit('/dashboard')}>
                        Kembali ke Dashboard
                    </Button>
                </div>
            </Modal>

            {/* Payment Modal */}
            <Modal isOpen={isPaymentModalOpen} onClose={() => setIsPaymentModalOpen(false)} title="Pembayaran" size="lg">
                <div className="space-y-6">
                    <div className="text-center py-4 rounded-xl" style={{ background: 'var(--bg-tertiary)' }}>
                        <p className="text-sm mb-1" style={{ color: 'var(--text-muted)' }}>Total Pembayaran</p>
                        <p className="text-3xl font-bold" style={{ color: 'var(--color-primary-400)' }}>
                            {formatCurrency(cartSummary.total)}
                        </p>
                    </div>

                    <div>
                        <p className="text-sm font-medium mb-3">Metode Pembayaran</p>
                        <div className="grid grid-cols-4 gap-2">
                            {[
                                { id: 'cash', icon: Banknote, label: 'Tunai' },
                                { id: 'card', icon: CreditCard, label: 'Kartu' },
                                { id: 'transfer', icon: Receipt, label: 'Transfer' },
                                { id: 'qris', icon: QrCode, label: 'QRIS' },
                            ].map(({ id, icon: Icon, label }) => (
                                <button
                                    key={id}
                                    onClick={() => setPaymentMethod(id as any)}
                                    className="p-4 rounded-xl border-2 transition-all flex flex-col items-center gap-2"
                                    style={{
                                        borderColor: paymentMethod === id ? 'var(--color-primary-500)' : 'var(--border-primary)',
                                        background: paymentMethod === id ? 'rgba(99, 102, 241, 0.1)' : 'transparent'
                                    }}
                                >
                                    <Icon size={24} style={{
                                        color: paymentMethod === id ? 'var(--color-primary-400)' : 'var(--text-muted)'
                                    }} />
                                    <span className="text-xs font-medium">{label}</span>
                                </button>
                            ))}
                        </div>
                    </div>

                    {paymentMethod === 'cash' && (
                        <div>
                            <Input
                                label="Jumlah Dibayar (Rp)"
                                type="number"
                                value={paidAmount}
                                onChange={(e) => setPaidAmount(e.target.value)}
                                placeholder={cartSummary.total.toString()}
                            />
                            <div className="flex gap-2 flex-wrap mt-3">
                                {quickCashAmounts.map((amount) => (
                                    <button
                                        key={amount}
                                        onClick={() => setPaidAmount(amount.toString())}
                                        className="px-3 py-2 rounded-lg text-sm transition-all"
                                        style={{
                                            background: parseFloat(paidAmount) === amount
                                                ? 'linear-gradient(135deg, var(--color-primary-500), var(--color-primary-600))'
                                                : 'var(--bg-tertiary)',
                                            color: parseFloat(paidAmount) === amount ? 'white' : 'inherit'
                                        }}
                                    >
                                        {formatCurrency(amount)}
                                    </button>
                                ))}
                                <button
                                    onClick={() => setPaidAmount(cartSummary.total.toString())}
                                    className="px-3 py-2 rounded-lg text-sm"
                                    style={{ background: 'rgba(16, 185, 129, 0.15)', color: 'var(--color-success-500)' }}
                                >
                                    Uang Pas
                                </button>
                            </div>
                            {parseFloat(paidAmount) >= cartSummary.total && (
                                <div className="mt-4 p-4 rounded-xl border"
                                    style={{ background: 'rgba(16, 185, 129, 0.1)', borderColor: 'rgba(16, 185, 129, 0.3)' }}>
                                    <div className="flex justify-between items-center">
                                        <span style={{ color: 'var(--color-success-500)' }}>Kembalian</span>
                                        <span className="text-2xl font-bold" style={{ color: 'var(--color-success-500)' }}>
                                            {formatCurrency(parseFloat(paidAmount) - cartSummary.total)}
                                        </span>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}

                    <div className="flex gap-3">
                        <Button variant="secondary" size="lg" className="flex-1" onClick={() => setIsPaymentModalOpen(false)}>
                            Batal
                        </Button>
                        <Button
                            variant="success"
                            size="lg"
                            className="flex-1"
                            onClick={handlePayment}
                            isLoading={isProcessing}
                            disabled={paymentMethod === 'cash' && parseFloat(paidAmount || '0') < cartSummary.total}
                        >
                            <Check size={20} />
                            Konfirmasi
                        </Button>
                    </div>
                </div>
            </Modal>

            {/* Close Shift Modal */}
            <Modal isOpen={isCloseShiftModalOpen} onClose={() => setIsCloseShiftModalOpen(false)} title="Tutup Shift" size="sm">
                <div className="space-y-4">
                    <div className="text-center mb-6">
                        <div className="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4"
                            style={{ background: 'rgba(239, 68, 68, 0.15)' }}>
                            <Clock size={32} style={{ color: 'var(--color-danger-500)' }} />
                        </div>
                        <h3 className="text-lg font-semibold">Tutup Shift</h3>
                        <p className="text-sm mt-1" style={{ color: 'var(--text-muted)' }}>
                            Masukkan jumlah kas akhir di laci
                        </p>
                    </div>

                    {shiftError && (
                        <div className="p-3 rounded-lg text-sm" style={{ background: 'rgba(239, 68, 68, 0.15)', color: 'var(--color-danger-500)' }}>
                            {shiftError}
                        </div>
                    )}

                    <Input
                        label="Kas Akhir (Rp)"
                        type="number"
                        value={closingCash}
                        onChange={(e) => setClosingCash(e.target.value)}
                        placeholder="Jumlah uang di laci"
                    />
                    <div className="flex gap-2 flex-wrap">
                        {[100000, 200000, 300000, 500000].map((amount) => (
                            <button
                                key={amount}
                                onClick={() => setClosingCash(amount.toString())}
                                className="px-3 py-2 rounded-lg text-sm hover:opacity-75 transition-opacity"
                                style={{ background: 'var(--bg-tertiary)' }}
                            >
                                {formatCurrency(amount)}
                            </button>
                        ))}
                    </div>
                    <Button
                        variant="danger"
                        size="lg"
                        className="w-full mt-4"
                        onClick={handleCloseShift}
                        isLoading={isProcessing}
                        disabled={!closingCash}
                    >
                        Tutup Shift
                    </Button>
                    <Button variant="ghost" className="w-full" onClick={() => setIsCloseShiftModalOpen(false)}>
                        Batal
                    </Button>
                </div>
            </Modal>

            {/* Payment Success Modal */}
            <Modal
                isOpen={isSuccessModalOpen}
                onClose={() => setIsSuccessModalOpen(false)}
                title=""
                size="sm"
            >
                <div style={{ textAlign: 'center', padding: '1rem' }}>
                    <div
                        style={{
                            width: '80px',
                            height: '80px',
                            borderRadius: '50%',
                            background: 'linear-gradient(135deg, #10b981, #059669)',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 1.5rem auto',
                            animation: 'pulse 1s ease-in-out infinite',
                        }}
                    >
                        <Check size={40} color="white" />
                    </div>

                    <h2 style={{ fontSize: '1.5rem', fontWeight: 'bold', marginBottom: '0.5rem', color: 'white' }}>
                        Pembayaran Berhasil!
                    </h2>

                    {successData && successData.change > 0 && (
                        <div
                            style={{
                                marginTop: '1rem',
                                padding: '1rem',
                                background: 'rgba(16, 185, 129, 0.15)',
                                borderRadius: '12px',
                                border: '1px solid rgba(16, 185, 129, 0.3)',
                            }}
                        >
                            <p style={{ color: '#9ca3af', fontSize: '0.875rem', marginBottom: '0.25rem' }}>
                                Kembalian
                            </p>
                            <p style={{ fontSize: '2rem', fontWeight: 'bold', color: '#10b981' }}>
                                {formatCurrency(successData.change)}
                            </p>
                        </div>
                    )}

                    <p style={{ color: '#9ca3af', marginTop: '1rem', fontSize: '0.875rem' }}>
                        Struk sedang dicetak...
                    </p>

                    <div style={{ display: 'flex', gap: '0.75rem', marginTop: '1.5rem' }}>
                        <Button
                            variant="secondary"
                            className="flex-1"
                            onClick={() => {
                                if (successData) {
                                    window.open(`/receipt/${successData.orderId}`, '_blank');
                                }
                            }}
                            leftIcon={<Receipt size={18} />}
                        >
                            Cetak Ulang
                        </Button>
                        <Button
                            className="flex-1"
                            onClick={() => {
                                setIsSuccessModalOpen(false);
                                setSuccessData(null);
                            }}
                        >
                            Transaksi Baru
                        </Button>
                    </div>
                </div>
            </Modal>

            {/* Shift Closed Modal */}
            <Modal
                isOpen={isShiftClosedModalOpen}
                onClose={() => {
                    setIsShiftClosedModalOpen(false);
                    router.visit('/dashboard');
                }}
                title=""
                size="sm"
            >
                <div style={{ textAlign: 'center', padding: '1rem' }}>
                    <div
                        style={{
                            width: '80px',
                            height: '80px',
                            borderRadius: '50%',
                            background: 'linear-gradient(135deg, #6366f1, #8b5cf6)',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 1.5rem auto',
                        }}
                    >
                        <Clock size={40} color="white" />
                    </div>

                    <h2 style={{ fontSize: '1.5rem', fontWeight: 'bold', marginBottom: '0.5rem', color: 'white' }}>
                        Shift Berhasil Ditutup!
                    </h2>

                    {shiftSummary && (
                        <div style={{ marginTop: '1.5rem' }}>
                            <div
                                style={{
                                    display: 'grid',
                                    gridTemplateColumns: '1fr 1fr',
                                    gap: '0.75rem',
                                    marginBottom: '1rem',
                                }}
                            >
                                <div
                                    style={{
                                        padding: '0.75rem',
                                        background: 'rgba(99, 102, 241, 0.15)',
                                        borderRadius: '10px',
                                        textAlign: 'center',
                                    }}
                                >
                                    <p style={{ color: '#9ca3af', fontSize: '0.75rem', marginBottom: '0.25rem' }}>
                                        Ekspektasi
                                    </p>
                                    <p style={{ fontSize: '1rem', fontWeight: 'bold', color: 'white' }}>
                                        {formatCurrency(shiftSummary.expected)}
                                    </p>
                                </div>
                                <div
                                    style={{
                                        padding: '0.75rem',
                                        background: 'rgba(99, 102, 241, 0.15)',
                                        borderRadius: '10px',
                                        textAlign: 'center',
                                    }}
                                >
                                    <p style={{ color: '#9ca3af', fontSize: '0.75rem', marginBottom: '0.25rem' }}>
                                        Aktual
                                    </p>
                                    <p style={{ fontSize: '1rem', fontWeight: 'bold', color: 'white' }}>
                                        {formatCurrency(shiftSummary.actual)}
                                    </p>
                                </div>
                            </div>

                            <div
                                style={{
                                    padding: '1rem',
                                    background: shiftSummary.difference >= 0
                                        ? 'rgba(16, 185, 129, 0.15)'
                                        : 'rgba(239, 68, 68, 0.15)',
                                    borderRadius: '12px',
                                    border: `1px solid ${shiftSummary.difference >= 0 ? 'rgba(16, 185, 129, 0.3)' : 'rgba(239, 68, 68, 0.3)'}`,
                                }}
                            >
                                <p style={{ color: '#9ca3af', fontSize: '0.75rem', marginBottom: '0.25rem' }}>
                                    Selisih
                                </p>
                                <p style={{
                                    fontSize: '1.5rem',
                                    fontWeight: 'bold',
                                    color: shiftSummary.difference >= 0 ? '#10b981' : '#ef4444'
                                }}>
                                    {shiftSummary.difference >= 0 ? '+' : ''}{formatCurrency(shiftSummary.difference)}
                                </p>
                                <p style={{
                                    color: shiftSummary.difference >= 0 ? '#10b981' : '#ef4444',
                                    fontSize: '0.75rem',
                                    marginTop: '0.25rem',
                                }}>
                                    {shiftSummary.difference === 0 ? 'Pas!' : shiftSummary.difference > 0 ? 'Lebih' : 'Kurang'}
                                </p>
                            </div>
                        </div>
                    )}

                    <Button
                        className="w-full mt-6"
                        onClick={() => {
                            setIsShiftClosedModalOpen(false);
                            setShiftSummary(null);
                            router.visit('/dashboard');
                        }}
                    >
                        Kembali ke Dashboard
                    </Button>
                </div>
            </Modal>

            {/* Customer Selection Modal */}
            <Modal
                isOpen={isCustomerModalOpen}
                onClose={() => {
                    setIsCustomerModalOpen(false);
                    setCustomerSearch('');
                }}
                title="Pilih Pelanggan"
                size="md"
            >
                <div className="space-y-4">
                    {/* Search Input */}
                    <div className="relative">
                        <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2" style={{ color: 'var(--text-muted)' }} />
                        <input
                            type="text"
                            value={customerSearch}
                            onChange={(e) => setCustomerSearch(e.target.value)}
                            placeholder="Cari nama atau nomor HP..."
                            className="w-full pl-10 pr-4 py-3 rounded-lg text-sm"
                            style={{ background: 'var(--bg-tertiary)', border: '1px solid var(--border-primary)', color: 'inherit' }}
                            autoFocus
                        />
                    </div>

                    {/* Customer List */}
                    <div className="space-y-2 max-h-80 overflow-y-auto">
                        {/* Guest Option */}
                        <button
                            onClick={() => {
                                setSelectedCustomer(null);
                                setIsCustomerModalOpen(false);
                                setCustomerSearch('');
                            }}
                            className="w-full flex items-center gap-3 p-3 rounded-lg text-left transition-all hover:opacity-80"
                            style={{
                                background: !selectedCustomer ? 'rgba(99, 102, 241, 0.15)' : 'var(--bg-tertiary)',
                                border: !selectedCustomer ? '1px solid rgba(99, 102, 241, 0.3)' : '1px solid transparent'
                            }}
                        >
                            <div className="w-10 h-10 rounded-full flex items-center justify-center"
                                style={{ background: 'var(--bg-secondary)' }}>
                                <Users size={18} style={{ color: 'var(--text-muted)' }} />
                            </div>
                            <div>
                                <p className="font-medium text-sm">Tamu / Guest</p>
                                <p className="text-xs" style={{ color: 'var(--text-muted)' }}>Tanpa data pelanggan</p>
                            </div>
                        </button>

                        {filteredCustomers.map((customer) => (
                            <button
                                key={customer.id}
                                onClick={() => {
                                    setSelectedCustomer(customer);
                                    setIsCustomerModalOpen(false);
                                    setCustomerSearch('');
                                }}
                                className="w-full flex items-center gap-3 p-3 rounded-lg text-left transition-all hover:opacity-80"
                                style={{
                                    background: selectedCustomer?.id === customer.id ? 'rgba(99, 102, 241, 0.15)' : 'var(--bg-tertiary)',
                                    border: selectedCustomer?.id === customer.id ? '1px solid rgba(99, 102, 241, 0.3)' : '1px solid transparent'
                                }}
                            >
                                <div className="w-10 h-10 rounded-full flex items-center justify-center text-white font-bold"
                                    style={{ background: 'linear-gradient(135deg, #6366f1, #8b5cf6)' }}>
                                    {customer.name.charAt(0).toUpperCase()}
                                </div>
                                <div className="flex-1 min-w-0">
                                    <p className="font-medium text-sm truncate">{customer.name}</p>
                                    <p className="text-xs" style={{ color: 'var(--text-muted)' }}>
                                        {customer.phone || 'No phone'}
                                    </p>
                                </div>
                                {(customer as any).loyalty_points > 0 && (
                                    <span className="text-xs px-2 py-1 rounded-full"
                                        style={{ background: 'rgba(245, 158, 11, 0.15)', color: 'var(--color-warning-500)' }}>
                                        {(customer as any).loyalty_points} pts
                                    </span>
                                )}
                            </button>
                        ))}

                        {filteredCustomers.length === 0 && customerSearch && (
                            <div className="text-center py-8" style={{ color: 'var(--text-muted)' }}>
                                <p className="text-sm">Tidak ditemukan pelanggan dengan "{customerSearch}"</p>
                            </div>
                        )}
                    </div>
                </div>
            </Modal>

            {/* Modifier Selection Modal */}
            <Modal
                isOpen={isModifierModalOpen}
                onClose={() => {
                    setIsModifierModalOpen(false);
                    setSelectedProductForModifier(null);
                    setSelectedModifierOptions(new Map());
                }}
                title={selectedProductForModifier ? `Pilih Opsi - ${selectedProductForModifier.name}` : 'Pilih Opsi'}
                size="md"
            >
                {selectedProductForModifier && (
                    <div className="space-y-4">
                        {/* Product Info */}
                        <div className="flex items-center gap-4 p-3 rounded-lg" style={{ background: 'var(--bg-tertiary)' }}>
                            <div className="w-16 h-16 rounded-lg overflow-hidden">
                                <ProductImage src={selectedProductForModifier.image} name={selectedProductForModifier.name} size="sm" />
                            </div>
                            <div>
                                <h4 className="font-semibold">{selectedProductForModifier.name}</h4>
                                <p className="text-sm" style={{ color: 'var(--color-primary-400)' }}>
                                    {formatCurrency(selectedProductForModifier.price)}
                                </p>
                            </div>
                        </div>

                        {/* Modifiers List */}
                        <div className="space-y-4 max-h-80 overflow-y-auto">
                            {((selectedProductForModifier as any).modifiers || []).map((modifier: any) => (
                                <div key={modifier.id} className="space-y-2">
                                    <div className="flex items-center justify-between">
                                        <h5 className="font-medium text-sm">{modifier.name}</h5>
                                        <div className="flex items-center gap-2">
                                            {modifier.is_required && (
                                                <span className="text-xs px-2 py-0.5 rounded-full"
                                                    style={{ background: 'rgba(239, 68, 68, 0.15)', color: 'var(--color-danger-500)' }}>
                                                    Wajib
                                                </span>
                                            )}
                                            <span className="text-xs" style={{ color: 'var(--text-muted)' }}>
                                                {modifier.max_selections > 1 ? `Max ${modifier.max_selections}` : 'Pilih 1'}
                                            </span>
                                        </div>
                                    </div>
                                    <div className="space-y-1">
                                        {(modifier.options || []).map((option: any) => {
                                            const isSelected = (selectedModifierOptions.get(modifier.id) || []).includes(option.id);
                                            return (
                                                <button
                                                    key={option.id}
                                                    onClick={() => toggleModifierOption(modifier.id, option.id, modifier.max_selections || 1)}
                                                    className="w-full flex items-center justify-between p-3 rounded-lg text-left transition-all"
                                                    style={{
                                                        background: isSelected ? 'rgba(99, 102, 241, 0.15)' : 'var(--bg-tertiary)',
                                                        border: isSelected ? '2px solid var(--color-primary-500)' : '2px solid transparent'
                                                    }}
                                                >
                                                    <div className="flex items-center gap-3">
                                                        <div className={`w-5 h-5 rounded-full border-2 flex items-center justify-center ${isSelected ? 'border-indigo-500 bg-indigo-500' : 'border-gray-500'}`}>
                                                            {isSelected && <Check size={12} className="text-white" />}
                                                        </div>
                                                        <span className="text-sm">{option.name}</span>
                                                    </div>
                                                    <span className="text-sm font-medium" style={{ color: option.price > 0 ? 'var(--color-success-500)' : 'var(--text-muted)' }}>
                                                        {option.price > 0 ? `+${formatCurrency(option.price)}` : 'Gratis'}
                                                    </span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}
                        </div>

                        {/* Total Preview */}
                        <div className="border-t pt-4" style={{ borderColor: 'var(--border-primary)' }}>
                            <div className="flex justify-between items-center mb-4">
                                <span className="text-sm" style={{ color: 'var(--text-muted)' }}>Subtotal</span>
                                <span className="font-bold text-lg" style={{ color: 'var(--color-primary-400)' }}>
                                    {formatCurrency(
                                        (selectedProductForModifier?.price || 0) +
                                        (() => {
                                            let modTotal = 0;
                                            selectedModifierOptions.forEach((optIds, modId) => {
                                                const modifier = ((selectedProductForModifier as any)?.modifiers || []).find((m: any) => m.id === modId);
                                                if (modifier) {
                                                    optIds.forEach(optId => {
                                                        const opt = (modifier.options || []).find((o: any) => o.id === optId);
                                                        if (opt) modTotal += Number(opt.price) || 0;
                                                    });
                                                }
                                            });
                                            return modTotal;
                                        })()
                                    )}
                                </span>
                            </div>
                            <Button
                                onClick={confirmModifierSelection}
                                className="w-full"
                                size="lg"
                            >
                                Tambahkan ke Keranjang
                            </Button>
                        </div>
                    </div>
                )}
            </Modal>
        </>
    );
}

