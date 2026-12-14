<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Buyer;
use App\Models\Category;
use App\Models\Game;
use App\Models\MembershipRequest;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MembershipSystemTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $customer;
    protected Buyer $buyer;
    protected Game $game;
    protected Product $normalMarginProduct;
    protected Product $thinMarginProduct;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.digiflazz.username' => 'tomskyuser',
            'services.digiflazz.api_key' => 'tomsky-api-key',
            'services.digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'services.digiflazz.testing' => true,
            'services.fonnte.token' => '',
            'services.fonnte.admin_phone' => '',
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Admin Tomsky',
            'email' => 'admin-mbr@tomskyshop.test',
            'role' => 'admin',
        ]);

        $this->customer = User::factory()->create([
            'name' => 'Member Buyer',
            'email' => 'member@tomskyshop.test',
            'phone' => '081298765432',
            'role' => 'user',
        ]);

        $this->buyer = Buyer::resolveForUser($this->customer);

        $category = Category::create(['name' => 'MOBA', 'slug' => 'moba', 'icon' => 'gamepad']);
        $this->game = Game::create([
            'name' => 'Valorant',
            'slug' => 'valorant',
            'category_id' => $category->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Produk margin normal: modal Rp 90.000, harga jual reguler Rp 100.000
        $this->normalMarginProduct = Product::create([
            'game_id' => $this->game->id,
            'name' => '1000 VP',
            'slug' => '1000-vp',
            'buyer_sku_code' => 'VAL1000',
            'digiflazz_base_price' => 90000,
            'price' => 100000,
            'package_type' => 'vp',
            'game_currency_amount' => '1000',
            'is_active' => true,
            'stock' => -1,
        ]);

        // Produk margin tipis: modal Rp 99.500, harga jual reguler Rp 100.000 (untuk uji Margin Floor Anti-Rugi)
        $this->thinMarginProduct = Product::create([
            'game_id' => $this->game->id,
            'name' => 'Promo Tipis VP',
            'slug' => 'promo-tipis-vp',
            'buyer_sku_code' => 'VALTHIN',
            'digiflazz_base_price' => 99500,
            'price' => 100000,
            'package_type' => 'vp',
            'game_currency_amount' => '1000',
            'is_active' => true,
            'stock' => -1,
        ]);

        PaymentMethod::firstOrCreate(
            ['code' => 'qris'],
            [
                'name' => 'QRIS Otomatis',
                'type' => 'qris',
                'min_amount' => 1000,
                'max_amount' => 10000000,
                'is_active' => true,
                'sort_order' => 1,
            ],
        );
    }

    public function test_flow_a_admin_can_configure_tiers_disable_payments_and_manually_edit_buyer_tier(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/admin/membership/config', [
                'tiers' => [
                    'tom' => ['name' => 'VIP Silver', 'discountPercent' => 1.5, 'price' => 60000],
                    'tomtom' => ['name' => 'VIP Gold', 'discountPercent' => 2.5, 'price' => 120000],
                    'tomtomtom' => ['name' => 'VIP Mythic', 'discountPercent' => 4, 'price' => 350000],
                ],
                'disabled_payments' => ['BRI'],
            ])
            ->assertOk();

        // Attempt upgrade with disabled payment BRI must be rejected
        $this->actingAs($this->customer)
            ->postJson('/membership/upgrade', [
                'target_tier' => 'tom',
                'payment_method' => 'BRI',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');

        // Manual tier edit by Admin
        $this->actingAs($this->admin)
            ->patchJson("/admin/membership/buyers/{$this->buyer->id}", [
                'membership_tier' => 'tomtom',
                'reason' => 'Reward loyalitas member',
            ])
            ->assertOk();

        $this->assertSame('tomtom', $this->buyer->fresh()->membership_tier);
        $this->assertTrue(AuditLog::where('action', 'MEMBERSHIP_CONFIG_UPDATED')->exists());
        $this->assertTrue(AuditLog::where('action', 'ADMIN_BUYER_TIER_UPDATED')->exists());
    }

    public function test_flow_b_wallet_instant_upgrade_is_atomic_and_ignores_client_amount(): void
    {
        // Insufficient balance (Rp 30.000 < Rp 100.000 Tier TomTom) fails cleanly
        $this->buyer->update(['balance' => 30000]);

        $this->actingAs($this->customer)
            ->postJson('/membership/upgrade', [
                'targetTier' => 'tomtom',
                'paymentMethod' => 'SALDO_BUYER',
                'amount' => 1, // Tampered Inspect Element amount
            ])
            ->assertStatus(422);

        $this->assertSame(30000, $this->buyer->fresh()->balance);
        $this->assertSame('regular', $this->buyer->fresh()->membership_tier);

        // Top up balance to Rp 120.000 -> upgrade to Tier TomTom (Rp 100.000) succeeds atomically
        $this->buyer->update(['balance' => 120000]);

        $this->actingAs($this->customer)
            ->postJson('/membership/upgrade', [
                'targetTier' => 'tomtom',
                'paymentMethod' => 'SALDO_BUYER',
                'amount' => 1, // Server MUST still charge Rp 100.000 from AppConfig
            ])
            ->assertOk();

        $this->buyer->refresh();
        $this->assertSame(20000, $this->buyer->balance);
        $this->assertSame('tomtom', $this->buyer->membership_tier);

        $req = MembershipRequest::firstOrFail();
        $this->assertStringStartsWith('MBR-', $req->id);
        $this->assertSame(MembershipRequest::STATUS_APPROVED, $req->status);
        $this->assertSame(100000, $req->amount);
        $this->assertTrue(AuditLog::where('action', 'MEMBERSHIP_UPGRADED_WALLET')->exists());

        // Attempting downgrade to 'tom' or same tier 'tomtom' is blocked
        $this->buyer->update(['balance' => 200000]);
        $this->actingAs($this->customer)
            ->postJson('/membership/upgrade', [
                'targetTier' => 'tom',
                'paymentMethod' => 'SALDO_BUYER',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('target_tier');
    }

    public function test_flow_b_manual_qris_upgrade_notifies_admin_and_prevents_double_approval(): void
    {
        config([
            'services.fonnte.token' => 'fonnte-mbr-token',
            'services.fonnte.admin_phone' => '081100009999',
        ]);

        $sentWa = [];
        Http::fake([
            'https://api.fonnte.com/send' => function (HttpClientRequest $request) use (&$sentWa) {
                $sentWa[] = $request->data();
                return Http::response(['status' => true], 200);
            },
        ]);

        $res = $this->actingAs($this->customer)
            ->postJson('/membership/upgrade', [
                'target_tier' => 'tomtomtom',
                'payment_method' => 'QRIS',
                'proof_url' => 'https://example.com/qris-mbr.png',
            ])
            ->assertCreated();

        $reqId = $res->json('data.id');
        $this->assertNotEmpty($reqId);
        $this->assertSame('regular', $this->buyer->fresh()->membership_tier);

        // Admin received Fonnte WhatsApp notification
        $this->assertCount(1, $sentWa);
        $this->assertSame('6281100009999', $sentWa[0]['target']);
        $this->assertStringContainsString($reqId, $sentWa[0]['message']);

        // Admin approves request -> buyer becomes tomtomtom + buyer receives congrats WA
        $this->actingAs($this->admin)
            ->postJson("/admin/membership/requests/{$reqId}/action", [
                'action' => 'approve',
                'note' => 'QRIS mutasi masuk',
            ])
            ->assertOk();

        $this->assertSame('tomtomtom', $this->buyer->fresh()->membership_tier);
        $this->assertCount(2, $sentWa);
        $this->assertSame('6281298765432', $sentWa[1]['target']);

        // Second approval attempt is blocked atomically
        $this->actingAs($this->admin)
            ->postJson("/admin/membership/requests/{$reqId}/action", [
                'action' => 'approve',
            ])
            ->assertStatus(422);
    }

    public function test_flow_c_price_table_and_checkout_apply_tier_discount_with_margin_floor_protection(): void
    {
        // 1. Verify /price-table comparison columns + Margin Floor on thinMarginProduct
        $tableRes = $this->getJson('/price-table')->assertOk();
        $items = collect($tableRes->json('items'))->keyBy('slug');
        if ($items->has('')) {
            $items = collect($tableRes->json('items'))->keyBy('sku');
        } else {
            $items = collect($tableRes->json('items'))->keyBy('sku');
        }

        // Normal product (cost 90.000, regular 100.000): -1% = 99.000, -2% = 98.000, -3% = 97.000
        $this->assertSame(100000, $items['VAL1000']['prices']['regular']);
        $this->assertSame(99000, $items['VAL1000']['prices']['tom']);
        $this->assertSame(98000, $items['VAL1000']['prices']['tomtom']);
        $this->assertSame(97000, $items['VAL1000']['prices']['tomtomtom']);

        // Thin margin product (cost 99.500, regular 100.000): Margin Floor clamps at cost + 1 = Rp 99.501!
        $this->assertSame(100000, $items['VALTHIN']['prices']['regular']);
        $this->assertSame(99501, $items['VALTHIN']['prices']['tom']);
        $this->assertSame(99501, $items['VALTHIN']['prices']['tomtom']);
        $this->assertSame(99501, $items['VALTHIN']['prices']['tomtomtom']);

        // 2. Upgrade buyer to tomtomtom (-3%) & checkout normal product + thin margin product via Wallet
        $this->buyer->update([
            'membership_tier' => 'tomtomtom',
            'balance' => 250000,
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => Http::response([
                'data' => [
                    'status' => 'Sukses',
                    'rc' => '00',
                    'sn' => 'SN-VAL-999',
                    'message' => 'Sukses',
                ],
            ], 200),
        ]);

        // Checkout normal product -> charged Rp 97.000 (saved Rp 3.000)
        $this->actingAs($this->customer)
            ->post('/orders', [
                'product_id' => $this->normalMarginProduct->id,
                'target_user_id' => 'RiotPlayer#ASIA',
                'quantity' => 1,
                'payment_method' => 'wallet',
            ])
            ->assertRedirect();

        $order1 = Order::latest('id')->firstOrFail();
        $this->assertSame(97000, $order1->sell_price_rupiah);
        $this->assertSame('tomtomtom', $order1->membership_tier);
        $this->assertSame(3000, $order1->membership_discount_amount);

        // Checkout thin-margin product -> charged Rp 99.501 (never below cost Rp 99.500!)
        $this->actingAs($this->customer)
            ->post('/orders', [
                'product_id' => $this->thinMarginProduct->id,
                'target_user_id' => 'RiotPlayer#ASIA',
                'quantity' => 1,
                'payment_method' => 'wallet',
            ])
            ->assertRedirect();

        $order2 = Order::latest('id')->firstOrFail();
        $this->assertSame(99501, $order2->sell_price_rupiah);
        $this->assertSame(499, $order2->membership_discount_amount);
        $this->assertSame(250000 - 97000 - 99501, $this->buyer->fresh()->balance);
    }

    public function test_profile_update_endpoints_cannot_escalate_membership_tier(): void
    {
        $this->actingAs($this->customer)
            ->patch('/settings/profile', [
                'name' => 'Updated Name',
                'email' => $this->customer->email,
                'membership_tier' => 'tomtomtom',
            ]);

        $this->assertSame('regular', $this->buyer->fresh()->membership_tier);
    }
}
