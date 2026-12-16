<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Services\DigiflazzService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzMobileLegendsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.digiflazz.username' => 'testuser',
            'services.digiflazz.api_key' => 'dev-secret-key',
            'services.digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'services.digiflazz.testing' => true,
            'services.digiflazz.webhook_secret' => 'my-webhook-secret',
            'services.digiflazz.webhook_ips' => '114.79.5.170,114.79.2.166,52.74.250.133',
        ]);
    }

    public function test_sync_mobile_legends_products_creates_and_updates_products(): void
    {
        $category = Category::create(['name' => 'MOBA', 'slug' => 'moba', 'icon' => 'gamepad']);
        $game = Game::create([
            'name' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'category_id' => $category->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        // Dummy non-Digiflazz product from seeder should be deactivated after sync
        $staleDummy = Product::create([
            'game_id' => $game->id,
            'name' => '706 Diamonds',
            'slug' => '706-diamonds-dummy',
            'buyer_sku_code' => null,
            'price' => 165000,
            'package_type' => 'diamonds',
            'game_currency_amount' => '706',
            'is_active' => true,
            'is_featured' => true,
            'stock' => -1,
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/price-list' => Http::response([
                'data' => [
                    [
                        'product_name' => 'MOBILE LEGENDS 5 Diamond',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'buyer_sku_code' => 'pre-dup-5',
                        'price' => 1525,
                        'multi' => false,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'stock' => 0,
                    ],
                    [
                        'product_name' => 'MOBILE LEGENDS 5 Diamond',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'buyer_sku_code' => 'ml5',
                        'price' => 1605,
                        'multi' => true,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'stock' => 0,
                    ],
                    [
                        'product_name' => '86 Diamonds',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'buyer_sku_code' => 'ML86',
                        'price' => 19500,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'stock' => 0,
                        'desc' => 'Masukkan User ID + Zone ID',
                    ],
                    [
                        'product_name' => 'Weekly Diamond Pass',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'buyer_sku_code' => 'MLWDP',
                        'price' => 26200,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'stock' => 0,
                        'desc' => 'Weekly Diamond Pass MLBB',
                    ],
                    [
                        'product_name' => 'Mobile Legends Cek Username',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'buyer_sku_code' => 'MLCEK',
                        'price' => 50,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'stock' => 0,
                        'desc' => 'Cek Username MLBB',
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('digiflazz:sync-ml --margin=10')
            ->assertSuccessful();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.digiflazz.com/v1/price-list'
                && $request['cmd'] === 'prepaid'
                && $request['brand'] === 'MOBILE LEGENDS'
                && $request['category'] === 'Games'
                && !array_key_exists('code', $request->data())
                && $request['sign'] === md5('testuserdev-secret-keypricelist');
        });

        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'ML86',
            'digiflazz_base_price' => 19500,
            'price' => 21500,
            'package_type' => 'diamonds',
            'game_currency_amount' => '86',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'MLWDP',
            'package_type' => 'pass',
        ]);

        $this->assertDatabaseMissing('products', [
            'buyer_sku_code' => 'MLCEK',
        ]);

        $this->assertDatabaseHas('games', [
            'slug' => 'mobile-legends',
            'check_sku_code' => 'MLCEK',
        ]);

        // Duplicate 5 Diamond: multi=true ('ml5') stays active, non-multi duplicate ('pre-dup-5') is deactivated
        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'ml5',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'pre-dup-5',
            'is_active' => false,
        ]);

        // Dummy seeder product without buyer_sku_code is deactivated
        $this->assertFalse($staleDummy->fresh()->is_active);
    }

    public function test_mobile_legends_order_fulfillment_formats_customer_no_and_updates_sn(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['name' => 'MOBA', 'slug' => 'moba', 'icon' => 'gamepad']);
        $game = Game::create([
            'name' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'category_id' => $category->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $product = Product::create([
            'game_id' => $game->id,
            'name' => '86 Diamonds',
            'slug' => '86-diamonds',
            'buyer_sku_code' => 'ML86',
            'price' => 22000,
            'digiflazz_base_price' => 19500,
            'package_type' => 'diamonds',
            'game_currency_amount' => '86',
            'is_active' => true,
            'stock' => -1,
        ]);
        PaymentMethod::create([
            'name' => 'GoPay',
            'code' => 'gopay',
            'type' => 'ewallet',
            'min_amount' => 5000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => function ($request) {
                return Http::response([
                    'data' => [
                        'ref_id' => $request['ref_id'],
                        'customer_no' => $request['customer_no'],
                        'buyer_sku_code' => 'ML86',
                        'message' => 'Transaksi Pending',
                        'status' => 'Pending',
                        'rc' => '03',
                        'sn' => '',
                    ],
                ], 200);
            },
        ]);

        $response = $this->actingAs($user)->post('/orders', [
            'product_id' => $product->id,
            'target_user_id' => '12345678 (1234)',
            'quantity' => 1,
            'payment_method' => 'gopay',
        ]);

        $response->assertRedirect();

        $order = Order::firstOrFail();
        // Before Payment Gateway confirms payment, Digiflazz MUST NOT be called!
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame(Order::PAYMENT_STATUS_UNPAID, $order->payment_status);
        Http::assertNothingSent();

        // Payment Gateway webhook callback arrives with HMAC signature -> automatically triggers Digiflazz
        config(['services.payment_gateway.webhook_secret' => 'pg-secret-key']);
        $pgPayload = json_encode([
            'order_number' => $order->order_number,
            'status' => 'success',
            'payment_reference' => 'PG-REF-999',
        ]);
        $pgSig = 'sha256=' . hash_hmac('sha256', $pgPayload, 'pg-secret-key');

        $this->call(
            'POST',
            '/api/v1/payments/callback',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_PAYMENT_SIGNATURE' => $pgSig,
            ],
            $pgPayload
        )->assertOk();

        // Duplicate PG webhook must be idempotent (must NOT call Digiflazz a second time)
        $this->call(
            'POST',
            '/api/v1/payments/callback',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_PAYMENT_SIGNATURE' => $pgSig,
            ],
            $pgPayload
        )->assertOk();

        Http::assertSentCount(1);

        $order->refresh();
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->payment_status);
        $this->assertSame(Order::STATUS_PROCESSING, $order->status);
        $this->assertSame('Pending', $order->digiflazz_status);

        Http::assertSent(function ($request) use ($order) {
            return $request->url() === 'https://api.digiflazz.com/v1/transaction'
                && $request['buyer_sku_code'] === 'ML86'
                && $request['customer_no'] === '123456781234'
                && $request['ref_id'] === $order->order_number
                && $request['testing'] === true
                && $request['sign'] === md5('testuserdev-secret-key' . $order->order_number);
        });

        // Simulate Digiflazz async webhook callback when transaction succeeds
        $webhookPayload = json_encode([
            'data' => [
                'ref_id' => $order->order_number,
                'status' => 'Sukses',
                'rc' => '00',
                'sn' => 'MLBB-SN-99887766',
                'message' => 'Transaksi Sukses',
            ],
        ]);
        $signature = 'sha1=' . hash_hmac('sha1', $webhookPayload, 'my-webhook-secret');

        $webhookRes = $this->call(
            'POST',
            '/api/v1/digiflazz/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_DIGIFLAZZ_SIGNATURE' => $signature,
                'REMOTE_ADDR' => '52.74.250.133',
            ],
            $webhookPayload
        );

        $webhookRes->assertOk();

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame('Sukses', $order->digiflazz_status);
        $this->assertSame('MLBB-SN-99887766', $order->digiflazz_sn);
    }

    public function test_check_account_caches_nickname_and_enforces_verification_before_checkout(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['name' => 'MOBA', 'slug' => 'moba', 'icon' => 'gamepad']);
        $game = Game::create([
            'name' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'check_sku_code' => 'MLCEK',
            'category_id' => $category->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $product = Product::create([
            'game_id' => $game->id,
            'name' => '86 Diamonds',
            'slug' => '86-diamonds',
            'buyer_sku_code' => 'ML86',
            'price' => 22000,
            'digiflazz_base_price' => 19500,
            'package_type' => 'diamonds',
            'game_currency_amount' => '86',
            'is_active' => true,
            'stock' => -1,
        ]);
        PaymentMethod::create([
            'name' => 'GoPay',
            'code' => 'gopay',
            'type' => 'ewallet',
            'min_amount' => 5000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Checkout must be rejected before Cek ID is performed
        $this->actingAs($user)
            ->get('/checkout?product_id=' . $product->id . '&target_user_id=' . urlencode('12345678 (1234)'))
            ->assertStatus(422);

        $this->actingAs($user)
            ->post('/orders', [
                'product_id' => $product->id,
                'target_user_id' => '12345678 (1234)',
                'quantity' => 1,
                'payment_method' => 'gopay',
            ])
            ->assertStatus(422);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => function ($request) {
                if ($request['buyer_sku_code'] === 'MLCEK') {
                    return Http::response([
                        'data' => [
                            'ref_id' => $request['ref_id'],
                            'customer_no' => $request['customer_no'],
                            'buyer_sku_code' => 'MLCEK',
                            'message' => 'Transaksi Sukses',
                            'status' => 'Sukses',
                            'rc' => '00',
                            'sn' => 'User ID 12345678 Zone 1234 / Username SkyKing',
                        ],
                    ], 200);
                }

                return Http::response([
                    'data' => [
                        'ref_id' => $request['ref_id'],
                        'customer_no' => $request['customer_no'],
                        'buyer_sku_code' => 'ML86',
                        'message' => 'Transaksi Sukses',
                        'status' => 'Sukses',
                        'rc' => '00',
                        'sn' => 'MLBB-SN-111',
                    ],
                ], 200);
            },
        ]);

        // First check hits Digiflazz
        $checkRes = $this->postJson('/games/mobile-legends/check-account', [
            'user_id' => '12345678',
            'zone_id' => '1234',
        ]);
        $checkRes->assertOk()
            ->assertJson([
                'ok' => true,
                'status' => 'verified',
                'nickname' => 'SkyKing',
                'customer_no' => '123456781234',
                'cached' => false,
            ]);

        // Second check returns from cache without hitting Digiflazz again
        $cachedRes = $this->postJson('/games/mobile-legends/check-account', [
            'user_id' => '12345678',
            'zone_id' => '1234',
        ]);
        $cachedRes->assertOk()
            ->assertJson([
                'ok' => true,
                'status' => 'verified',
                'nickname' => 'SkyKing',
                'cached' => true,
            ]);

        Http::assertSentCount(1);

        // Now single-page game order flow and legacy /checkout redirect succeed and persist target_nickname
        $this->actingAs($user)
            ->get('/checkout?product_id=' . $product->id . '&target_user_id=' . urlencode('12345678 (1234)'))
            ->assertRedirect();

        $this->actingAs($user)
            ->post('/orders', [
                'product_id' => $product->id,
                'target_user_id' => '12345678 (1234)',
                'quantity' => 1,
                'payment_method' => 'gopay',
            ])
            ->assertRedirect();

        $order = Order::where('user_id', $user->id)->firstOrFail();

        // Order starts unpaid & pending; Digiflazz top-up has NOT been called yet (only 1 call so far: MLCEK)
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'target_user_id' => '12345678 (1234)',
            'target_nickname' => 'SkyKing',
            'status' => Order::STATUS_PENDING,
            'payment_status' => Order::PAYMENT_STATUS_UNPAID,
        ]);
        Http::assertSentCount(1);

        // Simulate Payment Gateway callback (explicitly enabled only for this unit test) -> automatically triggers Digiflazz ML86 -> completed!
        config(['services.payment_gateway.simulator_enabled' => true]);
        $this->actingAs($user)
            ->post("/orders/{$order->order_number}/simulate-payment", [
                'status' => 'success',
            ])
            ->assertRedirect();

        Http::assertSentCount(2);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'user_id' => $user->id,
            'target_user_id' => '12345678 (1234)',
            'target_nickname' => 'SkyKing',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'status' => Order::STATUS_COMPLETED,
            'digiflazz_sn' => 'MLBB-SN-111',
        ]);
    }

    public function test_pending_account_check_updates_via_webhook_without_recharging_saldo(): void
    {
        $category = Category::create(['name' => 'MOBA', 'slug' => 'moba', 'icon' => 'gamepad']);
        Game::create([
            'name' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'check_sku_code' => 'MLCEK',
            'category_id' => $category->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => function ($request) {
                return Http::response([
                    'data' => [
                        'ref_id' => $request['ref_id'],
                        'customer_no' => $request['customer_no'],
                        'buyer_sku_code' => 'MLCEK',
                        'message' => 'Transaksi Pending',
                        'status' => 'Pending',
                        'rc' => '03',
                        'sn' => '',
                    ],
                ], 200);
            },
        ]);

        $pendingRes = $this->postJson('/games/mobile-legends/check-account', [
            'user_id' => '87654321',
            'zone_id' => '9999',
        ]);
        $pendingRes->assertOk()
            ->assertJson([
                'ok' => true,
                'status' => 'pending',
                'customer_no' => '876543219999',
            ]);

        $refId = $pendingRes->json('ref_id');
        $this->assertNotEmpty($refId);

        // Polling within 60s returns pending from cache without hitting Digiflazz again
        $this->postJson('/games/mobile-legends/check-account', [
            'user_id' => '87654321',
            'zone_id' => '9999',
        ])->assertOk()->assertJson(['status' => 'pending', 'cached' => true]);

        Http::assertSentCount(1);

        // Webhook delivers nickname
        $webhookPayload = json_encode([
            'data' => [
                'ref_id' => $refId,
                'customer_no' => '876543219999',
                'buyer_sku_code' => 'MLCEK',
                'status' => 'Sukses',
                'rc' => '00',
                'sn' => 'MythicGlory99',
                'message' => 'Transaksi Sukses',
            ],
        ]);
        $signature = 'sha1=' . hash_hmac('sha1', $webhookPayload, 'my-webhook-secret');

        $this->call(
            'POST',
            '/api/v1/digiflazz/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_DIGIFLAZZ_SIGNATURE' => $signature,
                'REMOTE_ADDR' => '52.74.250.133',
            ],
            $webhookPayload
        )->assertOk()->assertJson(['ok' => true, 'type' => 'account_check']);

        // Next poll resolves verified nickname from cache
        $this->postJson('/games/mobile-legends/check-account', [
            'user_id' => '87654321',
            'zone_id' => '9999',
        ])->assertOk()->assertJson([
            'ok' => true,
            'status' => 'verified',
            'nickname' => 'MythicGlory99',
            'cached' => true,
        ]);

        Http::assertSentCount(1);
    }
}
