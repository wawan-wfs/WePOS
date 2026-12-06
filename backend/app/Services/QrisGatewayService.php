<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QrisGatewayService
{
    public function __construct(private readonly OrderService $orders)
    {
    }

    /**
     * Create (or reuse a pending non-expired) dynamic QRIS transaction for an unpaid order.
     */
    public function generateForOrder(Order $order, ?float $amount = null): PaymentTransaction
    {
        if ($order->payment_status === 'paid') {
            throw new OrderException('Order sudah dibayar.');
        }
        if ($order->status === 'cancelled') {
            throw new OrderException('Order sudah dibatalkan.');
        }

        $targetAmount = round($amount ?? (float) $order->total, 2);
        if ($targetAmount <= 0) {
            throw new OrderException('Nominal QRIS harus lebih besar dari 0.');
        }

        $order->loadMissing('store');
        $provider = (string) ($order->store?->settings['qris_provider'] ?? 'manual');
        if (!in_array($provider, ['manual', 'midtrans', 'xendit', 'duitku'], true)) {
            $provider = 'manual';
        }

        $existing = PaymentTransaction::where('order_id', $order->id)
            ->where('provider', $provider)
            ->where('status', 'pending')
            ->where('amount', $targetAmount)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()->addSeconds(30)))
            ->latest('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $externalId = 'QRIS-' . $order->id . '-' . strtoupper(Str::random(10));
        $merchantName = substr(preg_replace('/[^A-Za-z0-9 ]/', '', (string) ($order->store?->name ?? 'WEPOS')), 0, 25) ?: 'WEPOS';
        $qrString = $this->buildDynamicEmvPayload($merchantName, $externalId, $targetAmount);

        $tx = PaymentTransaction::create([
            'store_id' => $order->store_id,
            'order_id' => $order->id,
            'provider' => $provider,
            'external_id' => $externalId,
            'qr_string' => $qrString,
            'amount' => $targetAmount,
            'status' => 'pending',
            'expires_at' => now()->addMinutes(15),
        ]);

        ActivityLogger::log('payment', 'qris_generated', "Membuat QRIS dinamis {$order->order_number}", $tx, [
            'provider' => $provider,
            'external_id' => $externalId,
            'amount' => $targetAmount,
        ]);

        return $tx;
    }

    /**
     * Process an incoming QRIS webhook notification idempotently.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status_code: int, message: string, data?: array<string, mixed>}
     */
    public function handleWebhook(string $provider, array $payload, string $rawBody, ?string $signature): array
    {
        $externalId = (string) ($payload['external_id'] ?? $payload['order_id'] ?? $payload['merchant_order_id'] ?? '');
        if ($externalId === '') {
            return ['ok' => false, 'status_code' => 422, 'message' => 'external_id wajib dikirim.'];
        }

        /** @var PaymentTransaction|null $tx */
        $tx = PaymentTransaction::withoutGlobalScope('store')
            ->with(['order.user', 'store'])
            ->where('external_id', $externalId)
            ->first();

        if (!$tx) {
            return ['ok' => false, 'status_code' => 404, 'message' => 'Transaksi QRIS tidak ditemukan.'];
        }

        $secret = (string) ($tx->store?->settings['qris_webhook_secret'] ?: config('services.qris.webhook_secret', ''));
        if (!$this->verifySignature($provider, $rawBody, $signature, $secret, $payload)) {
            return ['ok' => false, 'status_code' => 401, 'message' => 'Signature webhook tidak valid.'];
        }

        $incomingStatus = strtolower((string) ($payload['status'] ?? $payload['transaction_status'] ?? $payload['resultCode'] ?? ''));
        $isPaid = in_array($incomingStatus, ['paid', 'settlement', 'capture', 'succeeded', '00'], true);
        $isFailed = in_array($incomingStatus, ['expire', 'expired', 'cancel', 'deny', 'failed'], true);

        return DB::transaction(function () use ($tx, $payload, $isPaid, $isFailed) {
            $locked = PaymentTransaction::withoutGlobalScope('store')->lockForUpdate()->with(['order.user'])->findOrFail($tx->id);

            if ($locked->status === 'paid') {
                return [
                    'ok' => true,
                    'status_code' => 200,
                    'message' => 'Pembayaran QRIS sudah diproses sebelumnya.',
                    'data' => [
                        'external_id' => $locked->external_id,
                        'order_id' => $locked->order_id,
                        'status' => $locked->status,
                        'replayed' => true,
                    ],
                ];
            }

            if ($isPaid) {
                $locked->status = 'paid';
                $locked->paid_at = now();
                $locked->raw_payload = $payload;
                $locked->save();

                $order = $locked->order;
                if ($order && $order->payment_status !== 'paid' && $order->user) {
                    $this->orders->pay($order, $order->user, [[
                        'payment_method' => 'qris',
                        'amount' => (float) $locked->amount,
                        'reference' => $locked->external_id,
                        'notes' => "QRIS {$locked->provider}",
                    ]]);
                }

                return [
                    'ok' => true,
                    'status_code' => 200,
                    'message' => 'Pembayaran QRIS terkonfirmasi.',
                    'data' => [
                        'external_id' => $locked->external_id,
                        'order_id' => $locked->order_id,
                        'status' => 'paid',
                        'replayed' => false,
                    ],
                ];
            }

            if ($isFailed) {
                $locked->status = $incomingStatus === 'expire' || $incomingStatus === 'expired' ? 'expired' : 'failed';
                $locked->raw_payload = $payload;
                $locked->save();
            }

            return [
                'ok' => true,
                'status_code' => 200,
                'message' => 'Status transaksi QRIS diperbarui.',
                'data' => [
                    'external_id' => $locked->external_id,
                    'order_id' => $locked->order_id,
                    'status' => $locked->status,
                    'replayed' => false,
                ],
            ];
        });
    }

    /**
     * Verify HMAC-SHA256 webhook signature (and Midtrans SHA-512 order_id+status_code+gross_amount+secret).
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifySignature(string $provider, string $rawBody, ?string $signature, string $secret, array $payload = []): bool
    {
        $sig = trim((string) ($signature ?? $payload['signature_key'] ?? ''));
        if ($secret === '' || $sig === '') {
            return false;
        }

        if (str_starts_with(strtolower($sig), 'sha256=')) {
            $sig = substr($sig, 7);
        }

        $hmacExpected = hash_hmac('sha256', $rawBody, $secret);
        if (hash_equals($hmacExpected, $sig)) {
            return true;
        }

        if ($provider === 'midtrans' && isset($payload['order_id'], $payload['status_code'], $payload['gross_amount'])) {
            $midtransExpected = hash('sha512', $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'] . $secret);
            if (hash_equals($midtransExpected, $sig)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build a standards-shaped EMVCo QRIS string with CRC16-CCITT checksum.
     */
    private function buildDynamicEmvPayload(string $merchantName, string $externalId, float $amount): string
    {
        $amtStr = (string) round($amount);
        $tlv = fn (string $tag, string $val) => $tag . str_pad((string) strlen($val), 2, '0', STR_PAD_LEFT) . $val;

        $merchantAccount = $tlv('00', 'ID.WEPOS.QRIS') . $tlv('01', $externalId);
        $body = $tlv('00', '01')
            . $tlv('01', '12')
            . $tlv('26', $merchantAccount)
            . $tlv('52', '5812')
            . $tlv('53', '360')
            . $tlv('54', $amtStr)
            . $tlv('58', 'ID')
            . $tlv('59', $merchantName)
            . $tlv('60', 'JAKARTA')
            . $tlv('62', $tlv('05', $externalId))
            . '6304';

        return $body . $this->crc16($body);
    }

    private function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($j = 0; $j < 8; $j++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
