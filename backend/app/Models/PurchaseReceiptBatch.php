<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PurchaseReceiptBatch extends Model
{
    public $timestamps=false;
    protected $guarded=['*'];
    protected $casts=['created_at'=>'datetime'];
}
