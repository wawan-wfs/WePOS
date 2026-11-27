<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        // No automatic grant to existing roles or accounts.
        Permission::firstOrCreate(['name'=>'approve_supplier_returns','guard_name'=>'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down(): void
    {
        if(DB::table('supplier_return_batches')->exists())throw new \RuntimeException('Return authority evidence retained.');
        Permission::where('name','approve_supplier_returns')->where('guard_name','web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
