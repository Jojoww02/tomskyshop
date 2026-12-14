<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Game;
use App\Models\Order;
use App\Models\Product;
use App\Models\VerifiedGameAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DigiflazzService
{
    protected string $username;
    protected string $apiKey;
    protected string $baseUrl;
    protected bool $testing;
    protected bool $checkTesting;
    protected int $checkCacheTtl;

    public function __construct()
    {
        $this->username = trim((string) config('services.digiflazz.username'));
        $this->apiKey = trim((string) config('services.digiflazz.api_key'));
        $this->baseUrl = rtrim(trim((string) config('services.digiflazz.base_url')), '/');
        $this->testing = (bool) config('services.digiflazz.testing');
        $checkTestingCfg = config('services.digiflazz.check_testing');
        $this->checkTesting = $checkTestingCfg !== null ? (bool) $checkTestingCfg : $this->testing;
        $this->checkCacheTtl = max(60, (int) config('services.digiflazz.check_cache_ttl', 86400));
    }

    protected function sign(string $suffix): string
    {
        return md5($this->username . $this->apiKey . $suffix);
    }

    public function cekSaldo(): array
    {
        return $this->post('/cek-saldo', [
            'cmd' => 'deposit',
            'username' => $this->username,
            'sign' => $this->sign('depo'),
        ]);
    }

    /**
     * Ambil nominal saldo deposit Digiflazz dalam integer Rupiah bulat, atau null bila belum terkonfigurasi/gagal.
     */
    public function getSaldoRupiah(bool $forceRefresh = false): ?int
    {
        if ($this->username === '' || $this->apiKey === '') {
            return null;
        }

        $cacheKey = 'digiflazz:saldo_snapshot_rupiah';
        if (!$forceRefresh && Cache::has($cacheKey)) {
            $cachedVal = Cache::get($cacheKey);
            return is_numeric($cachedVal) ? (int) $cachedVal : null;
        }

        $res = $this->cekSaldo();
        $deposit = $res['data']['data']['deposit'] ?? null;
        if (!is_numeric($deposit)) {
            return null;
        }

        $rupiah = (int) round((float) $deposit);
        Cache::put($cacheKey, $rupiah, now()->addSeconds(90));

        return $rupiah;
    }

    /**
     * Request tiket deposit saldo supplier ke API Digiflazz (/v1/deposit)
     * Sesuai dokumentasi resmi: https://developer.digiflazz.com/api/buyer/persiapan/ & /api/buyer/deposit/
     * sign = md5(username + apiKey + "deposit")
     */
    public function requestDeposit(int $amount, string $bank, string $ownerName): array
    {
        $normalizedBank = strtoupper(trim($bank));

        return $this->post('/deposit', [
            'username' => $this->username,
            'amount' => $amount,
            'Bank' => $normalizedBank,
            'owner_name' => trim($ownerName),
            'sign' => $this->sign('deposit'),
        ]);
    }

    public function priceList(
        string $code = '',
        ?string $brand = null,
        ?string $category = null,
        ?string $type = null,
        string $cmd = 'prepaid',
    ): array {
        $payload = [
            'cmd' => $cmd,
            'username' => $this->username,
            'sign' => $this->sign('pricelist'),
        ];

        if ($code !== '') {
            $payload['code'] = $code;
        }
        if ($brand !== null && $brand !== '') {
            $payload['brand'] = $brand;
        }
        if ($category !== null && $category !== '') {
            $payload['category'] = $category;
        }
        if ($type !== null && $type !== '') {
            $payload['type'] = $type;
        }

        return $this->post('/price-list', $payload);
    }

    public function mobileLegendsPriceList(): array
    {
        return $this->priceList(
            brand: 'MOBILE LEGENDS',
            category: 'Games',
        );
    }

    /**
     * Format Mobile Legends User ID + Zone ID menjadi gabungan angka tanpa pemisah
     * sesuai standar customer_no Digiflazz (contoh: "12345678 (1234)" -> "123456781234").
     */
    public function formatMobileLegendsCustomerNo(string $userId, ?string $zoneId = null): string
    {
        if ($zoneId !== null && $zoneId !== '') {
            return preg_replace('/\D+/', '', $userId) . preg_replace('/\D+/', '', $zoneId);
        }

        return preg_replace('/\D+/', '', $userId) ?? '';
    }

    public function formatCustomerNo(?Game $game, string $userId, ?string $zoneId = null): string
    {
        if ($game?->slug === 'mobile-legends') {
            return $this->formatMobileLegendsCustomerNo($userId, $zoneId);
        }

        return trim($userId);
    }

    public function resolveCheckSkuCode(?Game $game): string
    {
        if ($game?->slug === 'mobile-legends') {
            $envSku = trim((string) config('services.digiflazz.ml_check_sku', ''));
            if ($envSku !== '') {
                return $envSku;
            }
        }

        return trim((string) ($game?->check_sku_code ?? ''));
    }

    public function transaksi(string $skuCode, string $customerNo, string $refId, ?bool $testing = null): array
    {
        return $this->post('/transaction', [
            'username' => $this->username,
            'buyer_sku_code' => $skuCode,
            'customer_no' => $customerNo,
            'ref_id' => $refId,
            'sign' => $this->sign($refId),
            'testing' => $testing ?? $this->testing,
        ]);
    }

    protected function accountCheckCacheKey(string $gameSlug, string $customerNo): string
    {
        return "digiflazz:account_check:{$gameSlug}:{$customerNo}";
    }

    protected function accountPendingCacheKey(string $gameSlug, string $customerNo): string
    {
        return "digiflazz:account_pending:{$gameSlug}:{$customerNo}";
    }

    protected function accountRefCacheKey(string $refId): string
    {
        return "digiflazz:account_ref:{$refId}";
    }

    public function getCachedVerifiedAccount(string $gameSlug, string $customerNo): ?array
    {
        if ($customerNo === '') {
            return null;
        }

        $checkKey = $this->accountCheckCacheKey($gameSlug, $customerNo);
        $cached = Cache::get($checkKey);
        if (is_array($cached) && ($cached['status'] ?? '') === 'verified' && !empty($cached['nickname'])) {
            return $cached;
        }

        $record = VerifiedGameAccount::query()
            ->where('game_slug', $gameSlug)
            ->where('customer_no', $customerNo)
            ->where('status', VerifiedGameAccount::STATUS_VERIFIED)
            ->whereNotNull('nickname')
            ->first();

        if ($record && trim((string) $record->nickname) !== '') {
            $payload = [
                'status' => 'verified',
                'nickname' => (string) $record->nickname,
                'customer_no' => $customerNo,
                'sn' => (string) ($record->sn ?? ''),
                'verified_at' => ($record->verified_at ?? $record->updated_at)?->toIso8601String(),
            ];
            Cache::put($checkKey, $payload, now()->addSeconds($this->checkCacheTtl));

            return $payload;
        }

        return null;
    }

    public function parseNicknameFromSn(string $sn, string $customerNo = ''): string
    {
        $clean = trim($sn);
        if ($clean === '') {
            return '';
        }

        if (preg_match('/\b(?:nickname|username|nick|ign|nama)\b\s*(?:[:=-]\s*|\s+)([^\/|;\r\n]+)/i', $clean, $m)) {
            return trim($m[1]);
        }

        if (str_contains($clean, '/')) {
            $parts = array_values(array_filter(array_map('trim', explode('/', $clean))));
            foreach ($parts as $part) {
                if ($part !== $customerNo && !preg_match('/^(user\s*id|userid|id|zone|server|region)\b/i', $part)) {
                    return $part;
                }
            }
        }

        return $clean;
    }

    /**
     * Cek Username & Zone ID via SKU Cek Username Digiflazz dengan Cache & dukungan status Pending.
     */
    public function checkGameAccount(Game $game, string $userId, ?string $zoneId = null): array
    {
        $skuCode = $this->resolveCheckSkuCode($game);
        if ($skuCode === '') {
            return [
                'ok' => false,
                'status' => 'unconfigured',
                'nickname' => null,
                'customer_no' => '',
                'cached' => false,
                'message' => 'SKU Cek Username Digiflazz belum dikonfigurasi. Jalankan sinkronisasi produk atau isi DIGIFLAZZ_ML_CHECK_SKU di .env.',
            ];
        }

        $customerNo = $this->formatCustomerNo($game, $userId, $zoneId);
        if ($customerNo === '' || ($game->slug === 'mobile-legends' && strlen($customerNo) < 6)) {
            return [
                'ok' => false,
                'status' => 'invalid',
                'nickname' => null,
                'customer_no' => $customerNo,
                'cached' => false,
                'message' => 'Format User ID & Zone ID tidak valid.',
            ];
        }

        $checkKey = $this->accountCheckCacheKey($game->slug, $customerNo);
        $existingVerified = $this->getCachedVerifiedAccount($game->slug, $customerNo);
        if ($existingVerified !== null) {
            return [
                'ok' => true,
                'status' => 'verified',
                'nickname' => (string) $existingVerified['nickname'],
                'customer_no' => $customerNo,
                'cached' => true,
                'message' => 'Akun tervalidasi.',
            ];
        }

        $cached = Cache::get($checkKey);
        if (is_array($cached) && ($cached['status'] ?? '') === 'failed') {
            return [
                'ok' => false,
                'status' => 'failed',
                'nickname' => null,
                'customer_no' => $customerNo,
                'cached' => true,
                'message' => (string) ($cached['message'] ?? 'Akun tidak ditemukan. Periksa kembali User ID & Zone ID Anda.'),
            ];
        }

        $mutex = Cache::lock("digiflazz:check_mutex:{$game->slug}:{$customerNo}", 8);
        if (!$mutex->get()) {
            return [
                'ok' => true,
                'status' => 'pending',
                'nickname' => null,
                'customer_no' => $customerNo,
                'cached' => true,
                'message' => 'Pengecekan ID sedang berjalan, mohon tunggu beberapa detik...',
            ];
        }

        try {
            // Cek ulang di database setelah mendapat lock agar tidak pernah hit Digiflazz 2x
            $dbRecord = VerifiedGameAccount::query()
                ->where('game_slug', $game->slug)
                ->where('customer_no', $customerNo)
                ->first();

            if ($dbRecord && $dbRecord->status === VerifiedGameAccount::STATUS_VERIFIED && !empty($dbRecord->nickname)) {
                return [
                    'ok' => true,
                    'status' => 'verified',
                    'nickname' => (string) $dbRecord->nickname,
                    'customer_no' => $customerNo,
                    'cached' => true,
                    'message' => 'Akun tervalidasi.',
                ];
            }

            $pendingKey = $this->accountPendingCacheKey($game->slug, $customerNo);
            $pending = Cache::get($pendingKey);
            $nowTs = now()->timestamp;

            if (is_array($pending) && !empty($pending['ref_id'])) {
                $elapsed = $nowTs - (int) ($pending['queried_at'] ?? 0);
                if ($elapsed < 60) {
                    return [
                        'ok' => true,
                        'status' => 'pending',
                        'nickname' => null,
                        'customer_no' => $customerNo,
                        'ref_id' => (string) $pending['ref_id'],
                        'cached' => true,
                        'message' => 'Pengecekan ID sedang diproses oleh server game, mohon tunggu beberapa detik...',
                    ];
                }

                $refId = (string) $pending['ref_id'];
            } elseif ($dbRecord && $dbRecord->status === VerifiedGameAccount::STATUS_PENDING && !empty($dbRecord->ref_id)) {
                if ($dbRecord->updated_at && $dbRecord->updated_at->diffInSeconds(now()) < 60) {
                    return [
                        'ok' => true,
                        'status' => 'pending',
                        'nickname' => null,
                        'customer_no' => $customerNo,
                        'ref_id' => (string) $dbRecord->ref_id,
                        'cached' => true,
                        'message' => 'Pengecekan ID sedang diproses oleh server game, mohon tunggu beberapa detik...',
                    ];
                }

                $refId = (string) $dbRecord->ref_id;
            } else {
                $refId = 'CHK-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(6));
            }

            Cache::put($this->accountRefCacheKey($refId), [
                'game_slug' => $game->slug,
                'customer_no' => $customerNo,
            ], now()->addHours(2));

            $result = $this->transaksi($skuCode, $customerNo, $refId, $this->checkTesting);
            $payload = $result['data']['data'] ?? [];

            $dfStatus = is_array($payload) ? strtolower(trim((string) ($payload['status'] ?? ''))) : '';
            $rc = is_array($payload) ? trim((string) ($payload['rc'] ?? '')) : '';
            $sn = is_array($payload) ? trim((string) ($payload['sn'] ?? '')) : '';
            $dfMessage = is_array($payload)
                ? trim((string) ($payload['message'] ?? ''))
                : trim((string) ($result['raw'] ?? 'Gagal menghubungi Digiflazz.'));

            if ($dfStatus === 'sukses') {
                $nickname = $this->parseNicknameFromSn($sn, $customerNo);
                if ($nickname === '') {
                    $nickname = ($dfMessage !== '' && strtolower($dfMessage) !== 'sukses' && strtolower($dfMessage) !== 'transaksi sukses')
                        ? $dfMessage
                        : ('Player ' . trim($userId));
                }

                VerifiedGameAccount::updateOrCreate(
                    [
                        'game_slug' => $game->slug,
                        'customer_no' => $customerNo,
                    ],
                    [
                        'target_user_id' => trim($userId),
                        'target_zone_id' => $zoneId !== null ? trim($zoneId) : null,
                        'nickname' => $nickname,
                        'status' => VerifiedGameAccount::STATUS_VERIFIED,
                        'ref_id' => $refId,
                        'sn' => $sn !== '' ? $sn : null,
                        'last_message' => $dfMessage !== '' ? $dfMessage : null,
                        'verified_at' => now(),
                    ],
                );

                Cache::put($checkKey, [
                    'status' => 'verified',
                    'nickname' => $nickname,
                    'customer_no' => $customerNo,
                    'sn' => $sn,
                    'verified_at' => now()->toIso8601String(),
                ], now()->addSeconds($this->checkCacheTtl));
                Cache::forget($pendingKey);

                return [
                    'ok' => true,
                    'status' => 'verified',
                    'nickname' => $nickname,
                    'customer_no' => $customerNo,
                    'cached' => false,
                    'message' => 'Akun ditemukan & tersimpan.',
                ];
            }

            if ($result['ok'] && ($dfStatus === 'pending' || $dfStatus === '')) {
                VerifiedGameAccount::updateOrCreate(
                    [
                        'game_slug' => $game->slug,
                        'customer_no' => $customerNo,
                    ],
                    [
                        'target_user_id' => trim($userId),
                        'target_zone_id' => $zoneId !== null ? trim($zoneId) : null,
                        'status' => VerifiedGameAccount::STATUS_PENDING,
                        'ref_id' => $refId,
                        'last_message' => $dfMessage !== '' ? $dfMessage : 'Pending',
                    ],
                );

                Cache::put($pendingKey, [
                    'ref_id' => $refId,
                    'queried_at' => $nowTs,
                ], now()->addMinutes(30));

                return [
                    'ok' => true,
                    'status' => 'pending',
                    'nickname' => null,
                    'customer_no' => $customerNo,
                    'ref_id' => $refId,
                    'cached' => false,
                    'message' => 'Pengecekan ID sedang diproses, mohon tunggu beberapa detik...',
                ];
            }

            Cache::forget($pendingKey);

            $isGatewayOrConfigError = in_array($rc, ['40', '41', '42', '43', '44', '45', '47', '49', '83'], true)
                || stripos($dfMessage, 'IP Anda tidak kami kenali') !== false
                || stripos($dfMessage, 'Signature') !== false
                || stripos($dfMessage, 'Saldo') !== false
                || stripos($dfMessage, 'Username') !== false;

            if ($isGatewayOrConfigError) {
                return [
                    'ok' => false,
                    'status' => 'gateway_error',
                    'rc' => $rc !== '' ? $rc : null,
                    'nickname' => null,
                    'customer_no' => $customerNo,
                    'cached' => false,
                    'message' => "Kendala konfigurasi Digiflazz: {$dfMessage}",
                ];
            }

            $failMsg = $dfMessage !== ''
                ? "Akun tidak ditemukan / tidak valid ({$dfMessage})."
                : 'Akun tidak ditemukan. Periksa kembali User ID & Zone ID Anda.';

            if ($dfStatus === 'gagal') {
                VerifiedGameAccount::updateOrCreate(
                    [
                        'game_slug' => $game->slug,
                        'customer_no' => $customerNo,
                    ],
                    [
                        'target_user_id' => trim($userId),
                        'target_zone_id' => $zoneId !== null ? trim($zoneId) : null,
                        'status' => VerifiedGameAccount::STATUS_FAILED,
                        'ref_id' => $refId,
                        'last_message' => $failMsg,
                    ],
                );

                Cache::put($checkKey, [
                    'status' => 'failed',
                    'message' => $failMsg,
                ], now()->addSeconds(60));
            }

            return [
                'ok' => false,
                'status' => 'failed',
                'nickname' => null,
                'customer_no' => $customerNo,
                'cached' => false,
                'message' => $failMsg,
            ];
        } finally {
            $mutex->release();
        }
    }

    /**
     * Tangani callback webhook Digiflazz untuk transaksi Cek Username (prefix CHK-).
     */
    public function handleAccountCheckWebhook(array $data): bool
    {
        $refId = trim((string) ($data['ref_id'] ?? ''));
        if ($refId === '') {
            return false;
        }

        $meta = Cache::get($this->accountRefCacheKey($refId));
        $dbRecord = VerifiedGameAccount::query()->where('ref_id', $refId)->first();

        if (!is_array($meta) && !$dbRecord) {
            return str_starts_with($refId, 'CHK-');
        }

        $gameSlug = (string) ($meta['game_slug'] ?? $dbRecord?->game_slug ?? '');
        $customerNo = (string) ($meta['customer_no'] ?? $dbRecord?->customer_no ?? '');
        if ($gameSlug === '' || $customerNo === '') {
            return true;
        }

        $dfStatus = strtolower(trim((string) ($data['status'] ?? '')));
        $sn = trim((string) ($data['sn'] ?? ''));
        $dfMessage = trim((string) ($data['message'] ?? ''));

        $checkKey = $this->accountCheckCacheKey($gameSlug, $customerNo);
        $pendingKey = $this->accountPendingCacheKey($gameSlug, $customerNo);

        if ($dfStatus === 'sukses') {
            $nickname = $this->parseNicknameFromSn($sn, $customerNo);
            if ($nickname === '') {
                $nickname = $dfMessage !== '' && strtolower($dfMessage) !== 'transaksi sukses'
                    ? $dfMessage
                    : ('Player ' . $customerNo);
            }

            VerifiedGameAccount::updateOrCreate(
                [
                    'game_slug' => $gameSlug,
                    'customer_no' => $customerNo,
                ],
                [
                    'nickname' => $nickname,
                    'status' => VerifiedGameAccount::STATUS_VERIFIED,
                    'ref_id' => $refId,
                    'sn' => $sn !== '' ? $sn : null,
                    'last_message' => $dfMessage !== '' ? $dfMessage : null,
                    'verified_at' => now(),
                ],
            );

            Cache::put($checkKey, [
                'status' => 'verified',
                'nickname' => $nickname,
                'customer_no' => $customerNo,
                'sn' => $sn,
                'verified_at' => now()->toIso8601String(),
            ], now()->addSeconds($this->checkCacheTtl));
            Cache::forget($pendingKey);
        } elseif ($dfStatus === 'gagal') {
            $failMsg = $dfMessage !== ''
                ? "Akun tidak ditemukan / tidak valid ({$dfMessage})."
                : 'Akun tidak ditemukan. Periksa kembali User ID & Zone ID Anda.';

            VerifiedGameAccount::updateOrCreate(
                [
                    'game_slug' => $gameSlug,
                    'customer_no' => $customerNo,
                ],
                [
                    'status' => VerifiedGameAccount::STATUS_FAILED,
                    'ref_id' => $refId,
                    'last_message' => $failMsg,
                ],
            );

            Cache::put($checkKey, [
                'status' => 'failed',
                'message' => $failMsg,
            ], now()->addSeconds(60));
            Cache::forget($pendingKey);
        }

        return true;
    }

    /**
     * Auto-sync katalog Mobile Legends saat halaman dibuka dengan jeda cooldown
     * agar patuh terhadap rate-limit endpoint /price-list Digiflazz (RC 83).
     */
    public function autoSyncMobileLegends(): ?array
    {
        $cooldown = (int) config('services.digiflazz.auto_sync_seconds', 180);
        if ($cooldown <= 0 || $this->username === '' || $this->apiKey === '') {
            return null;
        }

        $cacheKey = 'digiflazz:auto_sync:mobile-legends';
        if (Cache::has($cacheKey)) {
            return null;
        }

        $lock = Cache::lock('digiflazz:auto_sync_lock:mobile-legends', 15);
        if (!$lock->get()) {
            return null;
        }

        try {
            $margin = (float) config('services.digiflazz.sync_margin_percent', 10.0);
            $result = $this->syncMobileLegendsProducts($margin, false, true);

            $nextWait = $result['ok'] ? $cooldown : min($cooldown, 120);
            Cache::put($cacheKey, now()->timestamp, now()->addSeconds(max(60, $nextWait)));

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Sinkronisasi daftar harga Mobile Legends dari Digiflazz ke tabel products.
     */
    public function syncMobileLegendsProducts(
        float $marginPercent = 10.0,
        bool $overwritePrices = false,
        bool $deactivateUnlisted = true,
    ): array {
        $response = $this->mobileLegendsPriceList();
        $items = $response['data']['data'] ?? null;

        if (!$response['ok'] || !is_array($items) || array_is_list($items) === false) {
            $errorMsg = is_array($items) && isset($items['message'])
                ? (string) $items['message']
                : ('Gagal mengambil price-list Digiflazz (HTTP ' . $response['status'] . ')');

            return [
                'ok' => false,
                'message' => $errorMsg,
                'rc' => is_array($items) ? ($items['rc'] ?? null) : null,
                'synced' => 0,
                'response' => $response,
            ];
        }

        $category = Category::firstOrCreate(
            ['slug' => 'moba'],
            ['name' => 'MOBA', 'icon' => 'gamepad']
        );

        $game = Game::firstOrCreate(
            ['slug' => 'mobile-legends'],
            [
                'name' => 'Mobile Legends',
                'description' => 'Top up Diamonds & Pass Mobile Legends resmi dan instan.',
                'category_id' => $category->id,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        $created = 0;
        $updated = 0;
        $deactivated = 0;
        $detectedCheckSku = null;
        $detectedCheckPrice = null;

        // Pilih 1 SKU terbaik jika ada nama produk identik di Digiflazz (misal 2 baris "MOBILE LEGENDS 5 Diamond"):
        // prioritas: aktif -> multi=true -> harga modal termurah.
        $preferredSkuByName = [];
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['buyer_sku_code'])) {
                continue;
            }

            $skuCode = trim((string) $item['buyer_sku_code']);
            $productName = trim((string) ($item['product_name'] ?? $skuCode));
            if (stripos($productName, 'cek username') !== false || stripos($productName, 'cek id') !== false) {
                continue;
            }

            $nameKey = strtolower((string) preg_replace('/\s+/', ' ', $productName));
            $candidateActive = (bool) ($item['buyer_product_status'] ?? false)
                && (bool) ($item['seller_product_status'] ?? false);
            $candidateMulti = (bool) ($item['multi'] ?? false);
            $candidatePrice = (float) ($item['price'] ?? 0);

            if (!isset($preferredSkuByName[$nameKey])) {
                $preferredSkuByName[$nameKey] = [
                    'sku' => $skuCode,
                    'active' => $candidateActive,
                    'multi' => $candidateMulti,
                    'price' => $candidatePrice,
                ];
                continue;
            }

            $curr = $preferredSkuByName[$nameKey];
            $currRank = [$curr['active'] ? 1 : 0, $curr['multi'] ? 1 : 0, -$curr['price']];
            $newRank = [$candidateActive ? 1 : 0, $candidateMulti ? 1 : 0, -$candidatePrice];

            if ($newRank > $currRank) {
                $preferredSkuByName[$nameKey] = [
                    'sku' => $skuCode,
                    'active' => $candidateActive,
                    'multi' => $candidateMulti,
                    'price' => $candidatePrice,
                ];
            }
        }

        $seenSkus = [];

        foreach ($items as $item) {
            if (!is_array($item) || empty($item['buyer_sku_code'])) {
                continue;
            }

            $skuCode = trim((string) $item['buyer_sku_code']);
            $productName = trim((string) ($item['product_name'] ?? $skuCode));
            $basePrice = (float) ($item['price'] ?? 0);
            $remoteActive = (bool) ($item['buyer_product_status'] ?? false)
                && (bool) ($item['seller_product_status'] ?? false);

            if (stripos($productName, 'cek username') !== false || stripos($productName, 'cek id') !== false) {
                if ($remoteActive && ($detectedCheckPrice === null || $basePrice < $detectedCheckPrice)) {
                    $detectedCheckSku = $skuCode;
                    $detectedCheckPrice = $basePrice;
                }
                continue;
            }

            $seenSkus[] = $skuCode;
            $nameKey = strtolower((string) preg_replace('/\s+/', ' ', $productName));
            $isPreferredDuplicate = ($preferredSkuByName[$nameKey]['sku'] ?? $skuCode) === $skuCode;
            $isActive = $remoteActive && $isPreferredDuplicate;

            $unlimitedStock = (bool) ($item['unlimited_stock'] ?? true);
            $stock = $unlimitedStock ? -1 : (int) ($item['stock'] ?? 0);

            if ($marginPercent <= 0) {
                $calculatedSellPrice = (float) ceil($basePrice);
            } else {
                $calculatedSellPrice = (float) (ceil(($basePrice * (1 + ($marginPercent / 100))) / 500) * 500);
            }
            if ($calculatedSellPrice < $basePrice) {
                $calculatedSellPrice = (float) ceil($basePrice);
            }

            [$packageType, $currencyAmount, $bonusAmount] = $this->parseMobileLegendsDenom($productName);

            $existing = Product::query()
                ->where('game_id', $game->id)
                ->where('buyer_sku_code', $skuCode)
                ->first();

            if ($existing) {
                $newPrice = ($overwritePrices || (float) $existing->price < $basePrice)
                    ? $calculatedSellPrice
                    : (float) $existing->price;

                $existing->update([
                    'name' => $productName,
                    'digiflazz_base_price' => $basePrice,
                    'price' => $newPrice,
                    'package_type' => $packageType,
                    'game_currency_amount' => $currencyAmount,
                    'bonus_amount' => $bonusAmount,
                    'is_active' => $isActive,
                    'stock' => $stock,
                ]);
                $updated++;
            } else {
                $baseSlug = Str::slug($productName . '-' . $skuCode);
                Product::create([
                    'game_id' => $game->id,
                    'name' => $productName,
                    'slug' => $baseSlug ?: strtolower($skuCode),
                    'buyer_sku_code' => $skuCode,
                    'description' => !empty($item['desc']) ? (string) $item['desc'] : "Top up {$productName}",
                    'digiflazz_base_price' => $basePrice,
                    'price' => $calculatedSellPrice,
                    'package_type' => $packageType,
                    'game_currency_amount' => $currencyAmount,
                    'bonus_amount' => $bonusAmount,
                    'is_featured' => false,
                    'is_active' => $isActive,
                    'stock' => $stock,
                ]);
                $created++;
            }
        }

        if ($deactivateUnlisted) {
            $staleQuery = Product::query()
                ->where('game_id', $game->id)
                ->where('is_active', true);

            if (!empty($seenSkus)) {
                $staleQuery->where(function ($q) use ($seenSkus) {
                    $q->whereNull('buyer_sku_code')
                        ->orWhere('buyer_sku_code', '')
                        ->orWhereNotIn('buyer_sku_code', $seenSkus);
                });
            } else {
                $staleQuery->where(function ($q) {
                    $q->whereNull('buyer_sku_code')->orWhere('buyer_sku_code', '');
                });
            }

            $deactivated = $staleQuery->update([
                'is_active' => false,
                'is_featured' => false,
            ]);
        }

        if ($detectedCheckSku !== null) {
            $game->update(['check_sku_code' => $detectedCheckSku]);
        }

        $cooldown = (int) config('services.digiflazz.auto_sync_seconds', 180);
        if ($cooldown > 0) {
            Cache::put('digiflazz:auto_sync:mobile-legends', now()->timestamp, now()->addSeconds($cooldown));
        }

        return [
            'ok' => true,
            'message' => 'Sinkronisasi produk Mobile Legends berhasil.',
            'total_remote' => count($items),
            'created' => $created,
            'updated' => $updated,
            'deactivated' => $deactivated,
            'synced' => $created + $updated,
            'check_sku_code' => $game->fresh()?->check_sku_code,
        ];
    }

    /**
     * Eksekusi order top up ke Digiflazz bila produk memiliki buyer_sku_code.
     */
    public function fulfillOrder(Order $order): array
    {
        $order->loadMissing(['product', 'game']);
        $skuCode = trim((string) ($order->product?->buyer_sku_code ?? ''));

        if ($skuCode === '') {
            return [
                'ok' => false,
                'skipped' => true,
                'message' => 'Produk tidak memiliki buyer_sku_code Digiflazz.',
            ];
        }

        $refId = $order->digiflazz_ref_id ?: $order->order_number;
        $customerNo = $order->game?->slug === 'mobile-legends'
            ? $this->formatMobileLegendsCustomerNo((string) $order->target_user_id)
            : trim((string) $order->target_user_id);

        $result = $this->transaksi($skuCode, $customerNo, $refId);
        $payload = $result['data']['data'] ?? [];

        $dfStatus = is_array($payload) ? (string) ($payload['status'] ?? '') : '';
        $rc = is_array($payload) ? (string) ($payload['rc'] ?? '') : '';
        $sn = is_array($payload) ? (string) ($payload['sn'] ?? '') : '';
        $message = is_array($payload)
            ? (string) ($payload['message'] ?? '')
            : (string) ($result['raw'] ?? 'Request Digiflazz gagal');

        $orderStatus = match (strtolower($dfStatus)) {
            'sukses' => Order::STATUS_COMPLETED,
            'gagal' => Order::STATUS_FAILED,
            default => $result['ok'] ? Order::STATUS_PROCESSING : Order::STATUS_FAILED,
        };

        $order->update([
            'status' => $orderStatus,
            'digiflazz_ref_id' => $refId,
            'digiflazz_status' => $dfStatus !== '' ? $dfStatus : ($result['ok'] ? 'Pending' : 'Error'),
            'digiflazz_rc' => $rc !== '' ? $rc : null,
            'digiflazz_sn' => $sn !== '' ? $sn : null,
            'digiflazz_message' => $message !== '' ? $message : null,
        ]);

        return [
            'ok' => $result['ok'] && strtolower($dfStatus) !== 'gagal',
            'order_status' => $orderStatus,
            'digiflazz_status' => $dfStatus,
            'rc' => $rc,
            'sn' => $sn,
            'message' => $message,
            'response' => $result,
        ];
    }

    /**
     * Sinkronisasi status order yang masih 'processing' (Pending di Digiflazz) menggunakan ref_id yang sama
     * (Rp 0 / tidak memotong saldo dobel) agar otomatis berubah menjadi 'completed' begitu diamond masuk.
     */
    public function syncOrderStatus(Order $order, bool $force = false): Order
    {
        if (
            $order->payment_status !== Order::PAYMENT_STATUS_PAID
            || $order->status !== Order::STATUS_PROCESSING
        ) {
            return $order;
        }

        $order->loadMissing(['product', 'game']);
        $skuCode = trim((string) ($order->product?->buyer_sku_code ?? ''));
        if ($skuCode === '' || $this->username === '' || $this->apiKey === '') {
            return $order;
        }

        $throttleKey = "digiflazz:order_sync:{$order->id}";
        if (!$force && Cache::has($throttleKey)) {
            return $order;
        }

        Cache::put($throttleKey, now()->timestamp, now()->addSeconds(4));

        $refId = $order->digiflazz_ref_id ?: $order->order_number;
        $customerNo = $this->formatCustomerNo($order->game, (string) $order->target_user_id);

        $result = $this->transaksi($skuCode, $customerNo, $refId);
        $payload = $result['data']['data'] ?? null;
        if (!$result['ok'] || !is_array($payload)) {
            return $order;
        }

        $dfStatus = trim((string) ($payload['status'] ?? ''));
        if ($dfStatus === '') {
            return $order;
        }

        $rc = trim((string) ($payload['rc'] ?? ''));
        $sn = trim((string) ($payload['sn'] ?? ''));
        $message = trim((string) ($payload['message'] ?? ''));

        $nextStatus = match (strtolower($dfStatus)) {
            'sukses' => Order::STATUS_COMPLETED,
            'gagal' => Order::STATUS_FAILED,
            default => Order::STATUS_PROCESSING,
        };

        $nextFlowStatus = match ($nextStatus) {
            Order::STATUS_COMPLETED => Order::FLOW_SUCCESS,
            Order::STATUS_FAILED => $order->flow_status === Order::FLOW_REFUNDED
                ? Order::FLOW_REFUNDED
                : Order::FLOW_FAILED_SUPPLIER,
            default => Order::FLOW_PROCESSING_SUPPLIER,
        };

        $order->update([
            'status' => $nextStatus,
            'flow_status' => $nextFlowStatus,
            'digiflazz_ref_id' => $refId,
            'digiflazz_status' => $dfStatus,
            'digiflazz_rc' => $rc !== '' ? $rc : $order->digiflazz_rc,
            'digiflazz_sn' => $sn !== '' ? $sn : $order->digiflazz_sn,
            'digiflazz_message' => $message !== '' ? $message : $order->digiflazz_message,
        ]);

        $autoRefunded = false;
        if ($nextStatus === Order::STATUS_FAILED) {
            $reason = 'Sinkronisasi status Digiflazz Gagal' . ($message !== '' ? ": {$message}" : '');
            $refund = app(WalletService::class)->autoRefundOrderIfEligible($order->id, $reason);
            $autoRefunded = (bool) ($refund['refunded'] ?? false);
        }

        $freshOrder = $order->fresh() ?? $order;
        if (in_array($nextStatus, [Order::STATUS_COMPLETED, Order::STATUS_FAILED], true)) {
            app(FonnteService::class)->notifyOrderFulfillmentResult($freshOrder, $autoRefunded);
        }

        return $freshOrder;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    protected function parseMobileLegendsDenom(string $productName): array
    {
        if (Product::isPassName($productName)) {
            $multiplier = '1';
            if (preg_match('/\b(\d+)\s*x\b/i', $productName, $m) || preg_match('/\bx\s*(\d+)\b/i', $productName, $m)) {
                $multiplier = (string) max(1, (int) $m[1]);
            }

            return ['pass', $multiplier, '0'];
        }

        if (preg_match('/(\d+)\s*\+\s*(\d+)\s*diamond/i', $productName, $m)) {
            $total = (int) $m[1] + (int) $m[2];
            return ['diamonds', (string) $total, (string) $m[2]];
        }

        if (preg_match('/(\d+)\s*diamond/i', $productName, $m)) {
            return ['diamonds', (string) $m[1], '0'];
        }

        return ['pass', '1', '0'];
    }

    protected function post(string $path, array $payload): array
    {
        try {
            $response = Http::timeout(30)
                ->acceptJson()
                ->asJson()
                ->post($this->baseUrl . $path, $payload);

            return [
                'status' => $response->status(),
                'ok' => $response->successful(),
                'data' => $response->json(),
                'raw' => $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('Digiflazz request failed', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);

            return [
                'status' => 0,
                'ok' => false,
                'data' => null,
                'raw' => $e->getMessage(),
            ];
        }
    }
}
