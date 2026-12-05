<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('buyer_sku_code', 100)->nullable()->after('slug');
            $table->decimal('digiflazz_base_price', 12, 2)->nullable()->after('original_price');

            $table->index('buyer_sku_code');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('digiflazz_ref_id', 100)->nullable()->after('payment_proof_url');
            $table->string('digiflazz_status', 50)->nullable()->after('digiflazz_ref_id');
            $table->string('digiflazz_rc', 20)->nullable()->after('digiflazz_status');
            $table->string('digiflazz_sn', 255)->nullable()->after('digiflazz_rc');
            $table->text('digiflazz_message')->nullable()->after('digiflazz_sn');

            $table->index('digiflazz_ref_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['digiflazz_ref_id']);
            $table->dropColumn([
                'digiflazz_ref_id',
                'digiflazz_status',
                'digiflazz_rc',
                'digiflazz_sn',
                'digiflazz_message',
            ]);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['buyer_sku_code']);
            $table->dropColumn(['buyer_sku_code', 'digiflazz_base_price']);
        });
    }
};
