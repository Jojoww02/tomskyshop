<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Game;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Promo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PreCheckoutPromoAndManualTransferTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config([
            'services.digiflazz.username' => 'testuser',
            'services.digiflazz.api_key' => 'dev-secret-key',
            'services.digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'services.digiflazz.testing' => true,
            'services.digiflazz.ml_check_sku' => '',
            'services.fonnte.token' => '',
        ]);

        $category = Category::create(['name' => 'MOBA', 'slug' => 'moba', 'icon' => 'gamepad']);
        $this->game = Game::create([
            'name' => 'Free Fire',
            'slug' => 'free-fire',
            'category_id' => $category->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $this->product = Product::create([
            'game_id' => $this->game->id,
            'name' => 'Free Fire 140 Diamonds',
            'slug' => 'ff-140-diamonds',
            'buyer_sku_code' => 'ff140',
            'price' => 20000,
            'digiflazz_base_price' => 18000,
            'package_type' => 'diamonds',
            'game_currency_amount' => '140',
            'is_active' => true,
            'stock' => 5,
        ]);

        PaymentMethod::updateOrCreate(
            ['code' => 'manual_transfer'],
            [
                'name' => 'Transfer Bank / E-Wallet Manual (Verifikasi Admin)',
                'type' => 'bank',
                'account_name' => 'Muhammad Pratomo',
                'min_amount' => 1000,
                'max_amount' => 50000000,
                'is_active' => true,
                'sort_order' => 2,
            ],
        );
    }

    public function test_pre_checkout_promo_validation_checks_valid_and_invalid_coupons(): void
    {
        Promo::create([
            'code' => 'HEMAT3K',
            'name' => 'Potongan Rp 3.000',
            'type' => 'fixed',
            'discount_value' => 3000,
            'min_order_amount' => 15000,
            'usage_limit' => 10,
            'used_count' => 0,
            'start_date' => now()->subHour(),
            'end_date' => now()->addDay(),
            'is_active' => true,
        ]);

        Promo::create([
            'code' => 'MIN50K',
            'name' => 'Minimal 50 Ribu',
            'type' => 'fixed',
            'discount_value' => 5000,
            'min_order_amount' => 50000,
            'is_active' => true,
        ]);

        // 1. Non-existent coupon -> 422
        $this->postJson('/games/validate-promo', [
            'code' => 'NGASAL99',
            'product_id' => $this->product->id,
        ])
            ->assertStatus(422)
            ->assertJson([
                'ok' => false,
                'valid' => false,
            ]);

        // 2. Below minimum order -> 422
        $this->postJson('/games/validate-promo', [
            'code' => 'MIN50K',
            'product_id' => $this->product->id,
        ])
            ->assertStatus(422)
            ->assertJson([
                'ok' => false,
                'valid' => false,
            ]);

        // 3. Valid coupon -> 200 with exact discount & final_amount
        $this->postJson('/games/validate-promo', [
            'code' => 'hemat3k',
            'product_id' => $this->product->id,
        ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'valid' => true,
                'code' => 'HEMAT3K',
                'subtotal' => 20000,
                'discount_amount' => 3000,
                'final_amount' => 17000,
            ]);
    }

    public function test_manual_transfer_order_proof_upload_and_admin_approval_fulfills_digiflazz(): void
    {
        $buyerUser = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        Promo::create([
            'code' => 'PROMO2K',
            'name' => 'Diskon 2K',
            'type' => 'fixed',
            'discount_value' => 2000,
            'min_order_amount' => 10000,
            'is_active' => true,
        ]);

        // 1. Buyer creates order with manual_transfer & pre-validated discount_code
        $this->actingAs($buyerUser)->post('/orders', [
            'product_id' => $this->product->id,
            'target_user_id' => '99887766',
            'quantity' => 1,
            'payment_method' => 'manual_transfer',
            'manual_bank' => 'BCA',
            'discount_code' => 'PROMO2K',
        ])->assertRedirect();

        $order = Order::with('payment')->firstOrFail();
        $this->assertSame('manual_transfer', $order->payment_method);
        $this->assertSame(18000, (int) $order->sell_price_rupiah);
        $this->assertSame('BCA', $order->payment->metadata['manual_bank']);
        $this->assertSame('6871385316', $order->payment->metadata['account_number']);
        $this->assertSame('Muhammad Pratomo', $order->payment->metadata['account_name']);
        $this->assertGreaterThan(18000, (int) $order->payment->amount);

        // 2. Buyer uploads transfer proof image + sender name
        $fakeReceipt = UploadedFile::fake()->image('bukti-bca.png', 400, 600);
        $this->actingAs($buyerUser)->post('/orders/' . $order->order_number . '/payment-proof', [
            'sender_name' => 'Budi Pembeli',
            'proof_file' => $fakeReceipt,
            'manual_bank' => 'BCA',
        ])->assertRedirect('/orders/' . $order->order_number);

        $order->refresh()->load('payment');
        $this->assertNotEmpty($order->payment_proof_url);
        $this->assertSame('Budi Pembeli', $order->payment->metadata['sender_name']);

        // Buyer & Admin can view uploaded private proof file, stranger gets 403
        $stranger = User::factory()->create();
        $this->actingAs($buyerUser)->get('/orders/' . $order->order_number . '/payment-proof-file')->assertOk();
        $this->actingAs($admin)->get('/orders/' . $order->order_number . '/payment-proof-file')->assertOk();
        $this->actingAs($stranger)->get('/orders/' . $order->order_number . '/payment-proof-file')->assertForbidden();

        // 3. Admin approves proof -> triggers Digiflazz fulfillment & AuditLog
        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => fn ($req) => Http::response([
                'data' => [
                    'ref_id' => $req['ref_id'],
                    'customer_no' => $req['customer_no'],
                    'buyer_sku_code' => 'ff140',
                    'message' => 'Transaksi Sukses',
                    'status' => 'Sukses',
                    'rc' => '00',
                    'sn' => 'SN-MANUAL-APPROVE-01',
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->post('/admin/orders/' . $order->order_number . '/approve-payment', [
            'admin_notes' => 'Mutasi BCA masuk sesuai nominal unik',
        ])->assertRedirect('/admin/orders/' . $order->order_number);

        $order->refresh()->load('payment');
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->payment_status);
        $this->assertSame(Payment::STATUS_SUCCESS, $order->payment->status);
        $this->assertSame('SN-MANUAL-APPROVE-01', $order->digiflazz_sn);
        $this->assertTrue(AuditLog::query()->where('action', 'ORDER_MANUAL_PAYMENT_APPROVED')->where('target_id', (string) $order->id)->exists());

        // Double approval must be blocked
        $this->actingAs($admin)
            ->post('/admin/orders/' . $order->order_number . '/approve-payment')
            ->assertSessionHasErrors('approve');
    }

    public function test_admin_can_reject_invalid_manual_transfer_proof_and_restore_stock(): void
    {
        $buyerUser = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($buyerUser)->post('/orders', [
            'product_id' => $this->product->id,
            'target_user_id' => '11223344',
            'quantity' => 2,
            'payment_method' => 'manual_transfer',
            'manual_bank' => 'BRI',
            'sender_name' => 'Test Reject',
            'payment_proof_url' => 'https://example.com/fake-proof.jpg',
        ])->assertRedirect();

        $this->assertSame(3, $this->product->fresh()->stock);
        $order = Order::firstOrFail();

        $this->actingAs($admin)->post('/admin/orders/' . $order->order_number . '/reject-payment', [
            'reason' => 'Nominal mutasi tidak ditemukan di rekening BRI',
        ])->assertRedirect('/admin/orders/' . $order->order_number);

        $order->refresh()->load('payment');
        $this->assertSame(Order::STATUS_FAILED, $order->status);
        $this->assertSame(Order::PAYMENT_STATUS_FAILED, $order->payment_status);
        $this->assertSame(5, $this->product->fresh()->stock);
        $this->assertSame('Nominal mutasi tidak ditemukan di rekening BRI', $order->payment->metadata['rejection_reason']);
        $this->assertTrue(AuditLog::query()->where('action', 'ORDER_MANUAL_PAYMENT_REJECTED')->where('target_id', (string) $order->id)->exists());
    }
}
