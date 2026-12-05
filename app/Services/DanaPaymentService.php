<?php

namespace App\Services;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DanaPaymentService
{
    protected string $env;
    protected string $baseUrl;
    protected string $partnerId;
    protected string $merchantId;
    protected string $channelId;
    protected string $origin;
    protected string $publicBaseUrl;
    protected string $privateKeyRaw;
    protected string $publicKeyRaw;
    protected string $createOrderPath;

    public function __construct()
    {
        $this->env = strtolower(trim((string) config('services.dana.env', 'sandbox')));
        $this->baseUrl = rtrim(trim((string) config('services.dana.base_url', 'https://api.sandbox.dana.id')), '/');
        $this->partnerId = trim((string) config('services.dana.partner_id', ''));
        $this->merchantId = trim((string) config('services.dana.merchant_id', ''));
        $this->channelId = trim((string) config('services.dana.channel_id', '95221'));
        $this->origin = rtrim(trim((string) config('services.dana.origin', config('app.url'))), '/');
        $this->publicBaseUrl = rtrim(trim((string) config('services.dana.public_base_url', config('app.url'))), '/');
        $this->privateKeyRaw = trim((string) config('services.dana.private_key', ''));
        $this->publicKeyRaw = trim((string) config('services.dana.public_key', ''));
        $this->createOrderPath = '/' . ltrim(trim((string) config('services.dana.create_order_path', '/payment-gateway/v1.0/debit/payment-host-to-host.htm')), '/');
    }

    public function isConfigured(): bool
    {
        return $this->partnerId !== ''
            && $this->merchantId !== ''
            && $this->privateKeyRaw !== '';
    }

    public function nowTimestamp(): string
    {
        return Carbon::now('Asia/Jakarta')->format('Y-m-d\TH:i:s+07:00');
    }

    public function generateExternalId(): string
    {
        return 'sdk' . substr((string) Str::uuid(), 3);
    }

    public function formatPemKey(string $key, string $type = 'PRIVATE KEY'): string
    {
        $normalized = str_replace(['\\n', "\r\n", "\r"], "\n", trim($key));
        if ($normalized === '') {
            return '';
        }

        if (is_file($normalized)) {
            $contents = file_get_contents($normalized);
            if ($contents !== false) {
                $normalized = trim($contents);
            }
        }

        if (str_contains($normalized, '-----BEGIN ')) {
            return $normalized;
        }

        $cleanBody = preg_replace('/\s+/', '', $normalized) ?? '';
        return "-----BEGIN {$type}-----\n" . chunk_split($cleanBody, 64, "\n") . "-----END {$type}-----";
    }

    public function minifyJson(string $rawJson): string
    {
        $decoded = json_decode($rawJson, false);
        if (json_last_error() === JSON_ERROR_NONE && $decoded !== null) {
            $encoded = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                return $encoded;
            }
        }

        return trim($rawJson);
    }

    /**
     * Signature Asymmetric SNAP untuk Apply Token (B2B / B2B2C):
     * stringToSign = client_ID + "|" + X-TIMESTAMP
     */
    public function signTokenRequest(string $timestamp): string
    {
        $stringToSign = "{$this->partnerId}|{$timestamp}";
        return $this->rsaSign($stringToSign);
    }

    /**
     * Signature Asymmetric SNAP untuk Transaksi / Widget / Payment Gateway DANA:
     * stringToSign = HTTPMethod + ":" + RelativePathUrl + ":" + Lowercase(HexEncode(SHA-256(Minify(RequestBody)))) + ":" + X-TIMESTAMP
     */
    public function signTransactionRequest(string $method, string $relativePath, string $minifiedBody, string $timestamp): string
    {
        $bodyHash = strtolower(hash('sha256', $minifiedBody));
        $path = '/' . ltrim($relativePath, '/');
        $stringToSign = strtoupper($method) . ":{$path}:{$bodyHash}:{$timestamp}";

        return $this->rsaSign($stringToSign);
    }

    protected function rsaSign(string $stringToSign): string
    {
        $pem = $this->formatPemKey($this->privateKeyRaw, 'PRIVATE KEY');
        $pkey = openssl_pkey_get_private($pem);
        if ($pkey === false) {
            throw new \RuntimeException('DANA Private Key tidak valid atau gagal dibaca.');
        }

        $signature = '';
        $ok = openssl_sign($stringToSign, $signature, $pkey, OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new \RuntimeException('Gagal membuat signature SHA256withRSA untuk DANA.');
        }

        return base64_encode($signature);
    }

    /**
     * Verifikasi X-SIGNATURE webhook masuk dari DANA menggunakan DANA Public Key (SHA256withRSA).
     */
    public function verifyIncomingWebhookSignature(
        string $method,
        string $relativePath,
        string $rawBody,
        ?string $timestamp,
        ?string $signatureBase64,
    ): bool {
        if ($this->publicKeyRaw === '') {
            return !app()->environment('production');
        }

        if (empty($timestamp) || empty($signatureBase64)) {
            return false;
        }

        $decodedSig = base64_decode($signatureBase64, true);
        if ($decodedSig === false) {
            return false;
        }

        $pem = $this->formatPemKey($this->publicKeyRaw, 'PUBLIC KEY');
        $pubKey = openssl_pkey_get_public($pem);
        if ($pubKey === false) {
            Log::error('DANA Public Key invalid format');
            return false;
        }

        $minified = $this->minifyJson($rawBody);
        $bodyHash = strtolower(hash('sha256', $minified));
        $path = '/' . ltrim($relativePath, '/');
        $stringToSign = strtoupper($method) . ":{$path}:{$bodyHash}:{$timestamp}";

        return openssl_verify($stringToSign, $decodedSig, $pubKey, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Generate OAuth Widget Binding URL sesuai standar DANA Widget (Util::generateOauthUrl).
     */
    public function generateWidgetBindingUrl(?string $redirectUrl = null, ?string $state = null): string
    {
        $authBase = $this->env === 'production'
            ? 'https://m.dana.id/v1.0/get-auth-code'
            : 'https://m.sandbox.dana.id/v1.0/get-auth-code';

        $scopes = $this->env === 'production'
            ? 'MINI_DANA,CASHIER,QUERY_BALANCE,DEFAULT_BASIC_PROFILE'
            : 'CASHIER,AGREEMENT_PAY,QUERY_BALANCE,DEFAULT_BASIC_PROFILE,MINI_DANA';

        $params = [
            'partnerId' => $this->partnerId,
            'timestamp' => $this->nowTimestamp(),
            'externalId' => (string) Str::uuid(),
            'channelId' => $this->partnerId,
            'scopes' => $scopes,
            'redirectUrl' => $redirectUrl ?: ($this->publicBaseUrl . '/dana/finish-redirect'),
            'state' => $state ?: (string) Str::uuid(),
        ];

        return $authBase . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * DANA Widget Binding — Apply Token API (POST /v1.0/access-token/b2b2c.htm)
     */
    public function applyToken(string $authCode, string $grantType = 'AUTHORIZATION_CODE', ?string $refreshToken = null): array
    {
        $path = '/v1.0/access-token/b2b2c.htm';
        $timestamp = $this->nowTimestamp();
        $signature = $this->signTokenRequest($timestamp);

        $payload = [
            'grantType' => $grantType,
        ];
        if ($grantType === 'AUTHORIZATION_CODE') {
            $payload['authCode'] = $authCode;
        } elseif ($refreshToken !== null) {
            $payload['refreshToken'] = $refreshToken;
        }
        $payload['additionalInfo'] = (object) [];

        $bodyJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        $headers = [
            'Content-Type' => 'application/json',
            'X-TIMESTAMP' => $timestamp,
            'X-CLIENT-KEY' => $this->partnerId,
            'X-PARTNER-ID' => $this->partnerId,
            'CHANNEL-ID' => $this->channelId,
            'ORIGIN' => $this->origin,
            'X-SIGNATURE' => $signature,
        ];
        if ($this->env !== 'production') {
            $headers['X-Debug-Mode'] = '1';
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders($headers)
                ->withBody($bodyJson, 'application/json')
                ->post($this->baseUrl . $path);

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'data' => $response->json(),
                'raw' => $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('DANA Apply Token failed', ['message' => $e->getMessage()]);
            return [
                'ok' => false,
                'status' => 0,
                'data' => null,
                'raw' => $e->getMessage(),
            ];
        }
    }

    /**
     * Buat transaksi pembayaran DANA Sandbox/Production (Hosted Redirect / Widget Payment) & kembalikan webRedirectUrl.
     */
    public function createOrder(Order $order, ?string $bearerAccessToken = null): array
    {
        $result = $this->sendCreateOrderRequest($this->createOrderPath, $order, $bearerAccessToken);

        // Fallback otomatis ke Widget Redirection endpoint bila akun di-provision khusus Widget
        if (
            !$result['ok']
            && empty($result['web_redirect_url'])
            && $this->createOrderPath === '/payment-gateway/v1.0/debit/payment-host-to-host.htm'
            && in_array($result['status'], [404, 403], true)
        ) {
            $fallback = $this->sendCreateOrderRequest(
                '/rest/redirection/v1.0/debit/payment-host-to-host',
                $order,
                $bearerAccessToken,
            );
            if ($fallback['ok'] || !empty($fallback['web_redirect_url'])) {
                return $fallback;
            }
        }

        return $result;
    }

    protected function sendCreateOrderRequest(string $path, Order $order, ?string $bearerAccessToken = null): array
    {
        $timestamp = $this->nowTimestamp();
        $externalId = $this->generateExternalId();
        $validUpTo = Carbon::now('Asia/Jakarta')->addMinutes(15)->format('Y-m-d\TH:i:s+07:00');

        $notifyUrl = $this->publicBaseUrl . '/api/v1/dana/finish-notify';
        $returnUrl = $this->publicBaseUrl . '/dana/finish-redirect?order=' . urlencode($order->order_number);
        $amountValue = number_format((float) $order->final_amount, 2, '.', '');
        $orderTitle = Str::limit(trim((string) ($order->product?->name ?? ('Order ' . $order->order_number))), 60, '');

        $isWidgetEndpoint = str_contains($path, '/rest/redirection/');

        $additionalInfo = $isWidgetEndpoint
            ? [
                'productCode' => '51051000100000000001',
                'order' => [
                    'orderTitle' => $orderTitle,
                    'createdTime' => $timestamp,
                ],
                'mcc' => '5732',
                'envInfo' => [
                    'sourcePlatform' => 'IPG',
                    'terminalType' => 'SYSTEM',
                    'orderTerminalType' => 'WEB',
                ],
            ]
            : [
                'order' => [
                    'orderTitle' => $orderTitle,
                    'scenario' => 'REDIRECT',
                ],
                'mcc' => '5732',
                'envInfo' => [
                    'sourcePlatform' => 'IPG',
                    'terminalType' => 'SYSTEM',
                    'orderTerminalType' => 'WEB',
                ],
            ];

        $payload = [
            'partnerReferenceNo' => $order->order_number,
            'merchantId' => $this->merchantId,
            'amount' => [
                'value' => $amountValue,
                'currency' => 'IDR',
            ],
            'validUpTo' => $validUpTo,
            'urlParams' => [
                [
                    'url' => $returnUrl,
                    'type' => 'PAY_RETURN',
                    'isDeeplink' => 'Y',
                ],
                [
                    'url' => $notifyUrl,
                    'type' => 'NOTIFICATION',
                    'isDeeplink' => 'Y',
                ],
            ],
            'additionalInfo' => $additionalInfo,
        ];

        return $this->postSnap($path, $payload, $timestamp, $externalId, $bearerAccessToken);
    }

    /**
     * Inquiry status pembayaran langsung ke DANA (POST /payment-gateway/v1.0/debit/status.htm).
     */
    public function queryPayment(string $orderNumber): array
    {
        $path = '/payment-gateway/v1.0/debit/status.htm';
        $timestamp = $this->nowTimestamp();
        $externalId = $this->generateExternalId();

        $payload = [
            'originalPartnerReferenceNo' => $orderNumber,
            'merchantId' => $this->merchantId,
            'serviceCode' => '54',
        ];

        return $this->postSnap($path, $payload, $timestamp, $externalId);
    }

    protected function postSnap(
        string $path,
        array $payload,
        string $timestamp,
        string $externalId,
        ?string $bearerAccessToken = null,
    ): array {
        $minifiedBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $signature = $this->signTransactionRequest('POST', $path, $minifiedBody, $timestamp);

        $headers = [
            'Content-Type' => 'application/json',
            'X-TIMESTAMP' => $timestamp,
            'X-PARTNER-ID' => $this->partnerId,
            'X-EXTERNAL-ID' => $externalId,
            'CHANNEL-ID' => $this->channelId,
            'ORIGIN' => $this->publicBaseUrl ?: $this->origin,
            'X-SIGNATURE' => $signature,
        ];

        if ($this->env !== 'production') {
            $headers['X-Debug-Mode'] = '1';
        }

        if (!empty($bearerAccessToken)) {
            $headers['Authorization-Customer'] = 'Bearer ' . $bearerAccessToken;
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders($headers)
                ->withBody($minifiedBody, 'application/json')
                ->post($this->baseUrl . $path);

            $json = $response->json();

            return [
                'ok' => $response->successful() && is_array($json) && str_starts_with((string) ($json['responseCode'] ?? ''), '200'),
                'status' => $response->status(),
                'web_redirect_url' => is_array($json) ? ($json['webRedirectUrl'] ?? null) : null,
                'reference_no' => is_array($json) ? ($json['referenceNo'] ?? ($json['originalReferenceNo'] ?? null)) : null,
                'latest_transaction_status' => is_array($json) ? ($json['latestTransactionStatus'] ?? null) : null,
                'response_code' => is_array($json) ? ($json['responseCode'] ?? null) : null,
                'response_message' => is_array($json) ? ($json['responseMessage'] ?? null) : null,
                'debug_message' => is_array($json) ? ($json['additionalInfo']['debugMessage'] ?? null) : null,
                'data' => $json,
                'raw' => $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('DANA SNAP request failed', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'status' => 0,
                'web_redirect_url' => null,
                'reference_no' => null,
                'latest_transaction_status' => null,
                'response_code' => null,
                'response_message' => $e->getMessage(),
                'debug_message' => null,
                'data' => null,
                'raw' => $e->getMessage(),
            ];
        }
    }
}
