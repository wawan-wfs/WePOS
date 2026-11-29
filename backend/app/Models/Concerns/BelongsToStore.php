<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Every row that belongs to a store is only visible to that store.
 *
 * The current store comes from the authenticated request user. Console commands,
 * queue workers and seeders have no user, so they see every store — that is how
 * maintenance scripts work across tenants on purpose.
 */
trait BelongsToStore
{
    protected static function bootBelongsToStore(): void
    {
        static::addGlobalScope('store', function (Builder $builder) {
            $storeId = auth()->user()?->store_id;

            if ($storeId !== null) {
                $builder->where($builder->getModel()->getTable().'.store_id', $storeId);
            }
        });
    }
}
