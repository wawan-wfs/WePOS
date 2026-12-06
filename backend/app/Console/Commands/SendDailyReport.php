<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Daily sales digest for stores that switched on "Laporan harian" (Pengaturan → Notifikasi).
 * Creates an in-app notification and, when "Notifikasi email" is on as well, mails the store owners.
 */
class SendDailyReport extends Command
{
    protected $signature = 'wepos:daily-report {--date= : Report date (YYYY-MM-DD), defaults to yesterday} {--store= : Only this store id}';

    protected $description = 'Send the daily sales summary to stores that enabled it';

    public function handle(): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : today()->subDay();
        $sent = 0;

        $stores = Store::query()->when($this->option('store'), fn ($q, $id) => $q->whereKey($id))->get();

        foreach ($stores as $store) {
            $prefs = $store->settings['notifications'] ?? [];
            if (empty($prefs['daily_report'])) {
                continue;
            }

            $summary = $this->summarise($store, $date);
            $title = 'Ringkasan harian '.$date->locale('id')->translatedFormat('d M Y');
            $message = $summary['orders'] === 0
                ? 'Tidak ada penjualan.'
                : sprintf(
                    '%d transaksi • Rp %s • rata-rata Rp %s%s',
                    $summary['orders'],
                    number_format($summary['revenue'], 0, ',', '.'),
                    number_format($summary['avg'], 0, ',', '.'),
                    $summary['top'] ? " • terlaris {$summary['top']}" : ''
                );

            Notification::create([
                'store_id' => $store->id,
                'type' => 'report',
                'title' => $title,
                'message' => $message,
                'action_url' => '/reports?from='.$date->toDateString().'&to='.$date->toDateString(),
            ]);

            if (!empty($prefs['email_notifications'])) {
                $this->mailOwners($store, $title, $message);
            }

            $sent++;
        }

        $this->info("Daily report sent for {$sent} store(s).");

        return self::SUCCESS;
    }

    /** @return array{orders:int, revenue:float, avg:float, top:?string} */
    private function summarise(Store $store, Carbon $date): array
    {
        $q = Order::where('store_id', $store->id)->revenue()->whereDate('created_at', $date->toDateString());
        $orders = (clone $q)->count();
        $revenue = (float) (clone $q)->sum('total');

        $top = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.store_id', $store->id)
            ->whereNull('orders.deleted_at')
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', '!=', 'cancelled')
            ->whereDate('orders.created_at', $date->toDateString())
            ->groupBy('order_items.name')
            ->orderByRaw('SUM(order_items.quantity) DESC')
            ->limit(1)
            ->value('order_items.name');

        return ['orders' => $orders, 'revenue' => $revenue, 'avg' => $orders ? $revenue / $orders : 0.0, 'top' => $top];
    }

    private function mailOwners(Store $store, string $title, string $message): void
    {
        $owners = User::where('store_id', $store->id)->role('owner')->whereNotNull('email')->pluck('email');

        foreach ($owners as $email) {
            try {
                Mail::raw("{$store->name}\n\n{$title}\n{$message}\n", fn ($m) => $m->to($email)->subject("[{$store->name}] {$title}"));
            } catch (\Throwable $e) {
                Log::warning("Daily report mail to {$email} failed: {$e->getMessage()}");
            }
        }
    }
}
