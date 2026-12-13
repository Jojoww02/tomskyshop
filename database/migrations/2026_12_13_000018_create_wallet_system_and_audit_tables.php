<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Google SSO columns on users table
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'google_id')) {
                $table->string('google_id', 100)->nullable()->unique()->after('email');
            }
            if (!Schema::hasColumn('users', 'avatar_url')) {
                $table->string('avatar_url', 500)->nullable()->after('phone');
            }
        });

        // 2. Dedicated buyers table (all money fields in BIGINT integer Rupiah bulat)
        Schema::create('buyers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('google_id', 100)->nullable()->unique();
            $table->string('name', 150);
            $table->string('email', 191)->unique();
            $table->string('phone', 25)->nullable();
            $table->string('avatar_url', 500)->nullable();
            $table->bigInteger('balance')->default(0); // Rupiah bulat (integer >= 0)
            $table->string('status', 20)->default('ACTIVE'); // ACTIVE | SUSPENDED
            $table->unsignedInteger('failed_gift_card_attempts')->default(0);
            $table->timestamp('gift_card_locked_until')->nullable();
            $table->timestamps();

            $table->index('phone');
            $table->index('status');
        });

        // 3. deposits table (Flow A: Isi Saldo Manual Buyer & Approval Admin)
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->string('deposit_code', 50)->unique();
            $table->foreignId('buyer_id')->constrained('buyers')->restrictOnDelete();
            $table->bigInteger('amount'); // Nominal permintaan isi saldo (Rupiah bulat)
            $table->integer('unique_code')->default(0); // Kode unik transfer (Rupiah bulat)
            $table->bigInteger('final_amount'); // Nominal transfer & kredit (Rupiah bulat)
            $table->string('payment_method', 50); // BCA | MANDIRI | BRI | BNI | QRIS_MANUAL
            $table->string('sender_name', 120)->nullable();
            $table->string('proof_url', 500)->nullable();
            $table->string('status', 30)->default('PENDING'); // PENDING | APPROVED | REJECTED | EXPIRED | CANCELLED
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->bigInteger('digiflazz_saldo_snapshot')->nullable(); // Snapshot cek-saldo Digiflazz saat approval
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index('status');
            $table->index('created_at');
        });

        // 4. digiflazz_deposits table (Flow A: Request Tiket Deposit Supplier Digiflazz oleh Admin)
        Schema::create('digiflazz_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('bank', 30); // BCA | MANDIRI | BRI | BNI
            $table->string('owner_name', 150);
            $table->bigInteger('requested_amount'); // Rupiah bulat yang direquest
            $table->bigInteger('transfer_amount')->nullable(); // Rupiah bulat + angka unik balasan Digiflazz
            $table->string('notes', 191)->nullable(); // Berita transfer wajib dari Digiflazz
            $table->string('rc', 20)->nullable();
            $table->string('status', 30)->default('REQUESTED'); // REQUESTED | FAILED | COMPLETED
            $table->json('raw_response')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('created_at');
        });

        // 5. gift_cards table (Flow B: Redeem Gift Card atomik)
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->bigInteger('amount'); // Nilai saldo Rupiah bulat
            $table->string('status', 20)->default('ACTIVE'); // ACTIVE | REDEEMED | EXPIRED | VOID
            $table->foreignId('redeemed_by_buyer_id')->nullable()->constrained('buyers')->nullOnDelete();
            $table->timestamp('redeemed_at')->nullable();
            $table->string('redeemed_ip', 45)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('redeemed_by_buyer_id');
        });

        // 6. Upgrade transactions table to integer Rupiah bulat + buyer_id + flow_status + idempotency_key
        $legacyRows = [];
        if (Schema::hasTable('transactions')) {
            $legacyRows = DB::table('transactions')->get()->all();
            Schema::drop('transactions');
        }

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('trx_code', 50)->unique();
            $table->foreignId('buyer_id')->nullable()->constrained('buyers')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30); // DEPOSIT | GIFT_CARD | ORDER_PAYMENT | ORDER_REFUND | ADMIN_CREDIT | ADMIN_DEBIT
            $table->string('direction', 10)->default('CREDIT'); // CREDIT | DEBIT
            $table->bigInteger('amount'); // Rupiah bulat (> 0)
            $table->bigInteger('balance_before'); // Rupiah bulat (>= 0)
            $table->bigInteger('balance_after'); // Rupiah bulat (>= 0)
            $table->string('flow_status', 30)->default('COMPLETED'); // PENDING | PAID | PROCESSING | COMPLETED | FAILED | REFUNDED
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('buyer_id');
            $table->index('user_id');
            $table->index('type');
            $table->index('flow_status');
            $table->index(['reference_type', 'reference_id']);
            $table->index('created_at');
        });

        foreach ($legacyRows as $idx => $row) {
            DB::table('transactions')->insert([
                'trx_code' => 'TRX-LEGACY-' . ($row->id ?? ($idx + 1)),
                'buyer_id' => null,
                'user_id' => $row->user_id ?? null,
                'type' => strtoupper((string) ($row->type ?? 'TOPUP')),
                'direction' => in_array(strtolower((string) ($row->type ?? '')), ['purchase', 'withdrawal'], true) ? 'DEBIT' : 'CREDIT',
                'amount' => (int) round((float) ($row->amount ?? 0)),
                'balance_before' => (int) round((float) ($row->balance_before ?? 0)),
                'balance_after' => (int) round((float) ($row->balance_after ?? 0)),
                'flow_status' => 'COMPLETED',
                'idempotency_key' => 'LEGACY:' . ($row->id ?? ($idx + 1)),
                'reference_type' => $row->reference_type ?? null,
                'reference_id' => $row->reference_id ?? null,
                'description' => $row->description ?? null,
                'created_at' => $row->created_at ?? now(),
                'updated_at' => $row->created_at ?? now(),
            ]);
        }

        // 7. audit_logs table (Flow E & seluruh jejak audit finansial wajib)
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('buyers')->nullOnDelete();
            $table->string('action', 80);
            $table->string('target_type', 60)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->bigInteger('amount')->nullable(); // Rupiah bulat (bisa positif/negatif pada adjustment)
            $table->bigInteger('balance_before')->nullable(); // Rupiah bulat
            $table->bigInteger('balance_after')->nullable(); // Rupiah bulat
            $table->text('reason')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('actor_user_id');
            $table->index('buyer_id');
            $table->index('action');
            $table->index(['target_type', 'target_id']);
            $table->index('created_at');
        });

        // 8. Link orders to buyers + integer sell_price_rupiah + flow_status + buyer_phone (Fonnte WA)
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('buyer_id')->nullable()->after('user_id')->constrained('buyers')->nullOnDelete();
            $table->string('buyer_phone', 25)->nullable()->after('target_nickname');
            $table->bigInteger('sell_price_rupiah')->default(0)->after('final_amount');
            $table->string('flow_status', 30)->default('WAITING_PAYMENT')->after('payment_status');
            $table->timestamp('refunded_at')->nullable()->after('paid_at');
            $table->json('wa_notifications_sent')->nullable()->after('admin_notes');

            $table->index('buyer_id');
            $table->index('flow_status');
        });

        // Backfill sell_price_rupiah on existing orders if any
        DB::table('orders')->orderBy('id')->chunk(200, function ($orders) {
            foreach ($orders as $order) {
                $flowStatus = match ($order->status) {
                    'completed' => 'SUCCESS',
                    'processing' => 'PROCESSING_SUPPLIER',
                    'failed', 'cancelled' => 'FAILED',
                    default => ($order->payment_status === 'paid' ? 'PAID' : 'WAITING_PAYMENT'),
                };

                DB::table('orders')
                    ->where('id', $order->id)
                    ->update([
                        'sell_price_rupiah' => (int) round((float) $order->final_amount),
                        'flow_status' => $flowStatus,
                    ]);
            }
        });

        // 9. Register Wallet payment method so buyers can pay via Saldo Wallet at checkout
        $now = now();
        $exists = DB::table('payment_methods')->where('code', 'wallet')->exists();
        if (!$exists) {
            DB::table('payment_methods')->insert([
                'name' => 'Saldo Wallet TomSkyShop',
                'code' => 'wallet',
                'type' => 'wallet',
                'account_number' => null,
                'account_name' => 'Saldo Akun Buyer (Instan)',
                'min_amount' => 1000,
                'max_amount' => 50000000,
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('payment_methods')->where('code', 'wallet')->update([
                'is_active' => true,
                'sort_order' => 0,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('payment_methods')->where('code', 'wallet')->delete();

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('buyer_id');
            $table->dropIndex(['flow_status']);
            $table->dropColumn([
                'buyer_phone',
                'sell_price_rupiah',
                'flow_status',
                'refunded_at',
                'wa_notifications_sent',
            ]);
        });

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('transactions');

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_before', 15, 2);
            $table->decimal('balance_after', 15, 2);
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::dropIfExists('gift_cards');
        Schema::dropIfExists('digiflazz_deposits');
        Schema::dropIfExists('deposits');
        Schema::dropIfExists('buyers');

        Schema::table('users', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('users', 'google_id')) {
                $cols[] = 'google_id';
            }
            if (Schema::hasColumn('users', 'avatar_url')) {
                $cols[] = 'avatar_url';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
