<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Services\ShopeePayQrisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopeePayQrisTest extends TestCase
{
    use RefreshDatabase;

    private string $sampleStaticQris;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $qrisService = app(ShopeePayQrisService::class);

        // Construct a valid EMVCo Indonesian Static QRIS string with real CRC16
        $rawBody = implode('', [
            $qrisService->encodeTlv('00', '01'),
            $qrisService->encodeTlv('01', '11'),
            $qrisService->encodeTlv('26', '0016ID.CO.SHOPEE.WWW01189360091800218590000208218590000303UMI'),
            $qrisService->encodeTlv('51', '0014ID.CO.QRIS.WWW0215ID10243393542010303UMI'),
            $qrisService->encodeTlv('52', '5732'),
            $qrisService->encodeTlv('53', '360'),
            $qrisService->encodeTlv('58', 'ID'),
            $qrisService->encodeTlv('59', 'TOMSKYSHOP STORE'),
            $qrisService->encodeTlv('60', 'JAKARTA'),
            $qrisService->encodeTlv('61', '10110'),
        ]) . '6304';

        $this->sampleStaticQris = $rawBody . $qrisService->crc16($rawBody);

        config([
            'services.shopeepay.token' => 'B:TEST-MERCHANT-TOKEN-123456',
            'services.shopeepay.merchant_id' => 21859000,
            'services.shopeepay.store_id' => 23393542,
            'services.shopeepay.qris_static' => $this->sampleStaticQris,
            'services.shopeepay.detector_url' => '',
            'services.shopeepay.detector_api_key' => '',
            'services.shopeepay.expires_minutes' => 15,
            'services.digiflazz.username' => 'testuser',
            'services.digiflazz.api_key' => 'dev-secret-key',
            'services.digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'services.digiflazz.testing' => true,
        ]);
    }

    public function test_dynamic_qris_builder_locks_amount_and_recalculates_valid_crc16(): void
    {
        $qris = app(ShopeePayQrisService::class);

        $this->assertTrue($qris->isValidQris($this->sampleStaticQris));
        $this->assertFalse($qris->isValidQris(substr($this->sampleStaticQris, 0, -4) . '0000'));
        $this->assertSame('TOMSKYSHOP STORE', $qris->extractMerchantName($this->sampleStaticQris));

        $dynamic = $qris->buildDynamicQris($this->sampleStaticQris, 20137);

        $this->assertTrue($qris->isValidQris($dynamic));
        $this->assertSame('TOMSKYSHOP STORE', $qris->extractMerchantName($dynamic));

        $tags = collect($qris->parseTlv($dynamic))->keyBy('id');
        $this->assertSame('12', $tags['01']['value']);
        $this->assertSame('20137.00', $tags['54']['value']);
    }

    public function test_qris_checkout_allocates_unique_amount_detects_shopeepay_payment_and_prevents_double_claim(): void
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
            'name' => 'MOBILE LEGENDS 86 Diamond',
            'slug' => 'ml-86-diamond',
            'buyer_sku_code' => 'ml86',
            'price' => 20000,
            'digiflazz_base_price' => 18500,
            'package_type' => 'diamonds',
            'game_currency_amount' => '86',
            'is_active' => true,
            'stock' => -1,
        ]);
        PaymentMethod::updateOrCreate(
            ['code' => 'qris'],
            [
                'name' => 'QRIS ShopeePay',
                'type' => 'qris',
                'min_amount' => 1000,
                'is_active' => true,
                'sort_order' => 0,
            ],
        );

        // 1. Create two concurrent QRIS orders for the exact same product -> must get DIFFERENT unique payable amounts
        $this->actingAs($user)->post('/orders', [
            'product_id' => $product->id,
            'target_user_id' => '30627462 (2044)',
            'quantity' => 1,
            'payment_method' => 'qris',
        ])->assertRedirect();

        $this->actingAs($user)->post('/orders', [
            'product_id' => $product->id,
            'target_user_id' => '30627462 (2044)',
            'quantity' => 1,
            'payment_method' => 'qris',
        ])->assertRedirect();

        $orders = Order::with('payment')->orderBy('id')->get();
        $this->assertCount(2, $orders);

        $order1 = $orders[0];
        $order2 = $orders[1];

        $amount1 = (int) $order1->payment->metadata['qris_amount'];
        $amount2 = (int) $order2->payment->metadata['qris_amount'];

        $this->assertGreaterThan(20000, $amount1);
        $this->assertLessThan(21000, $amount1);
        $this->assertNotSame($amount1, $amount2);
        $this->assertNotEmpty($order1->payment->metadata['qris_payload']);

        // Format amount1 with Indonesian thousands separator like live ShopeePay Partner ("20.137")
        $shopeeFormattedAmount = number_format($amount1, 0, ',', '.');

        Http::fake([
            ShopeePayQrisService::PARTNER_TX_LIST_URL => Http::response([
                'code' => 0,
                'msg' => '',
                'data' => [
                    'list' => [
                        [
                            'transactionId' => '998877665544',
                            'externalTransactionId' => 'EXT-998877',
                            'displayTransactionId' => 'DISP-998877',
                            'createTime' => time(),
                            'merchantId' => 21859000,
                            'storeId' => 23393542,
                            'merchantName' => 'Tomskyshop',
                            'storeName' => 'Tomskyshop Store',
                            'amount' => $shopeeFormattedAmount,
                            'status' => 3,
                            'paymentMethodName' => 'QRIS',
                        ],
                    ],
                ],
            ], 200),
            'https://api.digiflazz.com/v1/transaction' => function ($request) {
                return Http::response([
                    'data' => [
                        'ref_id' => $request['ref_id'],
                        'customer_no' => $request['customer_no'],
                        'buyer_sku_code' => 'ml86',
                        'message' => 'Transaksi Sukses',
                        'status' => 'Sukses',
                        'rc' => '00',
                        'sn' => 'QRIS-DF-SN-999',
                    ],
                ], 200);
            },
        ]);

        // 2. Poll order1 status -> detects ShopeePay transaction, claims SPP-998877665544, fulfills Digiflazz automatically!
        $this->actingAs($user)
            ->getJson('/orders/' . $order1->order_number . '/status?force=1')
            ->assertOk()
            ->assertJson([
                'status' => Order::STATUS_COMPLETED,
                'payment_status' => Order::PAYMENT_STATUS_PAID,
                'digiflazz_sn' => 'QRIS-DF-SN-999',
                'payment' => [
                    'payment_reference' => 'SPP-998877665544',
                ],
            ]);

        // 3. Even if order2 somehow had the exact same qris_amount, transactionId 998877665544 cannot be double-claimed!
        $meta2 = $order2->payment->metadata;
        $meta2['qris_amount'] = $amount1;
        $order2->payment->update(['amount' => $amount1, 'metadata' => $meta2]);

        $this->actingAs($user)
            ->getJson('/orders/' . $order2->order_number . '/status?force=1')
            ->assertOk()
            ->assertJson([
                'status' => Order::STATUS_PENDING,
                'payment_status' => Order::PAYMENT_STATUS_UNPAID,
            ]);
    }

    public function test_admin_can_configure_static_qris_and_preview_dynamic_qr(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Rejects invalid QRIS CRC
        $this->actingAs($admin)
            ->post('/admin/qris', [
                'qris_static' => '00020101021163040000',
                'merchant_id' => 21859000,
                'store_id' => 23393542,
                'expires_minutes' => 15,
            ])
            ->assertSessionHasErrors('qris_static');

        // Accepts valid Static QRIS
        $this->actingAs($admin)
            ->post('/admin/qris', [
                'qris_static' => $this->sampleStaticQris,
                'merchant_id' => 21859000,
                'store_id' => 23393542,
                'expires_minutes' => 20,
            ])
            ->assertRedirect('/admin/qris');

        // Generates dynamic preview
        $this->actingAs($admin)
            ->postJson('/admin/qris/preview-dynamic', [
                'amount' => 15234,
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'amount' => 15234,
                'merchant_name' => 'TOMSKYSHOP STORE',
            ]);
    }

    public function test_only_qris_is_active_by_default_and_simulator_is_disabled(): void
    {
        $this->seed(\Database\Seeders\GameTopUpSeeder::class);

        $activeCodes = PaymentMethod::query()->active()->orderBy('code')->pluck('code')->all();
        $this->assertSame(['manual_transfer', 'qris', 'wallet'], $activeCodes);

        // Dummy promos & dummy unlinked products from seeder must remain inactive in production
        $this->assertSame(0, \App\Models\Promo::query()->where('is_active', true)->count());
        $this->assertSame(0, Product::query()->whereNull('buyer_sku_code')->where('is_active', true)->count());

        // Simulator must be disabled by default
        $this->assertFalse((bool) config('services.payment_gateway.simulator_enabled'));

        $user = User::factory()->create();
        $game = Game::where('slug', 'mobile-legends')->firstOrFail();
        $product = Product::create([
            'game_id' => $game->id,
            'name' => 'MOBILE LEGENDS 5 Diamond',
            'slug' => 'ml-5-diamond-live',
            'buyer_sku_code' => 'ml5',
            'price' => 2000,
            'package_type' => 'diamonds',
            'game_currency_amount' => '5',
            'is_active' => true,
            'stock' => -1,
        ]);

        $this->actingAs($user)->post('/orders', [
            'product_id' => $product->id,
            'target_user_id' => '30627462 (2044)',
            'quantity' => 1,
            'payment_method' => 'qris',
        ])->assertRedirect();

        $order = Order::firstOrFail();

        // Attempt to hit simulator endpoint must be forbidden (403)
        $this->actingAs($user)
            ->post('/orders/' . $order->order_number . '/simulate-payment', ['status' => 'success'])
            ->assertForbidden();

        // Attempting checkout with hidden 'dana' method must fail
        $this->actingAs($user)
            ->post('/orders', [
                'product_id' => $product->id,
                'target_user_id' => '30627462 (2044)',
                'quantity' => 1,
                'payment_method' => 'dana',
            ])
            ->assertNotFound();
    }

    public function test_qris_display_name_is_tomskyshop_and_detector_auth_expired_falls_back_to_direct_token(): void
    {
        $qris = app(ShopeePayQrisService::class);
        $warkopBody = implode('', [
            $qris->encodeTlv('00', '01'),
            $qris->encodeTlv('01', '11'),
            $qris->encodeTlv('26', '0016ID.CO.SHOPEE.WWW01189360091800233935420208233935420303UMI'),
            $qris->encodeTlv('51', '0014ID.CO.QRIS.WWW0215ID10265561349000303UMI'),
            $qris->encodeTlv('52', '5411'),
            $qris->encodeTlv('53', '360'),
            $qris->encodeTlv('58', 'ID'),
            $qris->encodeTlv('59', 'Warkop Tomsky'),
            $qris->encodeTlv('60', 'BEKASI'),
            $qris->encodeTlv('61', '17411'),
        ]) . '6304';
        $warkopStaticQris = $warkopBody . $qris->crc16($warkopBody);

        config([
            'services.shopeepay.qris_static' => $warkopStaticQris,
            'services.shopeepay.display_name' => 'TomSkyShop',
            'services.shopeepay.detector_url' => 'http://127.0.0.1:3002',
            'services.shopeepay.detector_api_key' => 'test-detector-key',
            'services.shopeepay.token' => 'B:FRESH-ENV-TOKEN-999',
        ]);

        $user = User::factory()->create();
        $category = Category::create(['name' => 'MOBA', 'slug' => 'moba-2', 'icon' => 'gamepad']);
        $game = Game::create([
            'name' => 'Mobile Legends',
            'slug' => 'mobile-legends-2',
            'category_id' => $category->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $product = Product::create([
            'game_id' => $game->id,
            'name' => 'MOBILE LEGENDS 5 Diamond',
            'slug' => 'ml-5-diamond-test',
            'buyer_sku_code' => 'ml5',
            'price' => 2000,
            'digiflazz_base_price' => 1500,
            'package_type' => 'diamonds',
            'game_currency_amount' => '5',
            'is_active' => true,
            'stock' => -1,
        ]);
        PaymentMethod::updateOrCreate(
            ['code' => 'qris'],
            [
                'name' => 'QRIS ShopeePay',
                'type' => 'qris',
                'min_amount' => 1000,
                'is_active' => true,
                'sort_order' => 1,
            ],
        );

        $this->actingAs($user)->post('/orders', [
            'product_id' => $product->id,
            'target_user_id' => '30627462 (2044)',
            'quantity' => 1,
            'payment_method' => 'qris',
        ])->assertRedirect();

        $order = Order::with('payment')->latest('id')->firstOrFail();
        $this->assertSame('TomSkyShop', $order->payment->metadata['qris_merchant_name']);

        $expectedQrisAmount = (int) $order->payment->metadata['qris_amount'];
        $shopeeFormattedAmount = number_format($expectedQrisAmount, 0, ',', '.');

        // External detector returns 503 AUTH_EXPIRED, AND ShopeePay Partner response includes keywords like authCode/expiredTime/token
        Http::fake([
            'http://127.0.0.1:3002/check-payment*' => Http::response([
                'success' => false,
                'error' => 'AUTH_EXPIRED',
                'message' => 'ShopeePay merchant session perlu diperbarui',
            ], 503),
            ShopeePayQrisService::PARTNER_TX_LIST_URL => Http::response([
                'code' => 0,
                'msg' => '',
                'data' => [
                    'nextPageToken' => 'page-token-xyz',
                    'list' => [
                        [
                            'transactionId' => '777888999111',
                            'externalTransactionId' => 'EXT-AUTH-TOKEN-1',
                            'authCode' => 'AUTH-OK-200',
                            'expiredTime' => time() + 600,
                            'loginSession' => 'active',
                            'createTime' => time(),
                            'merchantId' => 21859000,
                            'storeId' => 23393542,
                            'amount' => $shopeeFormattedAmount,
                            'status' => 3,
                            'paymentMethodName' => 'QRIS',
                        ],
                    ],
                ],
            ], 200),
            'https://api.digiflazz.com/v1/transaction' => fn ($req) => Http::response([
                'data' => [
                    'ref_id' => $req['ref_id'],
                    'customer_no' => $req['customer_no'],
                    'buyer_sku_code' => 'ml5',
                    'message' => 'Transaksi Sukses',
                    'status' => 'Sukses',
                    'rc' => '00',
                    'sn' => 'SN-FALLBACK-OK',
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->getJson('/orders/' . $order->order_number . '/status?force=1')
            ->assertOk()
            ->assertJson([
                'status' => Order::STATUS_COMPLETED,
                'payment_status' => Order::PAYMENT_STATUS_PAID,
                'digiflazz_sn' => 'SN-FALLBACK-OK',
                'gateway_warning' => null,
            ]);
    }
}
