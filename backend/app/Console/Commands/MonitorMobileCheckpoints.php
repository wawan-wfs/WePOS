<?php

namespace App\Console\Commands;

use App\Models\CheckoutRequest;
use App\Models\Notification;
use App\Models\RefundRequest;
use Illuminate\Console\Command;

/**
 * Reports mobile checkout/refund checkpoints that never finished, so a person can reconcile them.
 * It only notifies; it never deletes or retries a sale on its own.
 */
class MonitorMobileCheckpoints extends Command
{
    protected $signature = 'wepos:monitor-checkpoints {--minutes=5 : Treat pending rows older than this as stuck}';

    protected $description = 'Notify stores about stuck or repeatedly failing mobile checkout and refund requests';

    public function handle(): int
    {
        $minutes = max(1, (int) $this->option('minutes'));
        $cutoff = now()->subMinutes($minutes);
        $notified = 0;

        $summaries = [];

        foreach ([CheckoutRequest::class => 'checkout', RefundRequest::class => 'refund'] as $model => $label) {
            $stuck = $model::where('status', 'pending')
                ->where('updated_at', '<=', $cutoff)
                ->selectRaw('store_id, count(*) as total')
                ->groupBy('store_id')
                ->pluck('total', 'store_id');

            $failing = $model::where('status', 'failed')
                ->where('attempts', '>=', 3)
                ->where('updated_at', '>=', now()->subDay())
                ->selectRaw('store_id, count(*) as total')
                ->groupBy('store_id')
                ->pluck('total', 'store_id');

            foreach ($stuck as $storeId => $total) {
                $summaries[$storeId][] = "{$total} {$label} menggantung lebih dari {$minutes} menit";
            }
            foreach ($failing as $storeId => $total) {
                $summaries[$storeId][] = "{$total} {$label} gagal berulang dalam 24 jam";
            }
        }

        foreach ($summaries as $storeId => $parts) {
            $message = implode(' • ', $parts);

            $duplicate = Notification::where('store_id', $storeId)
                ->where('type', 'system')
                ->where('title', 'Checkpoint mobile perlu dicek')
                ->where('message', $message)
                ->where('created_at', '>=', now()->subHour())
                ->exists();

            if ($duplicate) {
                continue;
            }

            Notification::create([
                'store_id' => $storeId,
                'type' => 'system',
                'title' => 'Checkpoint mobile perlu dicek',
                'message' => $message,
                'action_url' => '/orders',
            ]);
            $notified++;
        }

        $this->info("Toko diberi notifikasi: {$notified}");

        return self::SUCCESS;
    }
}
