<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

class ShopeePayQrisService
{
    public const PARTNER_TX_LIST_URL = 'https://shopeepay.shopee.co.id/merchant/v1/partner-web/get-transaction-list';
    private const SETTINGS_FILE = 'shopeepay_qris.json';

    /**
     * Metode pembayaran yang menggunakan alur Dynamic QRIS ShopeePay Partner.
     */
    public function isQrisMethod(?string $paymentMethodCode): bool
    {
        return in_array(strtolower(trim((string) $paymentMethodCode)), ['qris', 'shopeepay'], true);
    }

    /**
     * Gabungkan konfigurasi .env dengan override runtime dari Admin Panel (storage/app/private/shopeepay_qris.json).
     */
    public function getSettings(): array
    {
        $defaults = [
            'token' => trim((string) config('services.shopeepay.token', '')),
            'merchant_id' => (int) config('services.shopeepay.merchant_id', 0),
            'store_id' => (int) config('services.shopeepay.store_id', 0),
            'qris_static' => trim((string) config('services.shopeepay.qris_static', '')),
            'display_name' => trim((string) config('services.shopeepay.display_name', 'TomSkyShop')) ?: 'TomSkyShop',
            'detector_url' => rtrim(trim((string) config('services.shopeepay.detector_url', '')), '/'),
            'detector_api_key' => trim((string) config('services.shopeepay.detector_api_key', '')),
            'expires_minutes' => max(5, (int) config('services.shopeepay.expires_minutes', 15)),
        ];

        try {
            if (Storage::disk('local')->exists(self::SETTINGS_FILE)) {
                $raw = Storage::disk('local')->get(self::SETTINGS_FILE);
                $decoded = json_decode((string) $raw, true);
                if (is_array($decoded)) {
                    foreach (['token', 'qris_static', 'detector_url', 'detector_api_key'] as $strKey) {
                        if (array_key_exists($strKey, $decoded) && trim((string) $decoded[$strKey]) !== '') {
                            $val = trim((string) $decoded[$strKey]);
                            $defaults[$strKey] = $strKey === 'detector_url' ? rtrim($val, '/') : $val;
                        }
                    }
                    foreach (['merchant_id', 'store_id', 'expires_minutes'] as $intKey) {
                        if (array_key_exists($intKey, $decoded) && (int) $decoded[$intKey] > 0) {
                            $defaults[$intKey] = (int) $decoded[$intKey];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal membaca override shopeepay_qris.json', ['message' => $e->getMessage()]);
        }

        return $defaults;
    }

    /**
     * Simpan konfigurasi runtime dari Admin Panel tanpa harus restart PHP-FPM / edit .env manual.
     */
    public function saveSettings(array $input): array
    {
        $existing = [];
        if (Storage::disk('local')->exists(self::SETTINGS_FILE)) {
            $decoded = json_decode((string) Storage::disk('local')->get(self::SETTINGS_FILE), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        if (array_key_exists('qris_static', $input)) {
            $qris = trim((string) $input['qris_static']);
            if ($qris !== '' && !$this->isValidQris($qris)) {
                throw new InvalidArgumentException('Payload QRIS statis tidak valid (harus diawali 000201 dan memiliki checksum CRC16 yang cocok).');
            }
            $existing['qris_static'] = $qris;
        }

        if (array_key_exists('token', $input) && trim((string) $input['token']) !== '') {
            $existing['token'] = trim((string) $input['token']);
        }

        if (array_key_exists('merchant_id', $input) && (int) $input['merchant_id'] > 0) {
            $existing['merchant_id'] = (int) $input['merchant_id'];
        }

        if (array_key_exists('store_id', $input) && (int) $input['store_id'] > 0) {
            $existing['store_id'] = (int) $input['store_id'];
        }

        if (array_key_exists('detector_url', $input)) {
            $existing['detector_url'] = rtrim(trim((string) $input['detector_url']), '/');
        }

        if (array_key_exists('detector_api_key', $input)) {
            $existing['detector_api_key'] = trim((string) $input['detector_api_key']);
        }

        if (array_key_exists('expires_minutes', $input) && (int) $input['expires_minutes'] >= 5) {
            $existing['expires_minutes'] = min(120, (int) $input['expires_minutes']);
        }

        $existing['updated_at'] = now()->toIso8601String();

        Storage::disk('local')->put(
            self::SETTINGS_FILE,
            json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
        );

        if (!empty($existing['token']) && !app()->runningUnitTests()) {
            $this->syncDetectorEnvToken((string) $existing['token']);
        }

        Cache::forget('shopeepay:tx_snapshot');
        Cache::forget('shopeepay:session_health');

        return $this->getSettings();
    }

    public function hasValidStaticQris(): bool
    {
        $settings = $this->getSettings();
        return $settings['qris_static'] !== '' && $this->isValidQris($settings['qris_static']);
    }

    public function isDetectorConfigured(): bool
    {
        $s = $this->getSettings();
        if ($s['detector_url'] !== '' && $s['detector_api_key'] !== '') {
            return true;
        }

        return $s['token'] !== '' && $s['merchant_id'] > 0 && $s['store_id'] > 0;
    }

    /**
     * CRC16/CCITT-FALSE (poly 0x1021, init 0xFFFF) sesuai standar EMVCo / QRIS Indonesia & lib/qris.js.
     */
    public function crc16(string $text): string
    {
        $crc = 0xFFFF;
        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $crc ^= (ord($text[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * Pecah payload EMVCo QRIS menjadi daftar TLV tingkat atas: [['id' => '00', 'value' => '01'], ...].
     *
     * @return array<int, array{id: string, value: string}>
     */
    public function parseTlv(string $payload): array
    {
        $fields = [];
        $i = 0;
        $totalLen = strlen($payload);

        while ($i < $totalLen) {
            if ($i + 4 > $totalLen) {
                throw new InvalidArgumentException("Payload QRIS rusak di posisi {$i}.");
            }

            $id = substr($payload, $i, 2);
            $lenStr = substr($payload, $i + 2, 2);

            if (!ctype_digit($id) || !ctype_digit($lenStr)) {
                throw new InvalidArgumentException("Payload QRIS rusak di posisi {$i}.");
            }

            $len = (int) $lenStr;
            if ($i + 4 + $len > $totalLen) {
                throw new InvalidArgumentException("Payload QRIS rusak di posisi {$i}.");
            }

            $fields[] = [
                'id' => $id,
                'value' => substr($payload, $i + 4, $len),
            ];

            $i += 4 + $len;
        }

        return $fields;
    }

    public function encodeTlv(string $id, string $value): string
    {
        return $id . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    /**
     * Validasi format TLV EMVCo QRIS & kecocokan CRC16 di ujung tag 63.
     */
    public function isValidQris(string $payload): bool
    {
        $p = trim($payload);

        if (!str_starts_with($p, '000201') || !preg_match('/6304[0-9A-F]{4}$/i', $p)) {
            return false;
        }

        try {
            $this->parseTlv($p);
        } catch (\Throwable) {
            return false;
        }

        return $this->crc16(substr($p, 0, -4)) === strtoupper(substr($p, -4));
    }

    public function extractMerchantName(string $payload): ?string
    {
        if (!$this->isValidQris($payload)) {
            return null;
        }

        foreach ($this->parseTlv(trim($payload)) as $field) {
            if ($field['id'] === '59') {
                return $field['value'];
            }
        }

        return null;
    }

    public function extractMerchantCity(string $payload): ?string
    {
        if (!$this->isValidQris($payload)) {
            return null;
        }

        foreach ($this->parseTlv(trim($payload)) as $field) {
            if ($field['id'] === '60') {
                return $field['value'];
            }
        }

        return null;
    }

    /**
     * Ubah QRIS Statis toko menjadi QRIS Dinamis dengan nominal terkunci (identik dengan lib/qris.js).
     * - Tag 01 diubah dari "11" (statis) menjadi "12" (dinamis)
     * - Tag 54 diisi nominal rupiah (format "15123.00")
     * - Tag diurutkan berdasarkan ID numerik
     * - Tag 63 (CRC16) dihitung ulang
     */
    public function buildDynamicQris(string $staticPayload, int $amount): string
    {
        $original = trim($staticPayload);

        if (!$this->isValidQris($original)) {
            throw new InvalidArgumentException('Payload QRIS statis tidak valid (CRC tidak cocok atau formatnya rusak).');
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal QRIS wajib bilangan bulat rupiah lebih dari 0.');
        }

        $fields = array_values(array_filter(
            $this->parseTlv($original),
            fn (array $f): bool => $f['id'] !== '63' && $f['id'] !== '54',
        ));

        $foundPointOfInitiation = false;
        foreach ($fields as &$field) {
            if ($field['id'] === '01') {
                $field['value'] = '12';
                $foundPointOfInitiation = true;
                break;
            }
        }
        unset($field);

        if (!$foundPointOfInitiation) {
            $fields[] = ['id' => '01', 'value' => '12'];
        }

        $fields[] = [
            'id' => '54',
            'value' => number_format($amount, 2, '.', ''),
        ];

        usort($fields, fn (array $a, array $b): int => ((int) $a['id']) <=> ((int) $b['id']));

        $encodedParts = array_map(
            fn (array $f): string => $this->encodeTlv($f['id'], $f['value']),
            $fields,
        );

        $body = implode('', $encodedParts) . '6304';

        return $body . $this->crc16($body);
    }

    /**
     * Alokasikan kode unik (Rp 1..999) yang belum dipakai tagihan QRIS aktif lain
     * agar pencocokan nominal pembayaran di ShopeePay Partner 100% bebas bentrok.
     *
     * @return array{base_amount: int, unique_code: int, payable_amount: int}
     */
    public function allocateUniquePayableAmount(int $baseAmount, ?int $excludePaymentId = null): array
    {
        $baseAmount = max(1, $baseAmount);

        $recentPayments = Payment::query()
            ->whereIn('payment_method', ['qris', 'shopeepay'])
            ->where(function ($q) {
                $q->where(function ($pending) {
                    $pending->where('status', Payment::STATUS_PENDING)
                        ->where('created_at', '>=', now()->subMinutes(60));
                })->orWhere(function ($paid) {
                    $paid->where('status', Payment::STATUS_SUCCESS)
                        ->where('paid_at', '>=', now()->subMinutes(30));
                });
            })
            ->when($excludePaymentId !== null, fn ($q) => $q->where('id', '!=', $excludePaymentId))
            ->get(['id', 'amount', 'status', 'metadata', 'created_at']);

        $occupiedAmounts = [];
        $now = now();

        foreach ($recentPayments as $p) {
            $meta = is_array($p->metadata) ? $p->metadata : [];
            if ($p->status === Payment::STATUS_PENDING && !empty($meta['expires_at'])) {
                try {
                    if (Carbon::parse((string) $meta['expires_at'])->isPast()) {
                        continue;
                    }
                } catch (\Throwable) {
                    // lanjut
                }
            }

            $amt = (int) ($meta['qris_amount'] ?? round((float) $p->amount));
            if ($amt > 0) {
                $occupiedAmounts[$amt] = true;
            }
        }

        // Prioritaskan kode unik kecil (1..250) agar ramah di kantong pembeli, lalu fallback ke 251..999
        $smallPool = range(1, 250);
        shuffle($smallPool);
        $largePool = range(251, 999);
        shuffle($largePool);

        foreach (array_merge($smallPool, $largePool) as $code) {
            $candidate = $baseAmount + $code;
            if (!isset($occupiedAmounts[$candidate])) {
                return [
                    'base_amount' => $baseAmount,
                    'unique_code' => $code,
                    'payable_amount' => $candidate,
                ];
            }
        }

        throw new RuntimeException('Antrian kode unik QRIS untuk nominal ini sedang penuh. Silakan coba beberapa saat lagi.');
    }

    /**
     * Bangun data pembayaran QRIS Dinamis (nominal unik + payload EMVCo QRIS) untuk Order.
     */
    public function buildOrderQrisMetadata(Order $order, ?Payment $existingPayment = null): array
    {
        $settings = $this->getSettings();
        $baseAmount = max(1, (int) round((float) $order->final_amount));

        $existingMeta = is_array($existingPayment?->metadata) ? $existingPayment->metadata : [];
        $existingQrisAmount = (int) ($existingMeta['qris_amount'] ?? 0);
        $existingUniqueCode = (int) ($existingMeta['unique_code'] ?? 0);

        if ($existingQrisAmount > $baseAmount && $existingUniqueCode >= 1 && $existingUniqueCode <= 999) {
            $allocation = [
                'base_amount' => $baseAmount,
                'unique_code' => $existingUniqueCode,
                'payable_amount' => $existingQrisAmount,
            ];
        } else {
            $allocation = $this->allocateUniquePayableAmount($baseAmount, $existingPayment?->id);
        }

        $qrisPayload = null;
        $merchantName = null;
        $merchantCity = null;
        $qrisReady = false;
        $qrisWarning = null;

        if ($settings['qris_static'] !== '' && $this->isValidQris($settings['qris_static'])) {
            $qrisPayload = $this->buildDynamicQris($settings['qris_static'], $allocation['payable_amount']);
            $merchantName = $this->extractMerchantName($qrisPayload);
            $merchantCity = $this->extractMerchantCity($qrisPayload);
            $qrisReady = true;
        } else {
            $qrisWarning = 'QRIS statis toko belum dikonfigurasi di menu Admin -> QRIS ShopeePay.';
        }

        $createdUnix = $order->created_at ? $order->created_at->timestamp : time();
        $expiresAt = ($existingMeta['expires_at'] ?? null)
            ?: now()->addMinutes($settings['expires_minutes'])->toIso8601String();

        $displayMerchantName = trim((string) ($settings['display_name'] ?? 'TomSkyShop')) ?: ($merchantName ?: 'TomSkyShop');

        return [
            'gateway_driver' => 'shopeepay_qris',
            'base_amount' => $allocation['base_amount'],
            'unique_code' => $allocation['unique_code'],
            'qris_amount' => $allocation['payable_amount'],
            'qris_payload' => $qrisPayload,
            'qris_merchant_name' => $displayMerchantName,
            'qris_raw_merchant_name' => $merchantName,
            'qris_merchant_city' => $merchantCity,
            'qris_ready' => $qrisReady,
            'qris_warning' => $qrisWarning,
            'qris_since' => $createdUnix - 300, // Mundurkan 300 detik sesuai standar Shopee-Partner untuk toleransi jam server
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Jika order QRIS dibuat sebelum Admin mengisi QRIS_STATIC, lengkapi payload QRIS otomatis begitu QRIS_STATIC tersedia.
     */
    public function ensureOrderHasDynamicQris(Order $order): Order
    {
        $payment = $order->payment;
        if (
            !$payment
            || $order->payment_status !== Order::PAYMENT_STATUS_UNPAID
            || $order->status !== Order::STATUS_PENDING
            || !$this->isQrisMethod($order->payment_method)
        ) {
            return $order;
        }

        $meta = is_array($payment->metadata) ? $payment->metadata : [];
        if (!empty($meta['qris_payload']) || !$this->hasValidStaticQris()) {
            return $order;
        }

        $qrisMeta = $this->buildOrderQrisMetadata($order, $payment);
        $merged = array_merge($meta, $qrisMeta);

        $payment->update([
            'amount' => $qrisMeta['qris_amount'],
            'metadata' => $merged,
        ]);

        return $order->refresh()->load(['game', 'product', 'payment']);
    }

    /**
     * Parse format nominal ShopeePay Partner (contoh: "5.000" -> 5000, "15.123" -> 15123).
     */
    public function parseShopeeAmount(mixed $value): int
    {
        $cleaned = str_replace('.', '', (string) ($value ?? '0'));
        $cleaned = str_replace(',', '.', $cleaned);

        return (int) round((float) $cleaned);
    }

    /**
     * Verifikasi token sesi ShopeePay Partner & ambil ringkasan merchant/store (setara tools/cek-token.js).
     */
    public function verifyTokenAndFetchSummary(?string $overrideToken = null, int $days = 30): array
    {
        $settings = $this->getSettings();
        $token = trim((string) ($overrideToken ?? $settings['token']));

        if ($token === '') {
            return [
                'ok' => false,
                'error' => 'TOKEN_EMPTY',
                'message' => 'SHOPEEPAY_TOKEN belum diisi.',
            ];
        }

        $now = time();
        $startTime = $now - (max(1, $days) * 86400);

        $fetch = $this->requestPartnerTransactionList($token, $startTime, $now, 50);
        if (!$fetch['ok']) {
            return $fetch;
        }

        $list = $fetch['list'];
        $stores = [];
        $recent = [];

        foreach ($list as $tx) {
            $mId = (int) ($tx['merchantId'] ?? 0);
            $sId = (int) ($tx['storeId'] ?? 0);
            $key = "{$mId}:{$sId}";
            if (!isset($stores[$key])) {
                $stores[$key] = [
                    'merchant_id' => $mId,
                    'store_id' => $sId,
                    'merchant_name' => (string) ($tx['merchantName'] ?? ''),
                    'store_name' => (string) ($tx['storeName'] ?? ''),
                    'transactions_count' => 0,
                ];
            }
            $stores[$key]['transactions_count']++;
        }

        foreach (array_slice($list, 0, 8) as $tx) {
            $recent[] = [
                'transaction_id' => (string) ($tx['transactionId'] ?? ''),
                'amount' => $this->parseShopeeAmount($tx['amount'] ?? 0),
                'status' => (int) ($tx['status'] ?? 0),
                'store_name' => (string) ($tx['storeName'] ?? ''),
                'payment_method_name' => (string) ($tx['paymentMethodName'] ?? ''),
                'created_at' => !empty($tx['createTime'])
                    ? Carbon::createFromTimestamp((int) $tx['createTime'], 'Asia/Jakarta')->format('Y-m-d H:i:s')
                    : null,
            ];
        }

        Cache::put('shopeepay:session_health', [
            'valid' => true,
            'checked_at' => now()->toIso8601String(),
        ], now()->addMinutes(30));

        return [
            'ok' => true,
            'transactions_count' => count($list),
            'stores' => array_values($stores),
            'recent_transactions' => $recent,
        ];
    }

    /**
     * Cek apakah pembayaran QRIS untuk $order sudah masuk di ShopeePay Partner (mendukung mode Direct & mode Detector Node.js).
     * Mengembalikan ['paid' => true, 'reference' => 'SPP-...', 'transaction' => [...]] bila sudah lunas & berhasil di-claim secara atomik.
     */
    public function checkAndClaimOrderPayment(Order $order): array
    {
        $order->loadMissing(['payment']);
        $payment = $order->payment;

        if (
            !$payment
            || $order->payment_status !== Order::PAYMENT_STATUS_UNPAID
            || $order->status !== Order::STATUS_PENDING
            || !$this->isQrisMethod($order->payment_method)
        ) {
            return ['ok' => true, 'paid' => false, 'reason' => 'not_pending_qris'];
        }

        $meta = is_array($payment->metadata) ? $payment->metadata : [];
        $expectedAmount = (int) ($meta['qris_amount'] ?? round((float) $payment->amount));
        if ($expectedAmount <= 0) {
            return ['ok' => false, 'paid' => false, 'reason' => 'invalid_amount'];
        }

        // Auto-expire bila melewati batas waktu pembayaran QRIS dan belum ada uang masuk
        $isExpired = false;
        if (!empty($meta['expires_at'])) {
            try {
                $isExpired = Carbon::parse((string) $meta['expires_at'])->isPast();
            } catch (\Throwable) {
                $isExpired = false;
            }
        }

        $now = time();
        $defaultSince = ($order->created_at ? $order->created_at->timestamp : $now) - 300;
        $since = max($now - (7 * 86400), (int) ($meta['qris_since'] ?? $defaultSince));

        $settings = $this->getSettings();
        $envToken = trim((string) config('services.shopeepay.token', ''));
        $activeToken = $settings['token'] !== '' ? $settings['token'] : $envToken;

        // Mode 1: Jika user mengarahkan ke daemon Node.js eksternal (shopee-partner/detector/server.js di port 3002)
        $detectorRes = null;
        if ($settings['detector_url'] !== '' && $settings['detector_api_key'] !== '') {
            $detectorRes = $this->checkViaExternalDetector(
                $settings['detector_url'],
                $settings['detector_api_key'],
                $order->order_number,
                $expectedAmount,
                $since,
            );

            if ($detectorRes['paid'] ?? false) {
                return $detectorRes;
            }

            // Jika detector sehat & merespons sukses (belum ada pembayaran masuk), langsung selesai tanpa double-hit
            if ($detectorRes['ok'] ?? false) {
                if ($isExpired) {
                    return ['ok' => true, 'paid' => false, 'expired' => true];
                }

                return $detectorRes;
            }

            // Jika detector mati (DETECTOR_UNREACHABLE) ATAU token di /opt/shopeepay-detector/.env belum sempat di-sync (AUTH_EXPIRED),
            // otomatis fallback ke Mode 2 Direct Laravel bila SHOPEEPAY_TOKEN tersedia di Laravel.
            if ($activeToken === '') {
                return $detectorRes;
            }
        }

        // Mode 2 (Default & Fallback): Native Direct Mode dari Laravel ke ShopeePay Partner API dengan proteksi lock database ACID
        if ($activeToken === '') {
            return $detectorRes ?? ['ok' => false, 'paid' => false, 'error' => 'TOKEN_EMPTY'];
        }

        $snapshot = $this->getRecentPartnerTransactionsCached($activeToken, $since, $now);

        // Self-healing: bila token override lama di shopeepay_qris.json sudah AUTH_EXPIRED sedangkan .env punya token baru, coba token .env
        if (!$snapshot['ok'] && ($snapshot['error'] ?? '') === 'AUTH_EXPIRED' && $envToken !== '' && $envToken !== $activeToken) {
            $envSnapshot = $this->getRecentPartnerTransactionsCached($envToken, $since, $now);
            if ($envSnapshot['ok']) {
                $snapshot = $envSnapshot;
                $this->healStoredTokenOverride($envToken);
            }
        }

        if (!$snapshot['ok']) {
            // PENTING sesuai README Shopee-Partner: bila AUTH_EXPIRED / UPSTREAM_ERROR, JANGAN batalkan/expire order!
            return [
                'ok' => false,
                'paid' => false,
                'error' => $snapshot['error'] ?? 'UPSTREAM_ERROR',
                'message' => $snapshot['message'] ?? 'Gagal mengecek mutasi ShopeePay Partner.',
            ];
        }

        $merchantId = (int) $settings['merchant_id'];
        $storeId = (int) $settings['store_id'];

        $candidates = array_values(array_filter($snapshot['list'], function (array $tx) use ($merchantId, $storeId, $expectedAmount, $since, $now): bool {
            if ((int) ($tx['status'] ?? 0) !== 3) {
                return false;
            }
            if ($merchantId > 0 && (int) ($tx['merchantId'] ?? 0) !== $merchantId) {
                return false;
            }
            if ($storeId > 0 && (int) ($tx['storeId'] ?? 0) !== $storeId) {
                return false;
            }
            if ($this->parseShopeeAmount($tx['amount'] ?? 0) !== $expectedAmount) {
                return false;
            }

            $createTime = (int) ($tx['createTime'] ?? 0);

            return $createTime >= $since && $createTime <= ($now + 300);
        }));

        usort($candidates, fn (array $a, array $b): int => ((int) ($b['createTime'] ?? 0)) <=> ((int) ($a['createTime'] ?? 0)));

        if (!empty($candidates)) {
            $claimed = $this->claimCandidateTransactionAtomically($payment->id, $expectedAmount, $candidates);
            if ($claimed !== null) {
                return [
                    'ok' => true,
                    'paid' => true,
                    'reference' => $claimed['reference'],
                    'transaction' => $claimed['transaction'],
                ];
            }
        }

        if ($isExpired) {
            return ['ok' => true, 'paid' => false, 'expired' => true];
        }

        return ['ok' => true, 'paid' => false];
    }

    /**
     * Klaim transaksi ShopeePay secara atomik di database agar 1 transactionId tidak pernah dipakai oleh 2 order berbeda.
     */
    protected function claimCandidateTransactionAtomically(int $paymentId, int $expectedAmount, array $candidates): ?array
    {
        $lock = Cache::lock('shopeepay:claim_tx_lock', 10);

        try {
            $lock->block(5);

            return DB::transaction(function () use ($paymentId, $expectedAmount, $candidates): ?array {
                $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->first();
                if (!$payment) {
                    return null;
                }

                // Idempotency: bila sudah pernah mengklaim referensi SPP-* sebelumnya, kembalikan langsung
                if (!empty($payment->payment_reference) && str_starts_with($payment->payment_reference, 'SPP-')) {
                    return [
                        'reference' => $payment->payment_reference,
                        'transaction' => $payment->metadata['shopeepay_tx'] ?? null,
                    ];
                }

                foreach ($candidates as $tx) {
                    $txId = trim((string) ($tx['transactionId'] ?? ''));
                    if ($txId === '') {
                        continue;
                    }

                    $ref = 'SPP-' . $txId;

                    $alreadyClaimed = Payment::query()
                        ->where('payment_reference', $ref)
                        ->where('id', '!=', $payment->id)
                        ->lockForUpdate()
                        ->exists();

                    if ($alreadyClaimed) {
                        continue;
                    }

                    $safeTx = [
                        'transactionId' => $txId,
                        'externalTransactionId' => isset($tx['externalTransactionId']) ? (string) $tx['externalTransactionId'] : null,
                        'displayTransactionId' => isset($tx['displayTransactionId']) ? (string) $tx['displayTransactionId'] : null,
                        'amount' => $expectedAmount,
                        'createTime' => (int) ($tx['createTime'] ?? 0),
                        'status' => (int) ($tx['status'] ?? 0),
                        'paymentMethodName' => isset($tx['paymentMethodName']) ? (string) $tx['paymentMethodName'] : null,
                    ];

                    $meta = is_array($payment->metadata) ? $payment->metadata : [];
                    $meta['shopeepay_tx'] = $safeTx;
                    $meta['claimed_at'] = now()->toIso8601String();

                    $payment->update([
                        'payment_reference' => $ref,
                        'metadata' => $meta,
                    ]);

                    Log::info('ShopeePay QRIS transaction claimed', [
                        'payment_id' => $payment->id,
                        'order_id' => $payment->order_id,
                        'amount' => $expectedAmount,
                        'reference' => $ref,
                    ]);

                    return [
                        'reference' => $ref,
                        'transaction' => $safeTx,
                    ];
                }

                return null;
            });
        } catch (\Throwable $e) {
            Log::error('Gagal mengklaim transaksi ShopeePay QRIS', ['message' => $e->getMessage()]);
            return null;
        } finally {
            optional($lock)->release();
        }
    }

    protected function checkViaExternalDetector(
        string $detectorUrl,
        string $apiKey,
        string $invoiceId,
        int $amount,
        int $since,
    ): array {
        try {
            $res = Http::timeout(15)
                ->withHeaders(['X-Api-Key' => $apiKey, 'Accept' => 'application/json'])
                ->get($detectorUrl . '/check-payment', [
                    'invoice_id' => $invoiceId,
                    'amount' => $amount,
                    'since' => $since,
                ]);

            $body = $res->json();

            if ($res->status() === 503 && ($body['error'] ?? '') === 'AUTH_EXPIRED') {
                Cache::put('shopeepay:session_health', [
                    'valid' => false,
                    'error' => 'AUTH_EXPIRED',
                    'checked_at' => now()->toIso8601String(),
                ], now()->addMinutes(30));

                return [
                    'ok' => false,
                    'paid' => false,
                    'error' => 'AUTH_EXPIRED',
                    'message' => 'Sesi ShopeePay Partner kedaluwarsa, perlu perbarui token.',
                ];
            }

            if (!$res->successful() || !is_array($body) || ($body['success'] ?? false) !== true) {
                return [
                    'ok' => false,
                    'paid' => false,
                    'error' => $body['error'] ?? ('HTTP_' . $res->status()),
                ];
            }

            if (($body['paid'] ?? false) === true) {
                $tx = is_array($body['transaction'] ?? null) ? $body['transaction'] : [];
                $txId = trim((string) ($tx['transactionId'] ?? ''));

                return [
                    'ok' => true,
                    'paid' => true,
                    'reference' => $txId !== '' ? ('SPP-' . $txId) : ('SPP-' . $invoiceId),
                    'transaction' => $tx,
                ];
            }

            return ['ok' => true, 'paid' => false];
        } catch (\Throwable $e) {
            Log::warning('Gagal menghubungi ShopeePay external detector', ['message' => $e->getMessage()]);
            return [
                'ok' => false,
                'paid' => false,
                'error' => 'DETECTOR_UNREACHABLE',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Ambil daftar transaksi terbaru ShopeePay Partner dengan cache singkat 4 detik
     * agar banyak pembeli yang sedang polling bersamaan tidak membanjiri endpoint ShopeePay.
     */
    protected function getRecentPartnerTransactionsCached(string $token, int $since, int $now): array
    {
        $windowStart = min($since, $now - 86400);
        $cacheKey = 'shopeepay:tx_snapshot:' . md5($token);

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ($cached['window_start'] ?? PHP_INT_MAX) <= $since) {
            return $cached['result'];
        }

        $result = $this->requestPartnerTransactionList($token, $windowStart, $now, 50);
        if ($result['ok']) {
            Cache::put($cacheKey, [
                'window_start' => $windowStart,
                'result' => $result,
            ], now()->addSeconds(4));

            Cache::put('shopeepay:session_health', [
                'valid' => true,
                'checked_at' => now()->toIso8601String(),
            ], now()->addMinutes(30));
        } elseif (($result['error'] ?? '') === 'AUTH_EXPIRED') {
            Cache::put('shopeepay:session_health', [
                'valid' => false,
                'error' => 'AUTH_EXPIRED',
                'checked_at' => now()->toIso8601String(),
            ], now()->addMinutes(30));
        }

        return $result;
    }

    /**
     * Request HTTP langsung ke endpoint get-transaction-list ShopeePay Partner Web (persis seperti detector/server.js).
     */
    protected function requestPartnerTransactionList(string $token, int $startTime, int $endTime, int $pageSize = 50): array
    {
        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'Origin' => 'https://partner.shopee.co.id',
                    'Referer' => 'https://partner.shopee.co.id/',
                    'X-Merchant-Language' => 'id',
                    'X-Merchant-Timezone' => 'Asia/Jakarta',
                    'X-Merchant-Token' => $token,
                ])
                ->post(self::PARTNER_TX_LIST_URL, [
                    'data' => [
                        'metadata' => [
                            'language' => 'id',
                            'timezone' => 'Asia/Jakarta',
                            'token' => $token,
                        ],
                        'pageSize' => $pageSize,
                        'next_position' => '',
                        'filter' => [
                            'startTime' => $startTime,
                            'endTime' => $endTime,
                            'serviceList' => [1, 3],
                        ],
                        'sorter' => [
                            'field' => 'createTime',
                            'order' => 'descend',
                        ],
                    ],
                ]);

            $data = $response->json();

            if ($response->successful() && is_array($data) && ($data['code'] ?? -1) === 0) {
                $list = is_array($data['data']['list'] ?? null) ? $data['data']['list'] : [];

                return [
                    'ok' => true,
                    'list' => $list,
                ];
            }

            if ($this->isPartnerAuthError($response->status(), $data)) {
                Log::warning('ShopeePay Partner token tidak valid atau kedaluwarsa (AUTH_EXPIRED)', [
                    'status' => $response->status(),
                    'code' => is_array($data) ? ($data['code'] ?? null) : null,
                    'msg' => is_array($data) ? ($data['msg'] ?? null) : null,
                ]);
                return [
                    'ok' => false,
                    'error' => 'AUTH_EXPIRED',
                    'message' => 'Token sesi ShopeePay Partner tidak valid atau sudah kedaluwarsa. Perbarui token dari partner.shopee.co.id.',
                ];
            }

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'error' => 'UPSTREAM_ERROR',
                    'message' => 'ShopeePay Partner HTTP ' . $response->status(),
                ];
            }

            return [
                'ok' => false,
                'error' => 'UPSTREAM_ERROR',
                'message' => 'ShopeePay Partner API error: ' . (is_array($data) ? ($data['msg'] ?? ($data['code'] ?? 'unknown')) : 'unknown'),
            ];
        } catch (\Throwable $e) {
            Log::warning('Gagal menghubungi ShopeePay Partner API', ['message' => $e->getMessage()]);
            return [
                'ok' => false,
                'error' => 'UPSTREAM_ERROR',
                'message' => $e->getMessage(),
            ];
        }
    }

    protected function isPartnerAuthError(int $httpStatus, mixed $data): bool
    {
        if ($httpStatus >= 200 && $httpStatus < 300 && is_array($data) && ($data['code'] ?? -1) === 0) {
            return false;
        }

        if (in_array($httpStatus, [401, 403], true)) {
            return true;
        }

        if (!is_array($data)) {
            return false;
        }

        $errCode = (int) ($data['code'] ?? 0);
        if (in_array($errCode, [401, 403, 10001, 10002, 10003, 19], true)) {
            return true;
        }

        $text = strtolower(trim(((string) ($data['msg'] ?? '')) . ' ' . ((string) ($data['error'] ?? '')) . ' ' . ((string) ($data['message'] ?? ''))));
        if ($text === '') {
            return false;
        }

        foreach (['token', 'session', 'login', 'auth', 'unauthorized', 'expired'] as $kw) {
            if (str_contains($text, $kw)) {
                return true;
            }
        }

        return false;
    }

    protected function healStoredTokenOverride(string $freshEnvToken): void
    {
        try {
            if (!Storage::disk('local')->exists(self::SETTINGS_FILE)) {
                return;
            }
            $decoded = json_decode((string) Storage::disk('local')->get(self::SETTINGS_FILE), true);
            if (!is_array($decoded) || empty($decoded['token'])) {
                return;
            }
            $decoded['token'] = $freshEnvToken;
            $decoded['updated_at'] = now()->toIso8601String();
            Storage::disk('local')->put(
                self::SETTINGS_FILE,
                json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
            );
        } catch (\Throwable) {
            // abaikan kegagalan tulis non-kritis
        }
    }

    protected function syncDetectorEnvToken(string $token): void
    {
        $candidates = [
            base_path('shopee-partner/detector/.env'),
            '/opt/shopeepay-detector/.env',
        ];

        foreach ($candidates as $envPath) {
            try {
                if (!is_file($envPath) || !is_writable($envPath)) {
                    continue;
                }
                $contents = (string) file_get_contents($envPath);
                if (preg_match('/^SHOPEEPAY_TOKEN=.*$/m', $contents)) {
                    $updated = (string) preg_replace('/^SHOPEEPAY_TOKEN=.*$/m', 'SHOPEEPAY_TOKEN=' . $token, $contents);
                } else {
                    $updated = rtrim($contents) . "\nSHOPEEPAY_TOKEN=" . $token . "\n";
                }
                file_put_contents($envPath, $updated);
            } catch (\Throwable) {
                // abaikan bila permission terbatas
            }
        }
    }
}
