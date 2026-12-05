<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('check_sku_code', 100)->nullable()->after('slug');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('target_nickname', 150)->nullable()->after('target_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('target_nickname');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('check_sku_code');
        });
    }
};
