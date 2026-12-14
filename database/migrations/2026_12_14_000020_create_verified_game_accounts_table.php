<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verified_game_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('game_slug', 100);
            $table->string('customer_no', 120);
            $table->string('target_user_id', 80)->nullable();
            $table->string('target_zone_id', 40)->nullable();
            $table->string('nickname', 191)->nullable();
            $table->string('status', 20)->default('pending'); // verified | pending | failed
            $table->string('ref_id', 80)->nullable();
            $table->string('sn', 255)->nullable();
            $table->text('last_message')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['game_slug', 'customer_no']);
            $table->index('ref_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verified_game_accounts');
    }
};
