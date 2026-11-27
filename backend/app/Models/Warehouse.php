<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Warehouse extends Model
{
    protected $fillable=['name','code','address','is_active'];
    protected $casts=['is_active'=>'boolean','is_default'=>'boolean'];
}
