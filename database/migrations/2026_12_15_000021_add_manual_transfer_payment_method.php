<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $exists = DB::table('payment_methods')->where('code', 'manual_transfer')->exists();

        if (!$exists) {
            DB::table('payment_methods')->insert([
                'name' => 'Transfer Bank / E-Wallet Manual (Verifikasi Admin)',
                'code' => 'manual_transfer',
                'type' => 'bank',
                'account_number' => null,
                'account_name' => 'Muhammad Pratomo',
                'min_amount' => 1000,
                'max_amount' => 50000000,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('payment_methods')->where('code', 'manual_transfer')->update([
                'name' => 'Transfer Bank / E-Wallet Manual (Verifikasi Admin)',
                'account_name' => 'Muhammad Pratomo',
                'is_active' => true,
                'sort_order' => 2,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('payment_methods')->where('code', 'manual_transfer')->delete();
    }
};
