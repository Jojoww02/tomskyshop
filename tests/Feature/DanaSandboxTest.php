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
use Tests\TestCase;

class DanaSandboxTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PRIVATE_KEY = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIIEvwIBADANBgkqhkiG9w0BAQEFAASCBKkwggSlAgEAAoIBAQDA7yhL5yOiNPky
8LALIFFXCykWuzIWS/bHxAXOCfs+gAMMSxIslARew1rNKG3Qvg8TTlp58phJoAO4
urAtB4YzYgWnGPeG2tqg2ZAq7RRCgnrSllZHYtsUE0yvWuRJaxyg4g92nuTrWvOA
QHYTq+5Zglm53Nxl/UHBX+NEBugp+cHUeHVdgxOIPZqdPnNdoV5Q4AIadb2xqejl
WhKesD3GEmrKyEaDzhgqfiMY8jDlzt1BaTIuvSPth5Hylt1wh3HuPzdD7+VlNN5p
iKMbNMy8wnKZdr13lz8urFOA0C5ajZS+NshVqF6Llsy9KA01PMHjMCX481PtTQKV
VU1tEb2lAgMBAAECggEAD6v9lnjOjLEH4wrpCeZUpSDrdAS9s1D1WVHDdPKbnX6R
gNCiR8u4NShiOlMD5JZjrBpLwCckFqrwUnObtvSrAoZ+Vg3xoVsqsjEqBEqgwCxQ
JMYAeSj/CbjtnDriW1Jfj3P9dJHAn5uSNwNFdCCdqliryCy4HHK/giEzWUXEWxBh
9t5hZxUqmFruE2TejmX+zW0Y3PnxNGjJjygb5Qw3kCAk3RdbuKp1VrmdFPPNrmMm
ct+UTMETsp1CscAzDnJQ6gE4rxXMt+Sm2y0UKT86y3saywu6k0etZW74BJdHO+e0
FpsAgwdV7Z5mbtiQC7R4kldMETX/JmTGUUUgglwpgQKBgQDp1VRbj1lmlBiw5d+V
WCq8VxIQatZGXqklPyfLwEGi7cx5D1taed6pWy0nDnxi0FXGiSeQ3fm4r8onY0DY
isEnRheqaz9317qMd3Z4LhU/4IZdSlBQIhuqGhLTXdAC9N6JakR/VF84XY3gFdRt
HHRPH6dgxUC0F6woLRG7afGNZQKBgQDTOUmlHrU+kKvs2buJWS7sQKTWofN34mdc
6RRjIzGG5UVwmk5GRqmhxmXvuhwKhawFxHIMDmgsSK6dOIRcoNh50P/R4xO9kBra
JBYYQI/0mfktwUmZHkPKgGu/Gx+5XsMS0JyoXQWuzUnp7L4ryBC8fiYMeA1+nElG
Bw4tsyuLQQKBgQCCZ8OM8Gv2Rh9jAD/ppOrocFKVr09inUYNjKQgAE9aku3Wkdbr
pU2k+0E6J9z8qp07hJ/5LaIn+nlt7+9pFDDWO0PVecxChJ/32GPMcD7PieLFQj16
AxuUiMf48ref/nng/s/GhwI3iA0obGQ0mYrP2aJZ2IfWJ+GN4lyiPVpF9QKBgQDE
N7a7RoCWY2zjNQ0rNYcKf67hmEcFenQM8pU2102+A6RzS1UloaUZnKW7gkdkWvMH
1Ishugx5/vb/JK6JIf6Xg1jy0KDY+1KGjPldhDR2xMafA6zsKhpNtujg+kCJQoez
Jcox+WA7F4fvYDb1kwBBKmsMMEZQ9Lx46jr4pzXvQQKBgQCHiKlclHi9uLygDdrT
NiDE59cC96gxElKrukMsxAxn+cqwh0UuT5O/Ko7jBuz5rdpAomtSkfc37GSWKNQ/
G73uEcHzU5F2K6W9XKvn0xHjeVsPx1acsBFhzjbrj/ejm/pzaoqznCfNJcWpCsP4
GTJ6okiO7YHYG9gQDEfJJ3lhvg==
-----END PRIVATE KEY-----
PEM;

    private const TEST_PUBLIC_KEY = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAwO8oS+cjojT5MvCwCyBR
VwspFrsyFkv2x8QFzgn7PoADDEsSLJQEXsNazSht0L4PE05aefKYSaADuLqwLQeG
M2IFpxj3htraoNmQKu0UQoJ60pZWR2LbFBNMr1rkSWscoOIPdp7k61rzgEB2E6vu
WYJZudzcZf1BwV/jRAboKfnB1Hh1XYMTiD2anT5zXaFeUOACGnW9sano5VoSnrA9
xhJqyshGg84YKn4jGPIw5c7dQWkyLr0j7YeR8pbdcIdx7j83Q+/lZTTeaYijGzTM
vMJymXa9d5c/LqxTgNAuWo2UvjbIVahei5bMvSgNNTzB4zAl+PNT7U0ClVVNbRG9
pQIDAQAB
-----END PUBLIC KEY-----
PEM;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.payment_gateway.driver' => 'dana',
            'services.dana.base_url' => 'https://api.sandbox.dana.id',
            'services.dana.public_base_url' => 'https://merchant-test.ngrok-free.app',
            'services.dana.partner_id' => '202612050001',
            'services.dana.merchant_id' => '2166200001',
            'services.dana.channel_id' => '95221',
            'services.dana.private_key' => self::TEST_PRIVATE_KEY,
            'services.dana.public_key' => self::TEST_PUBLIC_KEY,
            'services.digiflazz.username' => 'testuser',
            'services.digiflazz.api_key' => 'dev-secret-key',
            'services.digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'services.digiflazz.testing' => true,
        ]);
    }

    private function signSnapWebhook(string $path, string $minifiedBody, string $timestamp): string
    {
        $bodyHash = strtolower(hash('sha256', $minifiedBody));
        $stringToSign = "POST:{$path}:{$bodyHash}:{$timestamp}";
        $pkey = openssl_pkey_get_private(self::TEST_PRIVATE_KEY);
        $sig = '';
        openssl_sign($stringToSign, $sig, $pkey, OPENSSL_ALGO_SHA256);

        return base64_encode($sig);
    }

    public function test_dana_create_order_finish_notify_and_auto_digiflazz_fulfillment(): void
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
            'name' => 'MOBILE LEGENDS 5 Diamond',
            'slug' => 'ml-5-diamond',
            'buyer_sku_code' => 'ml5',
            'price' => 2000,
            'digiflazz_base_price' => 1605,
            'package_type' => 'diamonds',
            'game_currency_amount' => '5',
            'is_active' => true,
            'stock' => -1,
        ]);
        PaymentMethod::create([
            'name' => 'DANA',
            'code' => 'dana',
            'type' => 'ewallet',
            'min_amount' => 1000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Http::fake([
            'https://api.sandbox.dana.id/payment-gateway/v1.0/debit/payment-host-to-host.htm' => function ($request) {
                return Http::response([
                    'responseCode' => '2005400',
                    'responseMessage' => 'Successful',
                    'referenceNo' => '20261205777700001',
                    'partnerReferenceNo' => $request['partnerReferenceNo'],
                    'webRedirectUrl' => 'https://m.sandbox.dana.id/m/portal/cashier/checkout?bizNo=20261205777700001',
                ], 200);
            },
            'https://api.digiflazz.com/v1/transaction' => function ($request) {
                return Http::response([
                    'data' => [
                        'ref_id' => $request['ref_id'],
                        'customer_no' => $request['customer_no'],
                        'buyer_sku_code' => 'ml5',
                        'message' => 'Transaksi Sukses',
                        'status' => 'Sukses',
                        'rc' => '00',
                        'sn' => 'DANA-DF-SN-777',
                    ],
                ], 200);
            },
        ]);

        // 1. User creates order -> DANA Create Order called, Digiflazz NOT called yet!
        $this->actingAs($user)->post('/orders', [
            'product_id' => $product->id,
            'target_user_id' => '30627462 (2044)',
            'quantity' => 1,
            'payment_method' => 'dana',
        ])->assertRedirect();

        $order = Order::with('payment')->firstOrFail();
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame(Order::PAYMENT_STATUS_UNPAID, $order->payment_status);
        $this->assertSame(
            'https://m.sandbox.dana.id/m/portal/cashier/checkout?bizNo=20261205777700001',
            $order->payment->metadata['checkout_url'] ?? null,
        );

        Http::assertSentCount(1); // Only DANA create order sent so far

        // 2. Reject invalid signature on Finish Notify
        $notifyBody = json_encode([
            'originalPartnerReferenceNo' => $order->order_number,
            'originalReferenceNo' => '20261205777700001',
            'latestTransactionStatus' => '00',
            'transactionStatusDesc' => 'SUCCESS',
            'amount' => ['value' => '2000.00', 'currency' => 'IDR'],
        ], JSON_UNESCAPED_SLASHES);
        $timestamp = '2026-12-05T15:05:00+07:00';

        $this->call(
            'POST',
            '/api/v1/dana/finish-notify',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_TIMESTAMP' => $timestamp,
                'HTTP_X_SIGNATURE' => base64_encode('forged-signature'),
            ],
            $notifyBody,
        )->assertStatus(401)->assertJson(['responseCode' => '4015600']);

        // 3. Valid DANA Finish Notify ("00") -> returns 2005600 AND triggers Digiflazz -> completed!
        $validSig = $this->signSnapWebhook('/api/v1/dana/finish-notify', $notifyBody, $timestamp);

        $this->call(
            'POST',
            '/api/v1/dana/finish-notify',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_TIMESTAMP' => $timestamp,
                'HTTP_X_SIGNATURE' => $validSig,
            ],
            $notifyBody,
        )->assertOk()->assertJson([
            'responseCode' => '2005600',
            'responseMessage' => 'Successful',
        ]);

        $order->refresh();
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->payment_status);
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame('DANA-DF-SN-777', $order->digiflazz_sn);
    }

    public function test_dana_disburse_notify_and_apply_token_redirect_endpoints(): void
    {
        // 1. Disburse to Bank Notify returns 2004300
        $disburseBody = json_encode([
            'originalPartnerReferenceNo' => 'DISB-20261205-001',
            'originalReferenceNo' => 'DANA-DISB-999',
            'latestTransactionStatus' => '00',
        ], JSON_UNESCAPED_SLASHES);
        $ts = '2026-12-05T15:06:00+07:00';
        $sig = $this->signSnapWebhook('/api/v1/dana/disburse-notify', $disburseBody, $ts);

        $this->call(
            'POST',
            '/api/v1/dana/disburse-notify',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_TIMESTAMP' => $ts,
                'HTTP_X_SIGNATURE' => $sig,
            ],
            $disburseBody,
        )->assertOk()->assertJson([
            'responseCode' => '2004300',
            'responseMessage' => 'Successful',
        ]);

        // 2. Finish Redirect exchanges authCode via Apply Token API (/v1.0/access-token/b2b2c.htm)
        Http::fake([
            'https://api.sandbox.dana.id/v1.0/access-token/b2b2c.htm' => function ($request) {
                $pub = openssl_pkey_get_public(self::TEST_PUBLIC_KEY);
                $expectedStr = '202612050001|' . $request->header('X-TIMESTAMP')[0];
                $verified = openssl_verify(
                    $expectedStr,
                    base64_decode($request->header('X-SIGNATURE')[0]),
                    $pub,
                    OPENSSL_ALGO_SHA256,
                );
                $this->assertSame(1, $verified);
                $this->assertSame('AUTHORIZATION_CODE', $request['grantType']);
                $this->assertSame('AUTH-CODE-XYZ', $request['authCode']);

                return Http::response([
                    'responseCode' => '2007400',
                    'responseMessage' => 'Successful',
                    'accessToken' => 'DANA-USER-ACCESS-TOKEN-123',
                ], 200);
            },
        ]);

        $this->get('/dana/finish-redirect?authCode=AUTH-CODE-XYZ&order=ORD-20261205-501245')
            ->assertRedirect('/orders/ORD-20261205-501245');

        Http::assertSentCount(1);
    }
}
