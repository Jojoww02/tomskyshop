<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Buyer;
use App\Models\Category;
use App\Models\Deposit;
use App\Models\DigiflazzDeposit;
use App\Models\Game;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Models\VerifiedGameAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WalletFlowsAndFonnteTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $customer;
    protected Buyer $buyer;
    protected Game $game;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.digiflazz.username' => 'tomskyuser',
            'services.digiflazz.api_key' => 'tomsky-api-key',
            'services.digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'services.digiflazz.testing' => true,
            'services.digiflazz.webhook_secret' => 'df-webhook-secret',
            'services.digiflazz.webhook_ips' => '',
            'services.payment_gateway.webhook_secret' => 'pg-webhook-secret',
            'services.fonnte.token' => '',
            'services.turnstile.secret_key' => '',
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Admin Tomsky',
            'email' => 'admin@tomskyshop.test',
            'role' => 'admin',
        ]);

        $this->customer = User::factory()->create([
            'name' => 'Gamer Satu',
            'email' => 'gamer@tomskyshop.test',
            'phone' => '081234567890',
            'role' => 'user',
        ]);

        $this->buyer = Buyer::resolveForUser($this->customer);

        $category = Category::create(['name' => 'MOBA', 'slug' => 'moba', 'icon' => 'gamepad']);
        $this->game = Game::create([
            'name' => 'Honor of Kings',
            'slug' => 'honor-of-kings',
            'category_id' => $category->id,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->product = Product::create([
            'game_id' => $this->game->id,
            'name' => '80 Tokens',
            'slug' => '80-tokens',
            'buyer_sku_code' => 'HOK80',
            'price' => 25000,
            'package_type' => 'tokens',
            'game_currency_amount' => '80',
            'is_active' => true,
            'stock' => 10,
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

    public function test_flow_a_manual_deposit_admin_approval_is_atomic_and_blocks_double_credit(): void
    {
        Http::fake([
            'https://api.digiflazz.com/v1/cek-saldo' => Http::response([
                'data' => ['deposit' => 1500000],
            ], 200),
        ]);

        $this->actingAs($this->customer)
            ->post('/wallet/deposits', [
                'amount' => 50000,
                'payment_method' => 'BCA',
                'sender_name' => 'Gamer Satu',
                'proof_url' => 'https://example.com/bukti-bca.jpg',
            ])
            ->assertRedirect('/wallet');

        $deposit = Deposit::firstOrFail();
        $this->assertSame(Deposit::STATUS_PENDING, $deposit->status);
        $this->assertSame(50000, $deposit->amount);
        $this->assertGreaterThan(50000, $deposit->final_amount);

        // First approval credits exact integer final_amount + snapshots Digiflazz saldo
        $this->actingAs($this->admin)
            ->post("/admin/wallet/deposits/{$deposit->id}/approve", [
                'admin_notes' => 'Mutasi BCA cocok',
            ])
            ->assertRedirect('/admin/wallet');

        $deposit->refresh();
        $this->buyer->refresh();

        $this->assertSame(Deposit::STATUS_APPROVED, $deposit->status);
        $this->assertSame(1500000, $deposit->digiflazz_saldo_snapshot);
        $this->assertSame($deposit->final_amount, $this->buyer->balance);

        // Second approval attempt MUST fail and MUST NOT double-credit balance
        $this->actingAs($this->admin)
            ->post("/admin/wallet/deposits/{$deposit->id}/approve")
            ->assertSessionHasErrors('deposit');

        $this->buyer->refresh();
        $this->assertSame($deposit->final_amount, $this->buyer->balance);
        $this->assertSame(1, Transaction::where('type', Transaction::TYPE_DEPOSIT)->count());
        $this->assertTrue(AuditLog::where('action', 'DEPOSIT_APPROVED')->where('target_id', $deposit->id)->exists());
    }

    public function test_flow_a_admin_requests_digiflazz_deposit_ticket_per_official_spec(): void
    {
        Http::fake([
            'https://api.digiflazz.com/v1/deposit' => function (HttpClientRequest $request) {
                $body = $request->data();
                $expectedSign = md5('tomskyuser' . 'tomsky-api-key' . 'deposit');

                $this->assertSame('tomskyuser', $body['username']);
                $this->assertSame(500000, $body['amount']);
                $this->assertSame('BCA', $body['Bank']);
                $this->assertSame('PT TOMSKY DIGITAL', $body['owner_name']);
                $this->assertSame($expectedSign, $body['sign']);

                return Http::response([
                    'data' => [
                        'rc' => '00',
                        'amount' => 500237,
                        'notes' => 'DEPO-DF-9988',
                    ],
                ], 200);
            },
        ]);

        $this->actingAs($this->admin)
            ->post('/admin/wallet/digiflazz/deposit', [
                'amount' => 500000,
                'bank' => 'BCA',
                'owner_name' => 'PT TOMSKY DIGITAL',
            ])
            ->assertRedirect('/admin/wallet');

        $ticket = DigiflazzDeposit::firstOrFail();
        $this->assertSame(500000, $ticket->requested_amount);
        $this->assertSame(500237, $ticket->transfer_amount);
        $this->assertSame('DEPO-DF-9988', $ticket->notes);
        $this->assertSame('00', $ticket->rc);
        $this->assertTrue(AuditLog::where('action', 'DIGIFLAZZ_DEPOSIT_REQUESTED')->exists());
    }

    public function test_flow_b_gift_card_redeem_verifies_turnstile_enforces_5x_rate_limit_and_claims_atomically(): void
    {
        config(['services.turnstile.secret_key' => 'turnstile-secret-test']);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => function (HttpClientRequest $request) {
                $token = (string) ($request->data()['response'] ?? '');
                return Http::response(['success' => str_starts_with($token, 'valid-turnstile-token')], 200);
            },
        ]);

        $card = GiftCard::create([
            'code' => 'TOMSKY-GIFT-30000',
            'amount' => 30000,
            'status' => GiftCard::STATUS_ACTIVE,
            'created_by' => $this->admin->id,
        ]);

        // 1. Invalid Turnstile token is rejected without burning gift card
        $this->actingAs($this->customer)
            ->postJson('/wallet/gift-cards/redeem', [
                'code' => 'TOMSKY-GIFT-30000',
                'cf_turnstile_response' => 'bad-token',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cf_turnstile_response');

        // 2. Valid claim credits balance atomically
        $this->actingAs($this->customer)
            ->post('/wallet/gift-cards/redeem', [
                'code' => 'tomsky-gift-30000',
                'cf_turnstile_response' => 'valid-turnstile-token',
            ])
            ->assertRedirect('/wallet');

        $this->buyer->refresh();
        $card->refresh();
        $this->assertSame(30000, $this->buyer->balance);
        $this->assertSame(GiftCard::STATUS_REDEEMED, $card->status);
        $this->assertSame($this->buyer->id, $card->redeemed_by_buyer_id);

        // 3. Re-claiming the same code fails, and 5 failed attempts trigger HTTP 429 lockout
        for ($i = 1; $i <= 4; $i++) {
            $this->actingAs($this->customer)
                ->postJson('/wallet/gift-cards/redeem', [
                    'code' => "WRONG-CODE-{$i}",
                    'cf_turnstile_response' => "valid-turnstile-token-{$i}",
                ])
                ->assertStatus(422);
        }

        // 5th failed attempt locks out with 429
        $this->actingAs($this->customer)
            ->postJson('/wallet/gift-cards/redeem', [
                'code' => 'WRONG-CODE-5',
                'cf_turnstile_response' => 'valid-turnstile-token-5',
            ])
            ->assertStatus(429);

        // Even a newly created active card cannot be redeemed while locked
        GiftCard::create([
            'code' => 'TOMSKY-NEW-10K',
            'amount' => 10000,
            'status' => GiftCard::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->customer)
            ->postJson('/wallet/gift-cards/redeem', [
                'code' => 'TOMSKY-NEW-10K',
                'cf_turnstile_response' => 'valid-turnstile-token-6',
            ])
            ->assertStatus(429);

        $this->assertSame(30000, $this->buyer->fresh()->balance);
    }

    public function test_flow_c_wallet_checkout_ignores_tampered_client_price_and_prevents_negative_balance(): void
    {
        $this->buyer->update(['balance' => 30000]);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => Http::response([
                'data' => [
                    'ref_id' => 'ORD-TEST',
                    'status' => 'Sukses',
                    'rc' => '00',
                    'sn' => 'SN-HOK-12345',
                    'message' => 'Transaksi Berhasil',
                ],
            ], 200),
        ]);

        // Buyer tries Inspect Element tampering: sending price=1 & final_amount=1
        $this->actingAs($this->customer)
            ->post('/orders', [
                'product_id' => $this->product->id,
                'target_user_id' => '99887766',
                'quantity' => 1,
                'payment_method' => 'wallet',
                'price' => 1,
                'final_amount' => 1,
                'total_amount' => 1,
            ])
            ->assertRedirect();

        $this->buyer->refresh();
        // Server deducted real DB price (Rp 25.000), leaving Rp 5.000
        $this->assertSame(5000, $this->buyer->balance);

        $order = Order::firstOrFail();
        $this->assertSame(25000, $order->sell_price_rupiah);
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame(Order::FLOW_SUCCESS, $order->flow_status);

        // Second spam-click attempt with remaining Rp 5.000 MUST fail and balance MUST remain Rp 5.000 (>= 0)
        $this->actingAs($this->customer)
            ->postJson('/orders', [
                'product_id' => $this->product->id,
                'target_user_id' => '99887766',
                'quantity' => 1,
                'payment_method' => 'wallet',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');

        $this->assertSame(5000, $this->buyer->fresh()->balance);
        $this->assertSame(1, Order::count());
    }

    public function test_flow_d_auto_refund_is_idempotent_for_both_wallet_and_qris_orders(): void
    {
        // Case 1: Wallet order fails synchronously at Digiflazz -> auto-refunded once
        $this->buyer->update(['balance' => 40000]);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => Http::Sequence()
                ->push([
                    'data' => [
                        'status' => 'Gagal',
                        'rc' => '54',
                        'message' => 'Tujuan Salah',
                    ],
                ], 200)
                ->push([
                    'data' => [
                        'status' => 'Pending',
                        'rc' => '03',
                        'message' => 'Transaksi Pending',
                    ],
                ], 200),
        ]);

        $this->actingAs($this->customer)
            ->post('/orders', [
                'product_id' => $this->product->id,
                'target_user_id' => '000000',
                'quantity' => 1,
                'payment_method' => 'wallet',
            ])
            ->assertRedirect();

        $walletOrder = Order::latest('id')->firstOrFail();
        $this->assertSame(Order::FLOW_REFUNDED, $walletOrder->flow_status);
        $this->assertSame(40000, $this->buyer->fresh()->balance);

        // Case 2: QRIS / Payment Gateway order paid -> Pending at Digiflazz -> Digiflazz sends 3 duplicate Gagal webhooks!
        $this->actingAs($this->customer)
            ->post('/orders', [
                'product_id' => $this->product->id,
                'target_user_id' => '11223344',
                'quantity' => 1,
                'payment_method' => 'qris',
            ])
            ->assertRedirect();

        $qrisOrder = Order::latest('id')->firstOrFail();
        $pgPayload = json_encode([
            'order_number' => $qrisOrder->order_number,
            'status' => 'paid',
            'payment_reference' => 'QRIS-REF-001',
        ], JSON_THROW_ON_ERROR);
        $pgSig = 'sha256=' . hash_hmac('sha256', $pgPayload, 'pg-webhook-secret');

        $this->call('POST', '/api/v1/payments/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => $pgSig,
        ], $pgPayload)->assertOk();

        $qrisOrder->refresh();
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $qrisOrder->payment_status);
        $this->assertSame(Order::STATUS_PROCESSING, $qrisOrder->status);

        // Send 3 duplicate Digiflazz failure webhooks -> MUST credit Rp 25.000 to Wallet ONLY ONCE!
        $dfPayload = json_encode([
            'data' => [
                'ref_id' => $qrisOrder->order_number,
                'status' => 'Gagal',
                'rc' => '62',
                'message' => ' Gangguan Supplier',
            ],
        ], JSON_THROW_ON_ERROR);
        $dfSig = 'sha1=' . hash_hmac('sha1', $dfPayload, 'df-webhook-secret');

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->call('POST', '/api/v1/digiflazz/webhook', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_DIGIFLAZZ_SIGNATURE' => $dfSig,
            ], $dfPayload)->assertOk();
        }

        $qrisOrder->refresh();
        $this->buyer->refresh();

        $this->assertSame(Order::FLOW_REFUNDED, $qrisOrder->flow_status);
        // Rp 40.000 + Rp 25.000 (refund from QRIS failed order) = Rp 65.000 (not 115.000!)
        $this->assertSame(65000, $this->buyer->balance);
        $this->assertSame(
            1,
            Transaction::where('reference_type', 'order')
                ->where('reference_id', $qrisOrder->id)
                ->where('type', Transaction::TYPE_ORDER_REFUND)
                ->count(),
        );
    }

    public function test_flow_e_admin_balance_adjustment_requires_reason_and_writes_audit_logs(): void
    {
        $this->buyer->update(['balance' => 20000]);

        // Credit Rp 15.000
        $this->actingAs($this->admin)
            ->post("/admin/wallet/buyers/{$this->buyer->id}/adjust", [
                'direction' => 'CREDIT',
                'amount' => 15000,
                'reason' => 'Kompensasi keterlambatan event',
            ])
            ->assertRedirect('/admin/wallet');

        $this->assertSame(35000, $this->buyer->fresh()->balance);

        // Debit exceeding balance is blocked
        $this->actingAs($this->admin)
            ->postJson("/admin/wallet/buyers/{$this->buyer->id}/adjust", [
                'direction' => 'DEBIT',
                'amount' => 50000,
                'reason' => 'Koreksi kelebihan saldo',
            ])
            ->assertStatus(422);

        $this->assertSame(35000, $this->buyer->fresh()->balance);

        // Valid debit Rp 10.000
        $this->actingAs($this->admin)
            ->post("/admin/wallet/buyers/{$this->buyer->id}/adjust", [
                'direction' => 'DEBIT',
                'amount' => 10000,
                'reason' => 'Koreksi nominal transfer manual',
            ])
            ->assertRedirect('/admin/wallet');

        $this->assertSame(25000, $this->buyer->fresh()->balance);
        $this->assertSame(
            2,
            AuditLog::where('action', 'ADMIN_BALANCE_ADJUSTMENT')
                ->where('buyer_id', $this->buyer->id)
                ->count(),
        );
    }

    public function test_flow_f_google_sso_login_creates_or_links_user_and_buyer_safely(): void
    {
        config([
            'services.google.client_id' => 'google-client-id.apps.googleusercontent.com',
            'services.google.client_secret' => 'google-client-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-oauth-access-token',
                'token_type' => 'Bearer',
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-uid-998877',
                'email' => 'ssoplayer@gmail.com',
                'email_verified' => true,
                'name' => 'SSO Player',
                'picture' => 'https://lh3.googleusercontent.com/a/avatar.png',
            ], 200),
        ]);

        $redirectResponse = $this->get('/auth/google/redirect');
        $redirectResponse->assertRedirect();
        $state = session('google_oauth_state');
        $this->assertNotEmpty($state);

        $callbackResponse = $this->get('/auth/google/callback?code=test-auth-code&state=' . urlencode((string) $state));
        $callbackResponse->assertRedirect('/');

        $this->assertAuthenticated();
        $ssoUser = User::where('email', 'ssoplayer@gmail.com')->firstOrFail();
        $ssoBuyer = Buyer::where('email', 'ssoplayer@gmail.com')->firstOrFail();

        $this->assertSame('google-uid-998877', $ssoUser->google_id);
        $this->assertSame($ssoUser->id, $ssoBuyer->user_id);
        $this->assertSame(0, $ssoBuyer->balance);
        $this->assertTrue(AuditLog::where('action', 'GOOGLE_SSO_LOGIN')->where('buyer_id', $ssoBuyer->id)->exists());
    }

    public function test_fonnte_whatsapp_notifications_fire_at_all_3_order_lifecycle_points(): void
    {
        config(['services.fonnte.token' => 'fonnte-live-token-123']);

        $sentMessages = [];

        Http::fake([
            'https://api.fonnte.com/send' => function (HttpClientRequest $request) use (&$sentMessages) {
                $this->assertSame('fonnte-live-token-123', $request->header('Authorization')[0] ?? '');
                $sentMessages[] = $request->data();
                return Http::response(['status' => true, 'detail' => 'success!'], 200);
            },
            'https://api.digiflazz.com/v1/transaction' => Http::response([
                'data' => [
                    'status' => 'Pending',
                    'rc' => '03',
                    'message' => 'Pending',
                ],
            ], 200),
        ]);

        // 1. Point 1: Order created (081234567890 -> 6281234567890)
        $this->actingAs($this->customer)
            ->post('/orders', [
                'product_id' => $this->product->id,
                'target_user_id' => '123456 (1234)',
                'quantity' => 1,
                'payment_method' => 'qris',
                'buyer_phone' => '0812-3456-7890',
            ])
            ->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertCount(1, $sentMessages);
        $this->assertSame('6281234567890', $sentMessages[0]['target']);
        $this->assertStringContainsString('Halo kak, order kamu sudah dibuat.', $sentMessages[0]['message']);
        $this->assertStringContainsString($order->order_number, $sentMessages[0]['message']);

        // 2. Point 2: Payment confirmed via callback
        $pgPayload = json_encode([
            'order_number' => $order->order_number,
            'status' => 'paid',
            'payment_reference' => 'QRIS-PAID-99',
        ], JSON_THROW_ON_ERROR);
        $pgSig = 'sha256=' . hash_hmac('sha256', $pgPayload, 'pg-webhook-secret');

        $this->call('POST', '/api/v1/payments/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => $pgSig,
        ], $pgPayload)->assertOk();

        $this->assertCount(2, $sentMessages);
        $this->assertStringContainsString('Pembayaran diterima.', $sentMessages[1]['message']);

        // 3. Point 3: Digiflazz webhook succeeds (duplicate webhook only sends 1 WA)
        $dfPayload = json_encode([
            'data' => [
                'ref_id' => $order->order_number,
                'status' => 'Sukses',
                'rc' => '00',
                'sn' => 'SN-MLBB-777',
                'message' => 'Sukses',
            ],
        ], JSON_THROW_ON_ERROR);
        $dfSig = 'sha1=' . hash_hmac('sha1', $dfPayload, 'df-webhook-secret');

        $this->call('POST', '/api/v1/digiflazz/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_DIGIFLAZZ_SIGNATURE' => $dfSig,
        ], $dfPayload)->assertOk();

        // Duplicate webhook should NOT send duplicate WA
        $this->call('POST', '/api/v1/digiflazz/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_DIGIFLAZZ_SIGNATURE' => $dfSig,
        ], $dfPayload)->assertOk();

        $this->assertCount(3, $sentMessages);
        $this->assertStringContainsString('Berhasil! 80 Tokens sudah terkirim', $sentMessages[2]['message']);

        // Global helper kirimWA() also works
        $helperRes = kirimWA('089911112222', 'Tes helper global');
        $this->assertTrue($helperRes['ok']);
        $this->assertCount(4, $sentMessages);
        $this->assertSame('6289911112222', $sentMessages[3]['target']);
    }

    public function test_account_check_persists_nickname_in_database_and_only_hits_digiflazz_once_even_after_cache_flush(): void
    {
        $mlGame = Game::create([
            'name' => 'Mobile Legends',
            'slug' => 'mobile-legends',
            'check_sku_code' => 'MLCEK',
            'category_id' => $this->game->category_id,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => Http::response([
                'data' => [
                    'status' => 'Sukses',
                    'rc' => '00',
                    'sn' => 'Nickname : PratomoKing',
                    'message' => 'Sukses',
                ],
            ], 200),
        ]);

        // 1st check hits Digiflazz once and stores nickname in verified_game_accounts DB table
        $this->postJson("/games/{$mlGame->slug}/check-account", [
            'user_id' => '12345678',
            'zone_id' => '2026',
        ])->assertOk()->assertJson([
            'ok' => true,
            'status' => 'verified',
            'nickname' => 'PratomoKing',
            'cached' => false,
        ]);

        $this->assertDatabaseHas('verified_game_accounts', [
            'game_slug' => 'mobile-legends',
            'customer_no' => '123456782026',
            'nickname' => 'PratomoKing',
            'status' => VerifiedGameAccount::STATUS_VERIFIED,
        ]);

        // Flush entire Cache -> subsequent checks MUST read from DB without hitting Digiflazz again!
        Cache::flush();

        $this->postJson("/games/{$mlGame->slug}/check-account", [
            'user_id' => '12345678',
            'zone_id' => '2026',
        ])->assertOk()->assertJson([
            'ok' => true,
            'status' => 'verified',
            'nickname' => 'PratomoKing',
            'cached' => true,
        ]);

        Http::assertSentCount(1);
    }

    public function test_single_use_anti_bot_challenge_blocks_unverified_and_replayed_mass_click_requests(): void
    {
        config([
            'services.turnstile.secret_key' => '',
            'services.turnstile.enforce_local_challenge' => true,
        ]);

        // 1. Register without anti-bot token is blocked
        $this->postJson('/register', [
            'name' => 'Bot User',
            'email' => 'bot@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertStatus(422)->assertJsonValidationErrors('cf_turnstile_response');

        // 2. Request a valid single-use anti-bot challenge
        $challengeRes = $this->getJson('/security/anti-bot-challenge')->assertOk();
        $challengeId = $challengeRes->json('challenge_id');
        $question = $challengeRes->json('question');
        preg_match('/(\d+)\s*\+\s*(\d+)/', (string) $question, $m);
        $answer = ((int) $m[1]) + ((int) $m[2]);
        $oneTimeToken = "local:{$challengeId}:{$answer}";

        // 3. First submission with valid single-use token succeeds
        $this->post('/register', [
            'name' => 'Human Player',
            'email' => 'humanplayer@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'cf_turnstile_response' => $oneTimeToken,
        ])->assertRedirect('/login');

        // 4. Replaying the exact same token (mass-click / bot replay) on Gift Card or Register MUST immediately fail!
        GiftCard::create([
            'code' => 'TOMSKY-SAFE-50K',
            'amount' => 50000,
            'status' => GiftCard::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->customer)
            ->postJson('/wallet/gift-cards/redeem', [
                'code' => 'TOMSKY-SAFE-50K',
                'cf_turnstile_response' => $oneTimeToken,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cf_turnstile_response');
    }
}
