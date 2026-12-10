<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GameCatalogSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_catalog_marks_and_sorts_regular_currency_and_pass_products_across_games(): void
    {
        $moba = Category::create(['name' => 'MOBA', 'slug' => 'moba', 'icon' => 'gamepad']);
        $rpg = Category::create(['name' => 'RPG', 'slug' => 'rpg', 'icon' => 'sword']);

        $ml = Game::create([
            'name' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'category_id' => $moba->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Product::create([
            'game_id' => $ml->id,
            'name' => 'MOBILE LEGENDS Weekly Diamond Pass',
            'slug' => 'ml-wdp',
            'price' => 33000,
            'package_type' => 'pass',
            'game_currency_amount' => '1',
            'is_active' => true,
            'stock' => -1,
        ]);

        Product::create([
            'game_id' => $ml->id,
            'name' => 'MOBILE LEGENDS Weekly Elite Bundle',
            'slug' => 'ml-weekly-elite',
            'price' => 17500,
            'package_type' => 'pass',
            'game_currency_amount' => '1',
            'is_active' => true,
            'stock' => -1,
        ]);

        Product::create([
            'game_id' => $ml->id,
            'name' => 'MOBILE LEGENDS 55 Diamond',
            'slug' => 'ml-55',
            'price' => 18500,
            'package_type' => 'diamonds',
            'game_currency_amount' => '55',
            'is_active' => true,
            'stock' => -1,
        ]);

        Product::create([
            'game_id' => $ml->id,
            'name' => 'MOBILE LEGENDS 14 Diamond',
            'slug' => 'ml-14',
            'price' => 5500,
            'package_type' => 'diamonds',
            'game_currency_amount' => '14',
            'is_active' => true,
            'stock' => -1,
        ]);

        $this->get('/games/mobile-legends')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('games/show')
                ->has('products', 4)
                ->where('products.0.slug', 'ml-14')
                ->where('products.0.is_pass', false)
                ->where('products.1.slug', 'ml-55')
                ->where('products.1.is_pass', false)
                ->where('products.2.slug', 'ml-weekly-elite')
                ->where('products.2.is_pass', true)
                ->where('products.3.slug', 'ml-wdp')
                ->where('products.3.is_pass', true)
            );

        // Non-ML game (Genshin Impact): Genesis Crystal vs Blessing of the Welkin Moon
        $genshin = Game::create([
            'name' => 'Genshin Impact',
            'slug' => 'genshin-impact',
            'category_id' => $rpg->id,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        Product::create([
            'game_id' => $genshin->id,
            'name' => 'Blessing of the Welkin Moon',
            'slug' => 'welkin-moon',
            'price' => 62000,
            'package_type' => 'genesis_crystal', // even if package_type wasn't set to 'pass', name classifies it as pass
            'game_currency_amount' => '1',
            'is_active' => true,
            'stock' => -1,
        ]);

        Product::create([
            'game_id' => $genshin->id,
            'name' => '60 Genesis Crystal',
            'slug' => '60-gc',
            'price' => 12000,
            'package_type' => 'genesis_crystal',
            'game_currency_amount' => '60',
            'is_active' => true,
            'stock' => -1,
        ]);

        $this->get('/games/genshin-impact')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('games/show')
                ->has('products', 2)
                ->where('products.0.slug', '60-gc')
                ->where('products.0.is_pass', false)
                ->where('products.1.slug', 'welkin-moon')
                ->where('products.1.is_pass', true)
            );

        // API detail endpoint separates regular_products and pass_products
        $this->getJson('/api/v1/games/mobile-legends')
            ->assertOk()
            ->assertJsonCount(2, 'data.regular_products')
            ->assertJsonCount(2, 'data.pass_products');
    }

    public function test_digiflazz_sync_keeps_bundle_with_diamond_text_as_pass_package(): void
    {
        config([
            'services.digiflazz.username' => 'testuser',
            'services.digiflazz.api_key' => 'dev-secret-key',
            'services.digiflazz.base_url' => 'https://api.digiflazz.com/v1',
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/price-list' => Http::response([
                'data' => [
                    [
                        'product_name' => 'Weekly Elite Bundle (55 Diamond)',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'buyer_sku_code' => 'MLWEB55',
                        'price' => 15000,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'stock' => 0,
                    ],
                    [
                        'product_name' => '2x Weekly Diamond Pass',
                        'category' => 'Games',
                        'brand' => 'MOBILE LEGENDS',
                        'buyer_sku_code' => 'MLWDP2',
                        'price' => 52000,
                        'buyer_product_status' => true,
                        'seller_product_status' => true,
                        'unlimited_stock' => true,
                        'stock' => 0,
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('digiflazz:sync-ml --margin=10')->assertSuccessful();

        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'MLWEB55',
            'package_type' => 'pass',
            'game_currency_amount' => '1',
        ]);

        $this->assertDatabaseHas('products', [
            'buyer_sku_code' => 'MLWDP2',
            'package_type' => 'pass',
            'game_currency_amount' => '2',
        ]);
    }
}
