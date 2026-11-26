<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
    public function up(): void{Schema::table('product_variants',fn(Blueprint $t)=>$t->json('modifier_group_ids')->nullable());}
    public function down(): void{
        if(DB::table('product_variants')->whereNotNull('modifier_group_ids')->exists())throw new \RuntimeException('Variant modifier policies retained.');
        Schema::table('product_variants',fn(Blueprint $t)=>$t->dropColumn('modifier_group_ids'));
    }
};
