<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Shift;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class ExportController extends Controller
{
    /**
     * Export sales report as CSV
     */
    public function salesCsv(Request $request)
    {
        $user = $request->user();
        // Accepts ?period=today|week|month|year|… (same presets as the Reports page) or ?from=&to=
        $period = Period::fromRequest($request, 'month');
        $from = $period->start->format('Y-m-d');
        $to = $period->end->format('Y-m-d');

        $orders = Order::where('store_id', $user->store_id)
            ->revenue()
            ->whereBetween('created_at', [$period->start, $period->end])
            ->with(['user:id,name', 'customer:id,name', 'items', 'payments'])
            ->orderBy('created_at', 'desc')
            ->get();

        $csvData = [];
        $csvData[] = ['No. Order', 'Tanggal', 'Kasir', 'Pelanggan', 'Items', 'Subtotal', 'Diskon', 'Pajak', 'Total', 'Metode Bayar'];

        foreach ($orders as $order) {
            $items = $order->items->map(fn($i) => "{$i->name} x{$i->quantity}")->join(', ');
            $paymentMethod = $order->payments->pluck('payment_method')->unique()->join('+') ?: '-';

            $csvData[] = [
                $order->order_number,
                $order->created_at->format('Y-m-d H:i'),
                $order->user?->name ?? '-',
                $order->customer?->name ?? 'Walk-in',
                $items,
                $order->subtotal,
                $order->discount_amount,
                $order->tax_amount,
                $order->total,
                $paymentMethod,
            ];
        }

        $filename = "sales_report_{$from}_to_{$to}.csv";

        return $this->generateCsv($csvData, $filename);
    }

    /**
     * Export expenses report as CSV
     */
    public function expensesCsv(Request $request)
    {
        $user = $request->user();
        $from = $request->get('from', now()->startOfMonth()->format('Y-m-d'));
        $to = $request->get('to', now()->format('Y-m-d'));

        $expenses = Expense::where('store_id', $user->store_id)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->with('user:id,name')
            ->orderBy('date', 'desc')
            ->get();

        $csvData = [];
        $csvData[] = ['Tanggal', 'Deskripsi', 'Kategori', 'Jumlah', 'Referensi', 'Oleh', 'Catatan'];

        foreach ($expenses as $expense) {
            $csvData[] = [
                $expense->date->format('Y-m-d'),
                $expense->description,
                $expense->category ?? '-',
                $expense->amount,
                $expense->reference ?? '-',
                $expense->user?->name ?? '-',
                $expense->notes ?? '-',
            ];
        }

        $filename = "expenses_report_{$from}_to_{$to}.csv";

        return $this->generateCsv($csvData, $filename);
    }

    /**
     * Export inventory report as CSV
     */
    public function inventoryCsv(Request $request)
    {
        $user = $request->user();

        $products = Product::where('store_id', $user->store_id)
            ->where('track_stock', true)
            ->with('category:id,name')
            ->orderBy('name')
            ->get();

        $csvData = [];
        $csvData[] = ['SKU', 'Nama Produk', 'Kategori', 'Stok', 'Satuan', 'Stok Min', 'Harga'];

        foreach ($products as $product) {
            $csvData[] = [
                $product->sku ?? '-',
                $product->name,
                $product->category?->name ?? '-',
                $product->stock_quantity,
                $product->unit ?? 'pcs',
                $product->low_stock_threshold ?? 0,
                $product->price,
            ];
        }

        $filename = "inventory_report_" . now()->format('Y-m-d') . ".csv";

        return $this->generateCsv($csvData, $filename);
    }

    /**
     * Export shifts report as CSV
     */
    public function shiftsCsv(Request $request)
    {
        $user = $request->user();
        $from = $request->get('from', now()->startOfMonth()->format('Y-m-d'));
        $to = $request->get('to', now()->format('Y-m-d'));

        $shifts = Shift::where('store_id', $user->store_id)
            ->whereDate('opened_at', '>=', $from)
            ->whereDate('opened_at', '<=', $to)
            ->with('user:id,name')
            ->orderBy('opened_at', 'desc')
            ->get();

        $csvData = [];
        $csvData[] = ['Kasir', 'Dibuka', 'Ditutup', 'Kas Awal', 'Kas Akhir', 'Total Penjualan', 'Transaksi', 'Selisih', 'Status'];

        foreach ($shifts as $shift) {
            $csvData[] = [
                $shift->user?->name ?? '-',
                $shift->opened_at->format('Y-m-d H:i'),
                $shift->closed_at?->format('Y-m-d H:i') ?? '-',
                $shift->opening_cash,
                $shift->closing_cash ?? '-',
                $shift->total_sales,
                $shift->total_transactions,
                $shift->cash_difference ?? '-',
                $shift->status,
            ];
        }

        $filename = "shifts_report_{$from}_to_{$to}.csv";

        return $this->generateCsv($csvData, $filename);
    }

    /**
     * Neutralise spreadsheet formula injection (=, +, -, @ at the start of a text cell).
     */
    public static function safeCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($value)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * Generate CSV response
     */
    private function generateCsv(array $data, string $filename)
    {
        $callback = function () use ($data) {
            $file = fopen('php://output', 'w');
            // Add BOM for Excel UTF-8 compatibility
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            foreach ($data as $row) {
                fputcsv($file, array_map([self::class, 'safeCell'], $row));
            }

            fclose($file);
        };

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return Response::stream($callback, 200, $headers);
    }
}
