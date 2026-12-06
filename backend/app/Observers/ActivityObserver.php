<?php

namespace App\Observers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Expense;
use App\Models\Modifier;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Table;
use App\Models\Tax;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Generic audit trail for master-data models (who created / changed / deleted what).
 * Only logs for authenticated requests so seeders and console jobs stay quiet.
 */
class ActivityObserver
{
    /** model class => [type, noun] */
    public const MODELS = [
        Product::class => ['product', 'produk'],
        Category::class => ['product', 'kategori'],
        Modifier::class => ['product', 'modifier'],
        Customer::class => ['customer', 'pelanggan'],
        Discount::class => ['discount', 'diskon'],
        Expense::class => ['expense', 'pengeluaran'],
        Supplier::class => ['purchase', 'supplier'],
        Table::class => ['reservation', 'meja'],
        Tax::class => ['settings', 'pajak'],
        User::class => ['employee', 'karyawan'],
    ];

    /** Attributes never worth an audit line */
    private const IGNORED = ['updated_at', 'created_at', 'remember_token', 'password', 'stock_quantity', 'total_spent', 'total_transactions', 'loyalty_points', 'usage_count', 'total_orders', 'total_value', 'last_order_date'];

    public function created(Model $model): void
    {
        $this->write($model, 'created', 'Menambah');
    }

    public function updated(Model $model): void
    {
        $changes = collect($model->getChanges())->except(self::IGNORED);
        if ($changes->isEmpty()) {
            return;
        }

        $diff = $changes->mapWithKeys(fn ($new, $field) => [
            $field => ['old' => $model->getOriginal($field), 'new' => $new],
        ])->all();

        $this->write($model, 'updated', 'Memperbarui', ['changes' => $diff]);
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'deleted', 'Menghapus');
    }

    private function write(Model $model, string $action, string $verb, array $properties = []): void
    {
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return;
        }

        if (!Auth::check()) {
            return;
        }

        [$type, $noun] = self::MODELS[get_class($model)] ?? ['system', class_basename($model)];

        ActivityLogger::log(
            $type,
            $action,
            trim("{$verb} {$noun} ".(ActivityLogger::subjectName($model) ?? '')),
            $model,
            $properties,
        );
    }
}
