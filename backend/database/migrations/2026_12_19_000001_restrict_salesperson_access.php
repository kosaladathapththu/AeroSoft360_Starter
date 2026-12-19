<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $id = DB::table('roles')->where('code', 'sales_person')->value('id');
        if (!$id) $id = DB::table('roles')->insertGetId([
            'code' => 'sales_person', 'name' => 'Salesperson', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('role_permissions')->where('role_id', $id)->delete();
    }
    public function down(): void
    {
        // Rollback must not restore broad accounting access to salespeople.
    }
};
