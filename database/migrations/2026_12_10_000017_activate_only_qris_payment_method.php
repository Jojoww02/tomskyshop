<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payment_methods')) {
            return;
        }

        $now = now();

        // Pastikan metode QRIS ShopeePay terdaftar dan aktif sebagai urutan utama
        $exists = DB::table('payment_methods')->where('code', 'qris')->exists();

        if (!$exists) {
            DB::table('payment_methods')->insert([
                'name' => 'QRIS (ShopeePay / Semua E-Wallet & M-Banking)',
                'code' => 'qris',
                'type' => 'qris',
                'image_url' => null,
                'account_number' => null,
                'account_name' => 'ShopeePay Merchant QRIS',
                'min_amount' => 1000,
                'max_amount' => 10000000,
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('payment_methods')
                ->where('code', 'qris')
                ->update([
                    'name' => 'QRIS (ShopeePay / Semua E-Wallet & M-Banking)',
                    'is_active' => true,
                    'sort_order' => 0,
                    'updated_at' => $now,
                ]);
        }

        // Sembunyikan DANA Sandbox & metode pembayaran dummy lainnya hingga siap produksi
        DB::table('payment_methods')
            ->where('code', '!=', 'qris')
            ->update([
                'is_active' => false,
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        // Tidak mengaktifkan ulang rekening dummy secara otomatis saat rollback
    }
};
