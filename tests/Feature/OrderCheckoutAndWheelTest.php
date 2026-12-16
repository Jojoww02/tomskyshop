<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Game;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Promo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderCheckoutAndWheelTest extends TestCase
{
    use RefreshDatabase;

    public function test_spin_wheel_is_disabled_and_only_admin_panel_promos_work_at_checkout(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);

        $game = Game::create([
            'name' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $product = Product::create([
            'game_id' => $game->id,
            'name' => '86 Diamonds',
            'slug' => '86-diamonds',
            'description' => null,
            'price' => 20000,
            'package_type' => 'diamonds',
            'game_currency_amount' => '86',
            'bonus_amount' => '0',
            'is_featured' => true,
            'is_active' => true,
            'stock' => -1,
        ]);

        PaymentMethod::create([
            'name' => 'Bank BCA',
            'code' => 'bca',
            'type' => 'bank',
            'account_number' => '1234567890',
            'account_name' => 'PT TomSky Shop',
            'min_amount' => 10000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Admin creates an official promo code from Admin Panel
        $this->actingAs($admin, 'web')
            ->post('/admin/promos', [
                'code' => 'HEMAT5',
                'name' => 'Promo Resmi Admin 5%',
                'description' => 'Diskon aman 5%',
                'type' => 'percentage',
                'discount_value' => 5,
                'min_order_amount' => 20000,
                'max_discount' => 3000,
                'usage_limit' => 50,
                'is_active' => true,
            ])
            ->assertRedirect('/admin/promos');

        $this->assertDatabaseHas('promos', [
            'code' => 'HEMAT5',
            'discount_value' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');

        // Game page now serves single-page checkout directly (paymentMethods + promo + ID check in one screen)
        $this->get('/games/mobile-legends')
            ->assertOk()
            ->assertSee('games\\/show')
            ->assertSee('bca');

        // Legacy /checkout route redirects straight to /games/{slug} without a second confirmation page
        $this->get('/checkout?product_id=' . $product->id . '&target_user_id=' . urlencode('12345678 (1234)'))
            ->assertRedirectContains('/games/mobile-legends?product_id=' . $product->id);

        $this->post('/orders', [
            'product_id' => $product->id,
            'target_user_id' => '12345678 (1234)',
            'quantity' => 1,
            'payment_method' => 'bca',
            'discount_code' => 'HEMAT5',
        ])->assertRedirect();

        $order = Order::query()->where('user_id', $user->id)->firstOrFail();

        // Even if a legacy GACHA coupon exists in the coupons table, checkout rejects it (422)
        Coupon::create([
            'user_id' => $user->id,
            'issued_for_order_id' => $order->id,
            'code' => 'GACHA-RUGI15',
            'discount_percent' => 15,
            'is_redeemed' => false,
            'expires_at' => now()->addDays(7),
        ]);

        $this->post('/orders', [
            'product_id' => $product->id,
            'target_user_id' => '12345678 (1234)',
            'quantity' => 1,
            'payment_method' => 'bca',
            'discount_code' => 'GACHA-RUGI15',
        ])->assertStatus(422);
        $this->assertEquals(20000.0, (float) $order->total_amount);
        $this->assertEquals(1000.0, (float) $order->discount_amount);
        $this->assertEquals(19000.0, (float) $order->final_amount);
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame(Order::PAYMENT_STATUS_UNPAID, $order->payment_status);

        // Simulate Payment Gateway callback (explicitly enabled only for this unit test) -> order completed
        config(['services.payment_gateway.simulator_enabled' => true]);
        $this->post('/orders/' . $order->order_number . '/simulate-payment', [
            'status' => 'success',
        ])->assertRedirect('/orders/' . $order->order_number);

        $order->refresh();
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->payment_status);
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);

        // Spin wheel route is completely disabled (404)
        $this->get('/orders/' . $order->order_number . '/wheel')->assertNotFound();
        $this->post('/orders/' . $order->order_number . '/wheel')->assertNotFound();

        $promo = Promo::where('code', 'HEMAT5')->firstOrFail();
        $this->assertSame(1, $promo->used_count);
    }
}
