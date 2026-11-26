<?php

namespace App\Services;

use App\Models\Store;
use App\Models\User;

final class ServerScopePolicy
{
    public static function allowed(User $user): bool
    {
        // Include inactive stores: their data is still in the server database.
        $ids=Store::query()->orderBy('id')->limit(2)->pluck('id');
        return self::singleStore((bool)$user->is_active,(int)$user->store_id,$ids->map(fn($id)=>(int)$id)->all());
    }

    public static function singleStore(bool $active,int $actorStore,array $stores): bool
    {
        return $active&&$actorStore>0&&count($stores)===1&&$stores[0]===$actorStore;
    }

    public static function require(User $user): void
    {
        abort_unless(self::allowed($user),403,'Operasi global dibatasi pada instalasi satu toko. Gunakan administrasi server offline.');
    }
}
