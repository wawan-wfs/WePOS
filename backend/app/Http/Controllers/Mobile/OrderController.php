<?php

namespace App\Http\Controllers\Mobile;

use App\Models\CheckoutRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\Shift;
use App\Services\OrderException;
use App\Services\OrderService;
use App\Services\QrisGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly QrisGatewayService $qris,
    ) {
    }

    /**
     * Checkout: price, create, pay, deduct stock and credit loyalty in one atomic order.
     *
     * The idempotency checkpoint is committed before the sale so a retry after a dropped
     * connection replays the stored result instead of charging the customer twice.
     */
    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();
        $store = $user->store;

        if (! $store || ! $store->is_active) {
            return $this->error('Toko tidak aktif.', 422);
        }

        $key = $this->idempotencyKey($request);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'items.*.modifiers' => ['nullable', 'array', 'max:20'],
            'items.*.modifiers.*.modifier_option_id' => ['required', 'integer', 'min:1'],
            'order_type' => ['required', 'in:dine_in,takeaway,delivery'],
            'sales_channel' => ['nullable', 'in:gofood,grabfood,shopeefood'],
            'table_number' => ['nullable', 'string', 'max:20'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'discount_id' => ['nullable', 'integer', 'min:1'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'loyalty_points' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payments' => ['present', 'array', 'max:5'],
            'payments.*.payment_method' => ['required', 'in:cash,card,transfer,qris,other'],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'payments.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($data['customer_id'])) {
            $belongs = Customer::where('store_id', $store->id)->whereKey($data['customer_id'])->exists();
            if (! $belongs) {
                throw ValidationException::withMessages(['customer_id' => 'Pelanggan tidak ditemukan.']);
            }
        }

        $hash = $this->payloadHash($data);

        $record = $this->claim($store->id, $user->id, $key, $hash);

        if ($record instanceof JsonResponse) {
            return $record;
        }

        if ($record->isCompleted()) {
            return $this->replay($record);
        }

        if ($record->order_id !== null) {
            return $this->recoverCommitted($record);
        }

        $shift = Shift::getCurrentShift($user->id);
        if (! $shift || $shift->store_id !== $store->id) {
            return $this->fail($record, 'Anda harus membuka shift terlebih dahulu.', 422);
        }

        try {
            $order = DB::transaction(function () use ($user, $shift, $data, $record) {
                $order = $this->orders->create($user, $shift, [
                    'items' => $data['items'],
                    'order_type' => $data['order_type'],
                    'sales_channel' => $data['sales_channel'] ?? null,
                    'table_number' => $data['table_number'] ?? null,
                    'customer_id' => $data['customer_id'] ?? null,
                    'discount_id' => $data['discount_id'] ?? null,
                    'discount_amount' => $data['discount_amount'] ?? 0,
                    'loyalty_points' => $data['loyalty_points'] ?? 0,
                    'notes' => $data['notes'] ?? null,
                ]);

                $this->orders->pay($order, $user, $data['payments']);

                // Committed together with the sale: a crash after this point is recoverable.
                $record->order_id = $order->id;
                $record->save();

                return $order->fresh(['items.modifiers', 'payments', 'customer']);
            });
        } catch (OrderException $exception) {
            return $this->fail($record, $exception->getMessage(), $exception->status, $exception->errors);
        } catch (ValidationException $exception) {
            return $this->fail($record, $exception->getMessage(), 422, $exception->errors());
        } catch (\Throwable $exception) {
            report($exception);

            return $this->fail($record, 'Checkout gagal diproses. Coba lagi.', 500);
        }

        return $this->complete($record, $order, 201, false);
    }

    /**
     * Refund (void a paid order) exactly once, with the same idempotency rules as checkout.
     */
    public function refund(Request $request, int $order): JsonResponse
    {
        $user = $request->user();
        $store = $user->store;

        if (! $user->checkPermissionTo('refund_orders', 'web')) {
            return $this->error('Akun ini tidak berwenang melakukan refund.', 403);
        }

        $key = $this->idempotencyKey($request);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $found = Order::where('store_id', $store->id)->find($order);
        if (! $found) {
            return $this->error('Order tidak ditemukan.', 404);
        }

        $hash = hash('sha256', json_encode([
            'order' => $found->id,
            'reason' => $data['reason'],
        ], JSON_UNESCAPED_UNICODE));

        $inserted = RefundRequest::insertOrIgnore([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'order_id' => $found->id,
            'idempotency_key' => $key,
            'payload_hash' => $hash,
            'status' => RefundRequest::STATUS_PENDING,
            'attempts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 1) {
            $record = RefundRequest::where('store_id', $store->id)
                ->where('user_id', $user->id)
                ->where('idempotency_key', $key)
                ->firstOrFail();
        } else {
            $claimResult = DB::transaction(function () use ($store, $user, $key, $hash, $found) {
                $record = RefundRequest::where('store_id', $store->id)
                    ->where('user_id', $user->id)
                    ->where('idempotency_key', $key)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($record->payload_hash !== $hash && ! $record->isInFlight()) {
                    return $this->error(
                        'Kunci idempotensi sudah dipakai untuk refund berbeda. Gunakan kunci baru.',
                        409,
                        'idempotency_key_reused'
                    );
                }

                if ($record->isCompleted()) {
                    $body = $record->response;
                    $body['meta']['replayed'] = true;

                    return $this->json($body)->setStatusCode(200);
                }

                if ($record->isInFlight()) {
                    return $this->error(
                        'Refund dengan kunci ini sedang diproses. Tunggu sebentar lalu coba lagi.',
                        409,
                        'refund_in_progress'
                    );
                }

                // Recover if the refund already committed inside orders before response was saved
                $latestOrder = Order::with(['items.modifiers', 'payments', 'customer'])
                    ->where('store_id', $store->id)
                    ->find($found->id);
                if ($latestOrder && $latestOrder->payment_status === 'refunded' && $record->order_id === $latestOrder->id) {
                    $body = [
                        'data' => $this->payload($latestOrder),
                        'meta' => ['replayed' => true],
                    ];
                    $record->forceFill([
                        'status' => RefundRequest::STATUS_COMPLETED,
                        'http_status' => 200,
                        'response' => $body,
                        'error_message' => null,
                    ])->save();

                    return $this->json($body)->setStatusCode(200);
                }

                $record->forceFill([
                    'payload_hash' => $hash,
                    'status' => RefundRequest::STATUS_PENDING,
                    'error_message' => null,
                    'http_status' => null,
                    'attempts' => $record->attempts + 1,
                    'updated_at' => now(),
                ])->save();

                return $record;
            });

            if ($claimResult instanceof JsonResponse) {
                return $claimResult;
            }
            $record = $claimResult;
        }

        try {
            $body = DB::transaction(function () use ($found, $user, $data, $record) {
                $refunded = $this->orders->refund($found, $user, $data['reason']);
                $refunded = $refunded->fresh(['items.modifiers', 'payments', 'customer']);
                $body = [
                    'data' => $this->payload($refunded),
                    'meta' => ['replayed' => false],
                ];

                $record->forceFill([
                    'order_id' => $refunded->id,
                    'status' => RefundRequest::STATUS_COMPLETED,
                    'http_status' => 200,
                    'response' => $body,
                    'error_message' => null,
                ])->save();

                return $body;
            });
        } catch (OrderException $exception) {
            return $this->failRefund($record, $exception->getMessage(), $exception->status);
        } catch (\Throwable $exception) {
            report($exception);

            return $this->failRefund($record, 'Refund gagal diproses. Coba lagi.', 500);
        }

        return $this->json($body)->setStatusCode(200);
    }

    private function failRefund(RefundRequest $record, string $message, int $status): JsonResponse
    {
        $record->forceFill([
            'status' => RefundRequest::STATUS_FAILED,
            'http_status' => $status,
            'error_message' => $message,
        ])->save();

        return $this->error($message, $status);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        $store = $request->user()->store;

        $found = Order::with(['items.modifiers', 'payments', 'customer'])
            ->where('store_id', $store->id)
            ->find($order);

        if (! $found) {
            return $this->error('Order tidak ditemukan.', 404);
        }

        return $this->json(['data' => $this->payload($found)]);
    }

    /**
     * Recent orders for the operator's store, newest first, for history and reconciliation.
     */
    public function index(Request $request): JsonResponse
    {
        $store = $request->user()->store;

        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,processing,ready,completed,cancelled,refunded'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $status = isset($filters['status']) ? (string) $filters['status'] : null;

        $query = Order::where('store_id', $store->id);
        if ($status === 'refunded') {
            $query->where('payment_status', 'refunded');
        } elseif ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        $orders = $query
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);

        return $this->json([
            'data' => collect($orders->items())->map(fn (Order $order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'order_type' => $order->order_type,
                'total' => (float) $order->total,
                'items_count' => (int) $order->items_count,
                'created_at' => $order->created_at?->toIso8601String(),
            ])->values()->all(),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    /**
     * Commit the idempotency checkpoint (store + account scoped) and decide what to do.
     *
     * Returns the CheckoutRequest to execute now, or a JsonResponse when the request is
     * a replay, a conflicting payload, or a duplicate that is still running.
     */
    private function claim(int $storeId, int $userId, string $key, string $hash): CheckoutRequest|JsonResponse
    {
        $inserted = CheckoutRequest::insertOrIgnore([
            'store_id' => $storeId,
            'user_id' => $userId,
            'idempotency_key' => $key,
            'payload_hash' => $hash,
            'status' => CheckoutRequest::STATUS_PENDING,
            'attempts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 1) {
            return $this->find($storeId, $userId, $key);
        }

        return DB::transaction(function () use ($storeId, $userId, $key, $hash) {
            $record = CheckoutRequest::where('store_id', $storeId)
                ->where('user_id', $userId)
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->payload_hash !== $hash && ! $record->isInFlight()) {
                return $this->error(
                    'Kunci idempotensi sudah dipakai untuk payload berbeda. Gunakan kunci baru.',
                    409,
                    'idempotency_key_reused'
                );
            }

            if ($record->isCompleted()) {
                return $record;
            }

            if ($record->isInFlight()) {
                return $this->error(
                    'Checkout dengan kunci ini sedang diproses. Tunggu sebentar lalu coba lagi.',
                    409,
                    'checkout_in_progress'
                );
            }

            // Failed, or a pending attempt whose process died: retry the same payload safely.
            $record->forceFill([
                'payload_hash' => $hash,
                'status' => CheckoutRequest::STATUS_PENDING,
                'error_message' => null,
                'http_status' => null,
                'attempts' => $record->attempts + 1,
                'updated_at' => now(),
            ])->save();

            return $record;
        });
    }

    /**
     * The sale committed but the response was lost (or the app died before the response).
     * The order is paid and linked, so rebuild and store the receipt once.
     */
    private function recoverCommitted(CheckoutRequest $record): JsonResponse
    {
        $order = Order::with(['items.modifiers', 'payments', 'customer'])
            ->where('store_id', $record->store_id)
            ->find($record->order_id);

        if (! $order) {
            // Linked order disappeared: nothing was charged, retry from scratch.
            $record->forceFill([
                'order_id' => null,
                'status' => CheckoutRequest::STATUS_PENDING,
                'updated_at' => now(),
            ])->save();

            return $this->error('Checkout perlu diulang.', 409, 'checkout_retry');
        }

        return $this->complete($record, $order, 200, true);
    }

    private function replay(CheckoutRequest $record): JsonResponse
    {
        $body = $record->response;
        $body['meta']['replayed'] = true;

        return $this->json($body)->setStatusCode(200);
    }

    private function complete(CheckoutRequest $record, Order $order, int $status, bool $replayed): JsonResponse
    {
        $body = [
            'data' => $this->payload($order),
            'meta' => [
                'replayed' => $replayed,
            ],
        ];

        $record->forceFill([
            'order_id' => $order->id,
            'status' => CheckoutRequest::STATUS_COMPLETED,
            'http_status' => $status,
            'response' => $body,
            'error_message' => null,
        ])->save();

        return $this->json($body)->setStatusCode($status);
    }

    private function fail(CheckoutRequest $record, string $message, int $status, array $errors = []): JsonResponse
    {
        $record->forceFill([
            'status' => CheckoutRequest::STATUS_FAILED,
            'http_status' => $status,
            'error_message' => $message,
        ])->save();

        return $this->error($message, $status, null, $errors);
    }

    private function idempotencyKey(Request $request): string
    {
        $body = $request->input('idempotency_key');
        $header = $request->header('Idempotency-Key');
        $key = is_string($body) && $body !== '' ? $body : $header;

        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Kunci idempotensi wajib diisi (8–100 karakter: huruf, angka, . _ : -).',
            ]);
        }

        if (is_string($body) && is_string($header) && $body !== $header) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Kunci idempotensi pada body dan header harus sama.',
            ]);
        }

        return $key;
    }

    private function find(int $storeId, int $userId, string $key): CheckoutRequest
    {
        return CheckoutRequest::where('store_id', $storeId)
            ->where('user_id', $userId)
            ->where('idempotency_key', $key)
            ->firstOrFail();
    }

    private function payloadHash(array $data): string
    {
        return hash('sha256', json_encode($this->canonical($data), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $isList = array_is_list($value);
        $normalized = [];
        foreach ($value as $key => $item) {
            $normalized[$key] = $this->canonical($item);
        }

        if (! $isList) {
            ksort($normalized);
        }

        return $normalized;
    }

    private function payload(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'order_type' => $order->order_type,
            'sales_channel' => $order->sales_channel,
            'table_number' => $order->table_number,
            'notes' => $order->notes,
            'subtotal' => (float) $order->subtotal,
            'discount_amount' => (float) $order->discount_amount,
            'loyalty_discount' => (float) $order->loyalty_discount,
            'loyalty_points_used' => (int) $order->loyalty_points_used,
            'tax_amount' => (float) $order->tax_amount,
            'service_charge' => (float) $order->service_charge,
            'channel_commission' => (float) ($order->channel_commission ?? 0),
            'total' => (float) $order->total,
            'paid_amount' => (float) $order->paid_amount,
            'change_amount' => (float) $order->change_amount,
            'created_at' => $order->created_at?->toIso8601String(),
            'customer' => $order->customer ? [
                'id' => $order->customer->id,
                'name' => $order->customer->name,
                'loyalty_points' => (int) $order->customer->loyalty_points,
            ] : null,
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'name' => $item->name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount_amount' => (float) $item->discount_amount,
                'subtotal' => (float) $item->subtotal,
                'notes' => $item->notes,
                'modifiers' => $item->modifiers->map(fn ($modifier) => [
                    'name' => $modifier->name,
                    'price' => (float) $modifier->price,
                ])->values()->all(),
            ])->values()->all(),
            'payments' => $order->payments->map(fn ($payment) => [
                'payment_method' => $payment->payment_method,
                'amount' => (float) $payment->amount,
                'tendered_amount' => $payment->tendered_amount === null ? null : (float) $payment->tendered_amount,
                'reference' => $payment->reference,
            ])->values()->all(),
        ];
    }

    public function generateQris(Request $request, Order $order): JsonResponse
    {
        $store = $request->user()->store;
        if ($order->store_id !== $store->id) {
            return $this->error('Order tidak ditemukan.', 404);
        }

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:1'],
        ]);

        try {
            $tx = $this->qris->generateForOrder(
                $order,
                isset($validated['amount']) ? (float) $validated['amount'] : null
            );
        } catch (OrderException $e) {
            return $this->error($e->getMessage(), $e->status, null, $e->errors);
        }

        return $this->json([
            'data' => [
                'id' => $tx->id,
                'order_id' => $tx->order_id,
                'provider' => $tx->provider,
                'external_id' => $tx->external_id,
                'qr_string' => $tx->qr_string,
                'amount' => (float) $tx->amount,
                'status' => $tx->status,
                'expires_at' => $tx->expires_at?->toIso8601String(),
                'paid_at' => $tx->paid_at?->toIso8601String(),
            ],
        ]);
    }

    public function qrisStatus(Request $request, Order $order): JsonResponse
    {
        $store = $request->user()->store;
        if ($order->store_id !== $store->id) {
            return $this->error('Order tidak ditemukan.', 404);
        }

        $tx = $order->paymentTransactions()->latest('id')->first();

        return $this->json([
            'data' => $tx ? [
                'id' => $tx->id,
                'order_id' => $tx->order_id,
                'provider' => $tx->provider,
                'external_id' => $tx->external_id,
                'qr_string' => $tx->qr_string,
                'amount' => (float) $tx->amount,
                'status' => $tx->status,
                'expires_at' => $tx->expires_at?->toIso8601String(),
                'paid_at' => $tx->paid_at?->toIso8601String(),
            ] : null,
            'payment_status' => $order->payment_status,
        ]);
    }

    private function error(string $message, int $status, ?string $code = null, array $errors = []): JsonResponse
    {
        $body = ['message' => $message];
        if ($code !== null) {
            $body['code'] = $code;
        }
        if ($errors) {
            $body['errors'] = $errors;
        }

        return $this->json($body)->setStatusCode($status);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
