<?php

namespace App\Services;

use App\Models\AppConfig;
use App\Models\AuditLog;
use App\Models\Buyer;
use App\Models\MembershipRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MembershipService
{
    public const CACHE_KEY_CONFIG = 'app_config:membership_config';
    public const CACHE_KEY_DISABLED_PAYMENTS = 'app_config:membership_disabled_payments';

    public const ALLOWED_PAYMENT_METHODS = [
        'SALDO_BUYER',
        'QRIS',
        'BCA',
        'BRI',
        'MANDIRI',
        'BNI',
        'EWALLET',
    ];

    public function __construct(
        protected WalletService $wallet,
        protected FonnteService $fonnte,
    ) {
    }

    /**
     * Ambil konfigurasi tier dinamis dari AppConfig (dengan cache & fallback aman).
     *
     * @return array<string, array{name: string, discountPercent: float, price: int}>
     */
    public function getMembershipConfig(): array
    {
        $defaults = AppConfig::defaultMembershipConfig();

        try {
            $stored = Cache::remember(self::CACHE_KEY_CONFIG, now()->addMinutes(10), function () {
                $row = AppConfig::query()
                    ->where('key', AppConfig::KEY_MEMBERSHIP_CONFIG)
                    ->first();

                return is_array($row?->value) ? $row->value : null;
            });
        } catch (\Throwable) {
            $stored = null;
        }

        $normalized = [];
        foreach (Buyer::UPGRADEABLE_TIERS as $tier) {
            $raw = is_array($stored[$tier] ?? null) ? $stored[$tier] : [];
            $def = $defaults[$tier];

            $normalized[$tier] = [
                'name' => trim((string) ($raw['name'] ?? $def['name'])) ?: $def['name'],
                'discountPercent' => max(0.0, min(50.0, (float) ($raw['discountPercent'] ?? $def['discountPercent']))),
                'price' => max(1000, (int) round((float) ($raw['price'] ?? $def['price']))),
            ];
        }

        return $normalized;
    }

    /**
     * @return array<int, string>
     */
    public function getDisabledPayments(): array
    {
        try {
            $stored = Cache::remember(self::CACHE_KEY_DISABLED_PAYMENTS, now()->addMinutes(10), function () {
                $row = AppConfig::query()
                    ->where('key', AppConfig::KEY_MEMBERSHIP_DISABLED_PAYMENTS)
                    ->first();

                return is_array($row?->value) ? $row->value : [];
            });
        } catch (\Throwable) {
            $stored = [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($item) => strtoupper(trim((string) $item)),
            is_array($stored) ? $stored : [],
        ))));
    }

    public function clearConfigCache(): void
    {
        Cache::forget(self::CACHE_KEY_CONFIG);
        Cache::forget(self::CACHE_KEY_DISABLED_PAYMENTS);
    }

    public function getTierDisplayName(?string $tier, ?array $config = null): string
    {
        $clean = strtolower(trim((string) $tier));
        if ($clean === '' || $clean === Buyer::TIER_REGULAR) {
            return 'Reguler';
        }

        $cfg = $config ?? $this->getMembershipConfig();

        return $cfg[$clean]['name'] ?? ucfirst($clean);
    }

    /**
     * Flow C.1: Ambil persentase diskon berdasarkan tier buyer saat ini.
     */
    public function getBuyerMembershipDiscount(?Buyer $buyer, ?array $config = null): float
    {
        if (!$buyer) {
            return 0.0;
        }

        $tier = strtolower(trim((string) $buyer->membership_tier));
        if ($tier === '' || $tier === Buyer::TIER_REGULAR) {
            return 0.0;
        }

        $cfg = $config ?? $this->getMembershipConfig();

        return (float) ($cfg[$tier]['discountPercent'] ?? 0.0);
    }

    /**
     * Flow C.2 & C.3: Hitung harga jual produk otomatis untuk tier tertentu
     * lengkap dengan Proteksi Margin Floor (Anti Rugi: sellPrice >= basePrice + 1).
     *
     * @return array{
     *   tier: string,
     *   tier_name: string,
     *   discount_percent: float,
     *   regular_price: int,
     *   member_price: int,
     *   savings: int,
     *   cost_price: int,
     *   margin_floor_applied: bool
     * }
     */
    public function calculateProductPricing(
        Product $product,
        ?string $tier = Buyer::TIER_REGULAR,
        ?array $config = null,
    ): array {
        $cfg = $config ?? $this->getMembershipConfig();
        $cleanTier = strtolower(trim((string) ($tier ?: Buyer::TIER_REGULAR)));
        if (!in_array($cleanTier, Buyer::VALID_TIERS, true)) {
            $cleanTier = Buyer::TIER_REGULAR;
        }

        $regularPrice = max(0, (int) round((float) $product->getEffectivePrice()));
        $costPrice = max(0, (int) ceil((float) ($product->digiflazz_base_price ?? 0)));

        if ($costPrice > 0 && $regularPrice > 0 && $regularPrice <= $costPrice) {
            $regularPrice = $costPrice + 1;
        }

        $discountPct = $cleanTier === Buyer::TIER_REGULAR
            ? 0.0
            : (float) ($cfg[$cleanTier]['discountPercent'] ?? 0.0);

        $sellPrice = $regularPrice;
        if ($discountPct > 0 && $regularPrice > 0) {
            $sellPrice = (int) round($regularPrice * (1 - ($discountPct / 100)));
        }

        // Proteksi Margin Floor (Anti Rugi): tidak pernah <= harga modal Digiflazz
        $marginFloorApplied = false;
        if ($costPrice > 0 && $sellPrice <= $costPrice) {
            $sellPrice = $costPrice + 1;
            $marginFloorApplied = $discountPct > 0;
        }

        if ($regularPrice > 0 && $sellPrice > $regularPrice) {
            $sellPrice = $regularPrice;
        }

        return [
            'tier' => $cleanTier,
            'tier_name' => $this->getTierDisplayName($cleanTier, $cfg),
            'discount_percent' => $discountPct,
            'regular_price' => $regularPrice,
            'member_price' => $sellPrice,
            'savings' => max(0, $regularPrice - $sellPrice),
            'cost_price' => $costPrice,
            'margin_floor_applied' => $marginFloorApplied,
        ];
    }

    /**
     * Hitung perbandingan harga seluruh tier sekaligus untuk Halaman Daftar Harga (/price-table).
     *
     * @return array{regular: int, tom: int, tomtom: int, tomtomtom: int}
     */
    public function calculateAllTierPrices(Product $product, ?array $config = null): array
    {
        $cfg = $config ?? $this->getMembershipConfig();

        return [
            Buyer::TIER_REGULAR => $this->calculateProductPricing($product, Buyer::TIER_REGULAR, $cfg)['member_price'],
            Buyer::TIER_TOM => $this->calculateProductPricing($product, Buyer::TIER_TOM, $cfg)['member_price'],
            Buyer::TIER_TOMTOM => $this->calculateProductPricing($product, Buyer::TIER_TOMTOM, $cfg)['member_price'],
            Buyer::TIER_TOMTOMTOM => $this->calculateProductPricing($product, Buyer::TIER_TOMTOMTOM, $cfg)['member_price'],
        ];
    }

    /**
     * Flow A.1: Pengaturan Harga & Persentase Potongan Tier + disabledPayments oleh Admin.
     */
    public function updateMembershipConfig(
        array $tiersInput,
        array $disabledPaymentsInput,
        User $admin,
        ?string $ip = null,
        ?string $userAgent = null,
    ): array {
        $oldConfig = $this->getMembershipConfig();
        $oldDisabled = $this->getDisabledPayments();

        $newConfig = [];
        foreach (Buyer::UPGRADEABLE_TIERS as $tier) {
            $row = is_array($tiersInput[$tier] ?? null) ? $tiersInput[$tier] : [];
            $name = trim((string) ($row['name'] ?? $oldConfig[$tier]['name']));
            $discountPercent = (float) ($row['discountPercent'] ?? $oldConfig[$tier]['discountPercent']);
            $price = (int) round((float) ($row['price'] ?? $oldConfig[$tier]['price']));

            if ($name === '') {
                throw ValidationException::withMessages([
                    "tiers.{$tier}.name" => "Nama untuk tier {$tier} wajib diisi.",
                ]);
            }
            if ($discountPercent < 0 || $discountPercent > 50) {
                throw ValidationException::withMessages([
                    "tiers.{$tier}.discountPercent" => 'Persentase diskon tier harus antara 0% hingga 50%.',
                ]);
            }
            if ($price < 1000) {
                throw ValidationException::withMessages([
                    "tiers.{$tier}.price" => 'Harga upgrade tier minimal Rp1.000 (rupiah bulat).',
                ]);
            }

            $newConfig[$tier] = [
                'name' => $name,
                'discountPercent' => $discountPercent,
                'price' => $price,
            ];
        }

        $newDisabled = array_values(array_intersect(
            self::ALLOWED_PAYMENT_METHODS,
            array_map(fn ($m) => strtoupper(trim((string) $m)), $disabledPaymentsInput),
        ));

        DB::transaction(function () use ($newConfig, $newDisabled, $oldConfig, $oldDisabled, $admin, $ip, $userAgent) {
            AppConfig::updateOrCreate(
                ['key' => AppConfig::KEY_MEMBERSHIP_CONFIG],
                [
                    'value' => $newConfig,
                    'updated_by' => $admin->id,
                ],
            );

            AppConfig::updateOrCreate(
                ['key' => AppConfig::KEY_MEMBERSHIP_DISABLED_PAYMENTS],
                [
                    'value' => $newDisabled,
                    'updated_by' => $admin->id,
                ],
            );

            AuditLog::create([
                'actor_user_id' => $admin->id,
                'buyer_id' => null,
                'action' => 'MEMBERSHIP_CONFIG_UPDATED',
                'target_type' => 'app_config',
                'target_id' => null,
                'reason' => 'Pembaruan konfigurasi tier Membership & metode pembayaran oleh Admin',
                'old_values' => [
                    'membership_config' => $oldConfig,
                    'disabled_payments' => $oldDisabled,
                ],
                'new_values' => [
                    'membership_config' => $newConfig,
                    'disabled_payments' => $newDisabled,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);
        });

        $this->clearConfigCache();

        return [
            'membership_config' => $newConfig,
            'disabled_payments' => $newDisabled,
        ];
    }

    /**
     * Flow A.2: Edit Tier Member Secara Manual oleh Admin.
     */
    public function adminUpdateBuyerTier(
        Buyer $buyer,
        string $targetTier,
        User $admin,
        ?string $reason = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Buyer {
        $cleanTier = strtolower(trim($targetTier));
        if (!in_array($cleanTier, Buyer::VALID_TIERS, true)) {
            throw ValidationException::withMessages([
                'membership_tier' => 'Tier membership tidak valid.',
            ]);
        }

        return DB::transaction(function () use ($buyer, $cleanTier, $admin, $reason, $ip, $userAgent): Buyer {
            $lockedBuyer = Buyer::query()->whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            $oldTier = $lockedBuyer->membership_tier ?: Buyer::TIER_REGULAR;

            $lockedBuyer->update([
                'membership_tier' => $cleanTier,
                'membership_updated_at' => now(),
            ]);

            AuditLog::create([
                'actor_user_id' => $admin->id,
                'buyer_id' => $lockedBuyer->id,
                'action' => 'ADMIN_BUYER_TIER_UPDATED',
                'target_type' => 'buyer',
                'target_id' => $lockedBuyer->id,
                'amount' => null,
                'balance_before' => (int) $lockedBuyer->balance,
                'balance_after' => (int) $lockedBuyer->balance,
                'reason' => trim((string) ($reason ?: "Perubahan manual tier {$oldTier} -> {$cleanTier} oleh Admin")),
                'old_values' => ['membership_tier' => $oldTier],
                'new_values' => ['membership_tier' => $cleanTier],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            return $lockedBuyer->fresh() ?? $lockedBuyer;
        });
    }

    /**
     * Flow B: Upgrade Membership oleh Buyer (Opsi 1: SALDO_BUYER atomik instan, Opsi 2: Transfer/QRIS Pending + WA Admin).
     */
    public function upgradeMembership(
        Buyer $buyer,
        string $targetTier,
        string $paymentMethod,
        ?string $proofUrl = null,
        ?string $note = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): MembershipRequest {
        $cleanTier = strtolower(trim($targetTier));
        if (!in_array($cleanTier, Buyer::UPGRADEABLE_TIERS, true)) {
            throw ValidationException::withMessages([
                'target_tier' => 'Pilihan paket tier Membership tidak valid.',
            ]);
        }

        $cleanPayment = strtoupper(trim($paymentMethod));
        if (!in_array($cleanPayment, self::ALLOWED_PAYMENT_METHODS, true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Metode pembayaran Membership tidak didukung.',
            ]);
        }

        $disabledPayments = $this->getDisabledPayments();
        if (in_array($cleanPayment, $disabledPayments, true)) {
            throw ValidationException::withMessages([
                'payment_method' => "Metode pembayaran {$cleanPayment} sedang dinonaktifkan sementara oleh Admin.",
            ]);
        }

        if (!$buyer->isActive()) {
            throw ValidationException::withMessages([
                'target_tier' => 'Akun buyer Anda sedang ditangguhkan.',
            ]);
        }

        // Anti-Inspect Element: selalu ambil harga tier murni dari AppConfig server
        $config = $this->getMembershipConfig();
        $tierConfig = $config[$cleanTier];
        $amount = (int) $tierConfig['price'];

        if ($cleanPayment === MembershipRequest::PAYMENT_SALDO_BUYER) {
            return DB::transaction(function () use (
                $buyer,
                $cleanTier,
                $tierConfig,
                $amount,
                $note,
                $ip,
                $userAgent,
            ): MembershipRequest {
                $lockedBuyer = Buyer::query()->whereKey($buyer->id)->lockForUpdate()->firstOrFail();
                $currentTier = $lockedBuyer->membership_tier ?: Buyer::TIER_REGULAR;

                if (Buyer::tierRank($cleanTier) <= Buyer::tierRank($currentTier)) {
                    throw ValidationException::withMessages([
                        'target_tier' => "Tier Anda saat ini ({$this->getTierDisplayName($currentTier)}) sudah setara atau lebih tinggi.",
                    ]);
                }

                $requestId = MembershipRequest::generateId();

                // Potong saldo buyer secara atomik (balance >= amount)
                $this->wallet->deductBuyerBalanceIfEnough(
                    buyerId: $lockedBuyer->id,
                    sellPrice: $amount,
                    idempotencyKey: "MEMBERSHIP_UPGRADE:{$requestId}",
                    description: "Upgrade Membership ke {$tierConfig['name']} ({$requestId})",
                    referenceType: 'membership_request',
                    referenceId: null,
                    actorUserId: $lockedBuyer->user_id,
                    ip: $ip,
                    userAgent: $userAgent,
                );

                $now = now();
                $lockedBuyer->update([
                    'membership_tier' => $cleanTier,
                    'membership_updated_at' => $now,
                ]);

                $membershipReq = MembershipRequest::create([
                    'id' => $requestId,
                    'buyer_id' => $lockedBuyer->id,
                    'buyer_username' => $lockedBuyer->email,
                    'buyer_name' => $lockedBuyer->name,
                    'current_tier' => $currentTier,
                    'target_tier' => $cleanTier,
                    'amount' => $amount,
                    'unique_code' => 0,
                    'final_amount' => $amount,
                    'payment_method' => MembershipRequest::PAYMENT_SALDO_BUYER,
                    'proof_url' => null,
                    'status' => MembershipRequest::STATUS_APPROVED,
                    'note' => $note ?: 'Upgrade instan via Saldo Wallet Buyer',
                    'processed_by' => null,
                    'processed_at' => $now,
                ]);

                $freshBuyer = $lockedBuyer->fresh();

                AuditLog::create([
                    'actor_user_id' => $lockedBuyer->user_id,
                    'buyer_id' => $lockedBuyer->id,
                    'action' => 'MEMBERSHIP_UPGRADED_WALLET',
                    'target_type' => 'buyer',
                    'target_id' => $lockedBuyer->id,
                    'amount' => -$amount,
                    'balance_before' => (int) ($freshBuyer->balance + $amount),
                    'balance_after' => (int) $freshBuyer->balance,
                    'reason' => "Upgrade instan Membership {$currentTier} -> {$cleanTier} ({$requestId})",
                    'old_values' => ['membership_tier' => $currentTier],
                    'new_values' => [
                        'membership_tier' => $cleanTier,
                        'membership_request_id' => $requestId,
                    ],
                    'ip_address' => $ip,
                    'user_agent' => $userAgent,
                    'created_at' => $now,
                ]);

                return $membershipReq;
            });
        }

        // Opsi 2: Pembayaran Transfer Manual / QRIS -> status Pending + Notif WA Admin
        $membershipReq = DB::transaction(function () use (
            $buyer,
            $cleanTier,
            $cleanPayment,
            $amount,
            $proofUrl,
            $note,
            $ip,
            $userAgent,
        ): MembershipRequest {
            $lockedBuyer = Buyer::query()->whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            $currentTier = $lockedBuyer->membership_tier ?: Buyer::TIER_REGULAR;

            if (Buyer::tierRank($cleanTier) <= Buyer::tierRank($currentTier)) {
                throw ValidationException::withMessages([
                    'target_tier' => "Tier Anda saat ini ({$this->getTierDisplayName($currentTier)}) sudah setara atau lebih tinggi.",
                ]);
            }

            $hasPending = MembershipRequest::query()
                ->where('buyer_id', $lockedBuyer->id)
                ->where('status', MembershipRequest::STATUS_PENDING)
                ->exists();

            if ($hasPending) {
                throw ValidationException::withMessages([
                    'target_tier' => 'Anda masih memiliki permintaan upgrade Membership berstatus Pending yang sedang menunggu verifikasi Admin.',
                ]);
            }

            $requestId = MembershipRequest::generateId();
            $uniqueCode = random_int(11, 499);
            $finalAmount = $amount + $uniqueCode;

            $created = MembershipRequest::create([
                'id' => $requestId,
                'buyer_id' => $lockedBuyer->id,
                'buyer_username' => $lockedBuyer->email,
                'buyer_name' => $lockedBuyer->name,
                'current_tier' => $currentTier,
                'target_tier' => $cleanTier,
                'amount' => $amount,
                'unique_code' => $uniqueCode,
                'final_amount' => $finalAmount,
                'payment_method' => $cleanPayment,
                'proof_url' => $proofUrl ? trim($proofUrl) : null,
                'status' => MembershipRequest::STATUS_PENDING,
                'note' => $note ? trim($note) : null,
            ]);

            AuditLog::create([
                'actor_user_id' => $lockedBuyer->user_id,
                'buyer_id' => $lockedBuyer->id,
                'action' => 'MEMBERSHIP_UPGRADE_REQUESTED',
                'target_type' => 'buyer',
                'target_id' => $lockedBuyer->id,
                'amount' => $finalAmount,
                'balance_before' => (int) $lockedBuyer->balance,
                'balance_after' => (int) $lockedBuyer->balance,
                'reason' => "Request upgrade Membership ke {$cleanTier} via {$cleanPayment} ({$requestId})",
                'new_values' => [
                    'membership_request_id' => $requestId,
                    'target_tier' => $cleanTier,
                    'final_amount' => $finalAmount,
                    'payment_method' => $cleanPayment,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            return $created;
        });

        // Kirim notifikasi WhatsApp Fonnte ke nomor Admin bila dikonfigurasi
        $adminPhone = trim((string) config('services.fonnte.admin_phone', ''));
        if ($adminPhone !== '') {
            $formattedAmount = number_format((int) $membershipReq->final_amount, 0, ',', '.');
            $adminMsg = implode("\n", [
                '[ADMIN] Request Upgrade Membership Baru!',
                "ID: {$membershipReq->id}",
                "Buyer: {$membershipReq->buyer_name} ({$membershipReq->buyer_username})",
                "Target Tier: {$tierConfig['name']}",
                "Metode: {$membershipReq->payment_method}",
                "Nominal Transfer: Rp{$formattedAmount}",
                'Silakan cek & verifikasi di menu Admin Membership TomSkyShop.',
            ]);
            $this->fonnte->sendMessage($adminPhone, $adminMsg);
        }

        return $membershipReq;
    }

    /**
     * Flow B.3: Verifikasi Admin (approve / reject) secara atomik anti-double-approve.
     */
    public function processMembershipRequestAction(
        string $requestId,
        string $action,
        User $admin,
        ?string $note = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): MembershipRequest {
        $cleanAction = strtolower(trim($action));
        if (!in_array($cleanAction, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages([
                'action' => 'Aksi verifikasi harus approve atau reject.',
            ]);
        }

        $processed = DB::transaction(function () use ($requestId, $cleanAction, $admin, $note, $ip, $userAgent): MembershipRequest {
            $req = MembershipRequest::query()
                ->where('id', $requestId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($req->status !== MembershipRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'membership_request' => "Permintaan {$req->id} sudah diproses sebelumnya ({$req->status}).",
                ]);
            }

            $now = now();
            $nextStatus = $cleanAction === 'approve'
                ? MembershipRequest::STATUS_APPROVED
                : MembershipRequest::STATUS_REJECTED;

            $affected = DB::table('membership_requests')
                ->where('id', $req->id)
                ->where('status', MembershipRequest::STATUS_PENDING)
                ->update([
                    'status' => $nextStatus,
                    'note' => $note !== null && trim($note) !== '' ? trim($note) : $req->note,
                    'processed_by' => $admin->id,
                    'processed_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($affected !== 1) {
                throw ValidationException::withMessages([
                    'membership_request' => 'Permintaan sudah diproses oleh request lain (anti double-approve).',
                ]);
            }

            $lockedBuyer = Buyer::query()->whereKey($req->buyer_id)->lockForUpdate()->firstOrFail();
            $oldTier = $lockedBuyer->membership_tier ?: Buyer::TIER_REGULAR;

            if ($cleanAction === 'approve') {
                $newTier = Buyer::tierRank($req->target_tier) > Buyer::tierRank($oldTier)
                    ? $req->target_tier
                    : $oldTier;

                $lockedBuyer->update([
                    'membership_tier' => $newTier,
                    'membership_updated_at' => $now,
                ]);

                AuditLog::create([
                    'actor_user_id' => $admin->id,
                    'buyer_id' => $lockedBuyer->id,
                    'action' => 'MEMBERSHIP_REQUEST_APPROVED',
                    'target_type' => 'buyer',
                    'target_id' => $lockedBuyer->id,
                    'amount' => (int) $req->final_amount,
                    'balance_before' => (int) $lockedBuyer->balance,
                    'balance_after' => (int) $lockedBuyer->balance,
                    'reason' => $note ?: "Approval upgrade Membership {$req->id} ke {$newTier}",
                    'old_values' => ['status' => MembershipRequest::STATUS_PENDING, 'membership_tier' => $oldTier],
                    'new_values' => ['status' => MembershipRequest::STATUS_APPROVED, 'membership_tier' => $newTier],
                    'ip_address' => $ip,
                    'user_agent' => $userAgent,
                    'created_at' => $now,
                ]);
            } else {
                AuditLog::create([
                    'actor_user_id' => $admin->id,
                    'buyer_id' => $lockedBuyer->id,
                    'action' => 'MEMBERSHIP_REQUEST_REJECTED',
                    'target_type' => 'buyer',
                    'target_id' => $lockedBuyer->id,
                    'amount' => 0,
                    'balance_before' => (int) $lockedBuyer->balance,
                    'balance_after' => (int) $lockedBuyer->balance,
                    'reason' => $note ?: "Penolakan request Membership {$req->id}",
                    'old_values' => ['status' => MembershipRequest::STATUS_PENDING],
                    'new_values' => ['status' => MembershipRequest::STATUS_REJECTED],
                    'ip_address' => $ip,
                    'user_agent' => $userAgent,
                    'created_at' => $now,
                ]);
            }

            return $req->fresh(['buyer']) ?? $req;
        });

        // Notifikasi WA ke Buyer bila upgrade disetujui
        if ($cleanAction === 'approve' && !empty($processed->buyer?->phone)) {
            $tierName = $this->getTierDisplayName($processed->target_tier);
            $discountPct = $this->getBuyerMembershipDiscount($processed->buyer);
            $this->fonnte->sendMessage(
                $processed->buyer->phone,
                implode("\n", [
                    "Selamat {$processed->buyer_name}! Upgrade Membership kamu telah DISETUJUI.",
                    "ID Request: {$processed->id}",
                    "Tier Aktif: {$tierName} (Diskon Otomatis {$discountPct}%)",
                    'Harga spesial member sekarang aktif otomatis di semua katalog & checkout TomSkyShop!',
                ]),
            );
        }

        return $processed;
    }
}
