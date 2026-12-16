<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DigiflazzCatalogIntegrationTest extends TestCase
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
            'services.digiflazz.ml_check_sku' => '',
            'services.digiflazz.auto_sync_seconds' => 0,
            'services.fonnte.token' => '',
        ]);
    }

    public function test_sync_catalog_integrates_all_digiflazz_games_and_vouchers_and_deactivates_unlisted_services(): void
    {
        $fps = Category::create(['name' => 'FPS', 'slug' => 'fps', 'icon' => 'target']);
        $unlistedValorant = Game::create([
            'name' => 'Valorant',
            'slug' => 'valorant',
            'category_id' => $fps->id,
            'is_active' => true,
            'sort_order' => 5,
        ]);
        $unlistedProduct = Product::create([
            'game_id' => $unlistedValorant->id,
            'name' => '125 VP',
            'slug' => '125-vp',
            'price' => 15000,
            'package_type' => 'vp',
            'game_currency_amount' => '125',
            'is_active' => true,
            'stock' => -1,
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/price-list' => Http::response([
                'data' => [
                    [
                        'product_name' => 'Mobile Legends Cek Username',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'buyer_sku_code' => 'pre36081644',
                        'price' => 10,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                    ],
                    [
                        'product_name' => 'MOBILE LEGENDS 12 Diamond',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'type' => 'Umum',
                        'buyer_sku_code' => 'ml12',
                        'price' => 3786,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'desc' => 'no pelanggan = gabungan antara user_id dan zone_id',
                    ],
                    [
                        'product_name' => 'Free Fire Cek Username',
                        'category' => 'Games',
                        'brand' => 'FREE FIRE',
                        'buyer_sku_code' => 'ffcekl',
                        'price' => 10,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                    ],
                    [
                        'product_name' => 'Free Fire 50 Diamond',
                        'category' => 'Games',
                        'brand' => 'FREE FIRE',
                        'type' => 'Umum',
                        'buyer_sku_code' => 'ff50',
                        'price' => 4840,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                    ],
                    [
                        'product_name' => 'Genshin Impact 300+30 Genesis Crystals',
                        'category' => 'Games',
                        'brand' => 'Genshin Impact',
                        'type' => 'Umum',
                        'buyer_sku_code' => 'genshi',
                        'price' => 56910,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'desc' => 'Format no tujuan [UID]|[Server]',
                    ],
                    [
                        'product_name' => 'Monster Hunter Outlanders 60 Crimson Crest Coin',
                        'category' => 'Games',
                        'brand' => 'Monster Hunter Outlanders',
                        'type' => 'Umum',
                        'buyer_sku_code' => 'pre36945924',
                        'price' => 13281,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                    ],
                    [
                        'product_name' => 'Call of Duty Mobile Cek Username',
                        'category' => 'Games',
                        'brand' => 'Call of Duty MOBILE',
                        'buyer_sku_code' => 'codmcek',
                        'price' => 10,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                    ],
                    [
                        'product_name' => 'Call of Duty Mobile 26 CP',
                        'category' => 'Games',
                        'brand' => 'Call of Duty MOBILE',
                        'type' => 'Umum',
                        'buyer_sku_code' => 'codmcp1',
                        'price' => 4300,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                    ],
                    [
                        'product_name' => 'Voucher Telkomsel 2.5 GB 5 Hari (Jawa Barat)',
                        'category' => 'Voucher',
                        'brand' => 'TELKOMSEL',
                        'type' => 'Jawa Barat',
                        'buyer_sku_code' => 'vs2g5d',
                        'price' => 15485,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                    ],
                    [
                        'product_name' => 'Aktivasi Voucher XL Xtra Combo Flex S 28 Hari',
                        'category' => 'Aktivasi Voucher',
                        'brand' => 'XL',
                        'type' => 'Xtra Combo Flex',
                        'buyer_sku_code' => 'vflexs',
                        'price' => 33289,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                    ],
                    [
                        'product_name' => 'K-Vision & GOL Paket CLING (CL01) 30 Hari',
                        'category' => 'TV',
                        'brand' => 'K-VISION dan GOL',
                        'type' => 'Cling',
                        'buyer_sku_code' => 'kvision30d',
                        'price' => 18930,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                    ],
                    // Non-catalog category (Pulsa/PLN) must NOT be imported into game/voucher catalog
                    [
                        'product_name' => 'PLN 20.000',
                        'category' => 'PLN',
                        'brand' => 'PLN',
                        'type' => 'Umum',
                        'buyer_sku_code' => 'pln20',
                        'price' => 21735,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('digiflazz:sync-catalog --margin=10')->assertSuccessful();

        // Unlisted game (Valorant) & its product are deactivated to match Digiflazz
        $this->assertFalse($unlistedValorant->fresh()->is_active);
        $this->assertFalse($unlistedProduct->fresh()->is_active);

        // Non-catalog PLN item is ignored
        $this->assertDatabaseMissing('products', ['buyer_sku_code' => 'pln20']);

        // Check SKUs are automatically saved on their respective games and excluded from products
        $this->assertDatabaseHas('games', ['slug' => 'mobile-legends', 'check_sku_code' => 'pre36081644', 'is_active' => true]);
        $this->assertDatabaseHas('games', ['slug' => 'free-fire', 'check_sku_code' => 'ffcekl', 'is_active' => true]);
        $this->assertDatabaseHas('games', ['slug' => 'cod-mobile', 'check_sku_code' => 'codmcek', 'is_active' => true]);
        $this->assertDatabaseHas('games', ['slug' => 'monster-hunter-outlanders', 'is_active' => true]);
        $this->assertDatabaseMissing('products', ['buyer_sku_code' => 'ffcekl']);
        $this->assertDatabaseMissing('products', ['buyer_sku_code' => 'codmcek']);

        // Voucher, Aktivasi Voucher, and TV Streaming services are created with proper categories & units
        $this->assertDatabaseHas('games', ['slug' => 'voucher-telkomsel', 'is_active' => true]);
        $this->assertDatabaseHas('games', ['slug' => 'aktivasi-voucher-xl', 'is_active' => true]);
        $this->assertDatabaseHas('games', ['slug' => 'k-vision-dan-gol', 'name' => 'K-Vision & GOL', 'is_active' => true]);

        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'genshi',
            'package_type' => 'genesis_crystal',
            'game_currency_amount' => '300',
            'bonus_amount' => '30',
        ]);
        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'pre36945924',
            'package_type' => 'crimson_crest_coin',
            'game_currency_amount' => '60',
        ]);
        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'vs2g5d',
            'package_type' => 'voucher',
            'game_currency_amount' => '2.5 GB',
        ]);
        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'vflexs',
            'package_type' => 'aktivasi_voucher',
            'game_currency_amount' => '28 Hari',
        ]);
        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'kvision30d',
            'package_type' => 'paket_tv',
            'game_currency_amount' => '30 Hari',
        ]);

        // Home page delivers both catalog_group = 'game' and catalog_group = 'voucher'
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->has('games', 8)
                ->where('games', fn ($games) => collect($games)->where('catalog_group', 'game')->count() === 5
                    && collect($games)->where('catalog_group', 'voucher')->count() === 3)
            );

        // API supports filtering by ?group=voucher and ?group=game
        $this->getJson('/api/v1/games?group=voucher')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->getJson('/api/v1/games?group=game')
            ->assertOk()
            ->assertJsonCount(5, 'data');
    }

    public function test_genshin_and_voucher_orders_format_digiflazz_customer_no_accurately(): void
    {
        $user = User::factory()->create();
        PaymentMethod::create([
            'name' => 'GoPay',
            'code' => 'gopay',
            'type' => 'ewallet',
            'min_amount' => 1000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $rpg = Category::create(['name' => 'RPG', 'slug' => 'rpg', 'icon' => 'sword']);
        $genshin = Game::create([
            'name' => 'Genshin Impact',
            'slug' => 'genshin-impact',
            'category_id' => $rpg->id,
            'is_active' => true,
            'sort_order' => 3,
        ]);
        $genshinProduct = Product::create([
            'game_id' => $genshin->id,
            'name' => 'Genshin Impact 60 Genesis Crystals',
            'slug' => 'gensi-60',
            'buyer_sku_code' => 'gensi',
            'price' => 12000,
            'digiflazz_base_price' => 10733,
            'package_type' => 'genesis_crystal',
            'game_currency_amount' => '60',
            'is_active' => true,
            'stock' => -1,
        ]);

        $voucherCat = Category::create(['name' => 'Voucher', 'slug' => 'voucher', 'icon' => 'ticket']);
        $voucherService = Game::create([
            'name' => 'Voucher Telkomsel',
            'slug' => 'voucher-telkomsel',
            'category_id' => $voucherCat->id,
            'is_active' => true,
            'sort_order' => 50,
        ]);
        $voucherProduct = Product::create([
            'game_id' => $voucherService->id,
            'name' => 'Voucher Telkomsel 2.5 GB 5 Hari',
            'slug' => 'vs2g5d',
            'buyer_sku_code' => 'vs2g5d',
            'price' => 17500,
            'digiflazz_base_price' => 15485,
            'package_type' => 'voucher',
            'game_currency_amount' => '2.5 GB',
            'is_active' => true,
            'stock' => -1,
        ]);

        // Detail page exposes target_input_mode for Genshin & Voucher
        $this->get('/games/genshin-impact')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('game.target_input_mode', 'genshin')
                ->where('game.catalog_group', 'game')
            );

        $this->get('/games/voucher-telkomsel')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('game.target_input_mode', 'voucher')
                ->where('game.catalog_group', 'voucher')
            );

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => fn ($req) => Http::response([
                'data' => [
                    'ref_id' => $req['ref_id'],
                    'customer_no' => $req['customer_no'],
                    'buyer_sku_code' => $req['buyer_sku_code'],
                    'status' => 'Sukses',
                    'rc' => '00',
                    'sn' => $req['buyer_sku_code'] === 'vs2g5d' ? '9988-7766-5544-3322' : 'GENSHIN-OK-01',
                    'message' => 'Transaksi Sukses',
                ],
            ], 200),
        ]);

        config(['services.payment_gateway.simulator_enabled' => true]);

        // 1. Genshin order with UID|Server
        $this->actingAs($user)->post('/orders', [
            'product_id' => $genshinProduct->id,
            'target_user_id' => '812345678|os_euro',
            'quantity' => 1,
            'payment_method' => 'gopay',
        ])->assertRedirect();

        $genshinOrder = Order::latest('id')->firstOrFail();
        $this->actingAs($user)->post("/orders/{$genshinOrder->order_number}/simulate-payment", [
            'status' => 'success',
        ])->assertRedirect();

        Http::assertSent(fn ($req) => $req['buyer_sku_code'] === 'gensi' && $req['customer_no'] === '812345678|os_euro');

        // 2. Voucher order normalizes +628... phone number to 08...
        $this->actingAs($user)->post('/orders', [
            'product_id' => $voucherProduct->id,
            'target_user_id' => '+62 812-8429-0477',
            'quantity' => 1,
            'payment_method' => 'gopay',
        ])->assertRedirect();

        $voucherOrder = Order::latest('id')->firstOrFail();
        $this->actingAs($user)->post("/orders/{$voucherOrder->order_number}/simulate-payment", [
            'status' => 'success',
        ])->assertRedirect();

        Http::assertSent(fn ($req) => $req['buyer_sku_code'] === 'vs2g5d' && $req['customer_no'] === '081284290477');
        $this->assertSame('9988-7766-5544-3322', $voucherOrder->fresh()->digiflazz_sn);
    }
}
