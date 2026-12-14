<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add membership_tier to buyers table (default: 'regular')
        Schema::table('buyers', function (Blueprint $table) {
            if (!Schema::hasColumn('buyers', 'membership_tier')) {
                $table->string('membership_tier', 20)->default('regular')->after('status');
                $table->timestamp('membership_updated_at')->nullable()->after('membership_tier');
                $table->index('membership_tier');
            }
        });

        // 2. Create membership_requests table (PK string MBR-<timestamp>-<hex>, integer Rupiah bulat)
        Schema::create('membership_requests', function (Blueprint $table) {
            $table->string('id', 50)->primary(); // Format: MBR-<timestamp>-<hex>
            $table->foreignId('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->string('buyer_username', 191);
            $table->string('buyer_name', 150);
            $table->string('current_tier', 20)->default('regular');
            $table->string('target_tier', 20); // tom | tomtom | tomtomtom
            $table->bigInteger('amount'); // Harga paket upgrade Rupiah bulat dari server
            $table->integer('unique_code')->default(0);
            $table->bigInteger('final_amount'); // Nominal bayar / transfer Rupiah bulat
            $table->string('payment_method', 40); // SALDO_BUYER | QRIS | BCA | MANDIRI | BRI | BNI
            $table->string('proof_url', 500)->nullable();
            $table->string('status', 20)->default('Pending'); // Pending | Approved | Rejected
            $table->text('note')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index('status');
            $table->index('created_at');
        });

        // 3. Create app_configs table for dynamic Admin configuration (membershipConfig & disabledPayments)
        Schema::create('app_configs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('app_configs')->insert([
            [
                'key' => 'membership_config',
                'value' => json_encode([
                    'tom' => [
                        'name' => 'Tier Tom',
                        'discountPercent' => 1,
                        'price' => 50000,
                    ],
                    'tomtom' => [
                        'name' => 'Tier TomTom',
                        'discountPercent' => 2,
                        'price' => 100000,
                    ],
                    'tomtomtom' => [
                        'name' => 'Tier TomTomTom',
                        'discountPercent' => 3,
                        'price' => 300000,
                    ],
                ], JSON_THROW_ON_ERROR),
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'membership_disabled_payments',
                'value' => json_encode([], JSON_THROW_ON_ERROR),
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        // 4. Track applied membership tier & tier discount on orders
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'membership_tier')) {
                $table->string('membership_tier', 20)->default('regular')->after('quantity');
                $table->bigInteger('membership_discount_amount')->default(0)->after('discount_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('orders', 'membership_tier')) {
                $cols[] = 'membership_tier';
            }
            if (Schema::hasColumn('orders', 'membership_discount_amount')) {
                $cols[] = 'membership_discount_amount';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('app_configs');
        Schema::dropIfExists('membership_requests');

        Schema::table('buyers', function (Blueprint $table) {
            if (Schema::hasColumn('buyers', 'membership_tier')) {
                $table->dropIndex(['membership_tier']);
                $table->dropColumn(['membership_tier', 'membership_updated_at']);
            }
        });
    }
};
