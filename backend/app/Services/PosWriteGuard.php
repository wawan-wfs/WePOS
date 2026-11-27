<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

final class PosWriteGuard
{
    public static function operator(User $user): User
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Operator guard requires a transaction.');
        }
        // SQLite ignores FOR UPDATE. Take its writer lock before reading.
        if (DB::getDriverName() === 'sqlite') {
            DB::table('users')->where('id', $user->id)->update(['id' => DB::raw('id')]);
        }
        $current = User::whereKey($user->id)->lockForUpdate()->first();
        if (!$current || !$current->is_active || (int) $current->store_id !== (int) $user->store_id) {
            throw new OrderException('Akun atau toko sudah berubah.', 403);
        }
        return $current;
    }
}
