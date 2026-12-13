<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Buyer;
use App\Models\Deposit;
use App\Models\DigiflazzDeposit;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WalletService
{
    public function __construct(
        protected DigiflazzService $digiflazz,
        protected TurnstileService $turnstile,
    ) {
    }

    /**
     * Flow A (Buyer): Buat request isi saldo manual (rupiah bulat + kode unik).
     */
    public function createManualDeposit(
        Buyer $buyer,
        int $amount,
        string $paymentMethod,
        ?string $senderName = null,
        ?string $proofUrl = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Deposit {
        $minDeposit = (int) config('services.wallet.min_deposit', 10000);
        $maxDeposit = (int) config('services.wallet.max_deposit', 10000000);

        if ($amount < $minDeposit || $amount > $maxDeposit) {
            throw ValidationException::withMessages([
                'amount' => sprintf(
                    'Nominal deposit harus antara Rp%s hingga Rp%s.',
                    number_format($minDeposit, 0, ',', '.'),
                    number_format($maxDeposit, 0, ',', '.'),
                ),
            ]);
        }

        if (!$buyer->isActive()) {
            throw ValidationException::withMessages([
                'amount' => 'Akun Wallet Anda sedang ditangguhkan.',
            ]);
        }

        return DB::transaction(function () use ($buyer, $amount, $paymentMethod, $senderName, $proofUrl, $ip, $userAgent): Deposit {
            $uniqueCode = random_int(11, 499);
            $finalAmount = $amount + $uniqueCode;

            $deposit = Deposit::create([
                'deposit_code' => Deposit::generateDepositCode(),
                'buyer_id' => $buyer->id,
                'amount' => $amount,
                'unique_code' => $uniqueCode,
                'final_amount' => $finalAmount,
                'payment_method' => strtoupper(trim($paymentMethod)),
                'sender_name' => $senderName ? trim($senderName) : null,
                'proof_url' => $proofUrl ? trim($proofUrl) : null,
                'status' => Deposit::STATUS_PENDING,
            ]);

            AuditLog::create([
                'actor_user_id' => $buyer->user_id,
                'buyer_id' => $buyer->id,
                'action' => 'DEPOSIT_REQUESTED',
                'target_type' => 'deposit',
                'target_id' => $deposit->id,
                'amount' => $finalAmount,
                'balance_before' => (int) $buyer->balance,
                'balance_after' => (int) $buyer->balance,
                'reason' => "Request isi saldo manual via {$deposit->payment_method}",
                'new_values' => [
                    'deposit_code' => $deposit->deposit_code,
                    'amount' => $amount,
                    'unique_code' => $uniqueCode,
                    'final_amount' => $finalAmount,
                    'payment_method' => $deposit->payment_method,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            return $deposit;
        });
    }

    /**
     * Flow A (Admin): Approval deposit manual dengan proteksi anti-double-credit atomik
     * + pengecekan snapshot saldo supplier via API Digiflazz cek-saldo.
     */
    public function approveManualDeposit(
        int $depositId,
        User $admin,
        ?string $adminNotes = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Deposit {
        // Panggil API Digiflazz cek-saldo di luar DB lock agar koneksi HTTP tidak menahan row lock
        $digiflazzSaldo = $this->digiflazz->getSaldoRupiah();

        return DB::transaction(function () use ($depositId, $admin, $adminNotes, $digiflazzSaldo, $ip, $userAgent): Deposit {
            $deposit = Deposit::query()
                ->whereKey($depositId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($deposit->status !== Deposit::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'deposit' => "Deposit {$deposit->deposit_code} sudah berstatus {$deposit->status} (anti double-credit).",
                ]);
            }

            $now = now();
            $affected = DB::table('deposits')
                ->where('id', $deposit->id)
                ->where('status', Deposit::STATUS_PENDING)
                ->update([
                    'status' => Deposit::STATUS_APPROVED,
                    'approved_by' => $admin->id,
                    'approved_at' => $now,
                    'digiflazz_saldo_snapshot' => $digiflazzSaldo,
                    'admin_notes' => $adminNotes ?: 'Disetujui oleh Admin',
                    'updated_at' => $now,
                ]);

            if ($affected !== 1) {
                throw ValidationException::withMessages([
                    'deposit' => 'Deposit sudah diproses oleh request lain (anti double-credit).',
                ]);
            }

            $buyer = Buyer::query()
                ->whereKey($deposit->buyer_id)
                ->lockForUpdate()
                ->firstOrFail();

            $creditAmount = (int) $deposit->final_amount;
            $balanceBefore = (int) $buyer->balance;
            $balanceAfter = $balanceBefore + $creditAmount;

            DB::table('buyers')
                ->where('id', $buyer->id)
                ->update([
                    'balance' => DB::raw('balance + ' . $creditAmount),
                    'updated_at' => $now,
                ]);

            $this->syncLegacyUserBalance($buyer->user_id, $balanceAfter);

            Transaction::create([
                'buyer_id' => $buyer->id,
                'user_id' => $buyer->user_id,
                'type' => Transaction::TYPE_DEPOSIT,
                'direction' => Transaction::DIRECTION_CREDIT,
                'amount' => $creditAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'flow_status' => Transaction::FLOW_COMPLETED,
                'idempotency_key' => "DEPOSIT_APPROVE:{$deposit->id}",
                'reference_type' => 'deposit',
                'reference_id' => $deposit->id,
                'description' => "Isi saldo disetujui ({$deposit->deposit_code})",
                'metadata' => [
                    'payment_method' => $deposit->payment_method,
                    'approved_by' => $admin->id,
                    'digiflazz_saldo_snapshot' => $digiflazzSaldo,
                ],
            ]);

            AuditLog::create([
                'actor_user_id' => $admin->id,
                'buyer_id' => $buyer->id,
                'action' => 'DEPOSIT_APPROVED',
                'target_type' => 'deposit',
                'target_id' => $deposit->id,
                'amount' => $creditAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reason' => $adminNotes ?: 'Approval isi saldo manual',
                'old_values' => ['status' => Deposit::STATUS_PENDING],
                'new_values' => [
                    'status' => Deposit::STATUS_APPROVED,
                    'digiflazz_saldo_snapshot' => $digiflazzSaldo,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => $now,
            ]);

            return $deposit->fresh(['buyer', 'approver']) ?? $deposit;
        });
    }

    /**
     * Flow A (Admin): Tolak deposit manual yang tidak valid.
     */
    public function rejectManualDeposit(
        int $depositId,
        User $admin,
        string $reason,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Deposit {
        return DB::transaction(function () use ($depositId, $admin, $reason, $ip, $userAgent): Deposit {
            $deposit = Deposit::query()
                ->whereKey($depositId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($deposit->status !== Deposit::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'deposit' => "Deposit {$deposit->deposit_code} sudah diproses ({$deposit->status}).",
                ]);
            }

            $now = now();
            $affected = DB::table('deposits')
                ->where('id', $deposit->id)
                ->where('status', Deposit::STATUS_PENDING)
                ->update([
                    'status' => Deposit::STATUS_REJECTED,
                    'approved_by' => $admin->id,
                    'rejected_at' => $now,
                    'admin_notes' => trim($reason),
                    'updated_at' => $now,
                ]);

            if ($affected !== 1) {
                throw ValidationException::withMessages([
                    'deposit' => 'Deposit sudah diproses oleh request lain.',
                ]);
            }

            $buyer = Buyer::find($deposit->buyer_id);

            AuditLog::create([
                'actor_user_id' => $admin->id,
                'buyer_id' => $deposit->buyer_id,
                'action' => 'DEPOSIT_REJECTED',
                'target_type' => 'deposit',
                'target_id' => $deposit->id,
                'amount' => 0,
                'balance_before' => $buyer ? (int) $buyer->balance : null,
                'balance_after' => $buyer ? (int) $buyer->balance : null,
                'reason' => trim($reason),
                'old_values' => ['status' => Deposit::STATUS_PENDING],
                'new_values' => ['status' => Deposit::STATUS_REJECTED],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => $now,
            ]);

            return $deposit->fresh(['buyer', 'approver']) ?? $deposit;
        });
    }

    /**
     * Flow A (Admin - Digiflazz Supplier): Request tiket deposit ke API Digiflazz (/v1/deposit).
     */
    public function requestDigiflazzDepositTicket(
        User $admin,
        int $amount,
        string $bank,
        string $ownerName,
        ?string $ip = null,
        ?string $userAgent = null,
    ): DigiflazzDeposit {
        $normalizedBank = strtoupper(trim($bank));
        if (!in_array($normalizedBank, ['BCA', 'MANDIRI', 'BRI', 'BNI'], true)) {
            throw ValidationException::withMessages([
                'bank' => 'Bank tiket deposit Digiflazz harus salah satu dari BCA, MANDIRI, BRI, atau BNI.',
            ]);
        }

        if ($amount < 200000) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal minimum tiket deposit Digiflazz adalah Rp200.000.',
            ]);
        }

        $response = $this->digiflazz->requestDeposit($amount, $normalizedBank, $ownerName);
        $payload = $response['data']['data'] ?? [];

        $rc = is_array($payload) ? (string) ($payload['rc'] ?? '') : '';
        $transferAmount = is_array($payload) && isset($payload['amount']) ? (int) $payload['amount'] : null;
        $notes = is_array($payload) && isset($payload['notes']) ? (string) $payload['notes'] : null;
        $isSuccess = $response['ok'] && ($rc === '00' || ($transferAmount !== null && $transferAmount > 0));

        $ticket = DigiflazzDeposit::create([
            'requested_by' => $admin->id,
            'bank' => $normalizedBank,
            'owner_name' => trim($ownerName),
            'requested_amount' => $amount,
            'transfer_amount' => $transferAmount,
            'notes' => $notes,
            'rc' => $rc !== '' ? $rc : null,
            'status' => $isSuccess ? DigiflazzDeposit::STATUS_REQUESTED : DigiflazzDeposit::STATUS_FAILED,
            'raw_response' => $response['data'] ?? ['raw' => $response['raw'] ?? null],
        ]);

        AuditLog::create([
            'actor_user_id' => $admin->id,
            'buyer_id' => null,
            'action' => 'DIGIFLAZZ_DEPOSIT_REQUESTED',
            'target_type' => 'digiflazz_deposit',
            'target_id' => $ticket->id,
            'amount' => $transferAmount ?? $amount,
            'reason' => "Request tiket deposit Digiflazz {$normalizedBank} a.n. {$ownerName}",
            'new_values' => [
                'bank' => $normalizedBank,
                'requested_amount' => $amount,
                'transfer_amount' => $transferAmount,
                'notes' => $notes,
                'rc' => $rc,
                'status' => $ticket->status,
            ],
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);

        if (!$isSuccess) {
            $errMsg = is_array($payload) && !empty($payload['message'])
                ? (string) $payload['message']
                : 'Gagal meminta tiket deposit ke API Digiflazz. Pastikan kredensial & whitelist IP Digiflazz aktif.';

            throw ValidationException::withMessages([
                'digiflazz' => $errMsg,
            ]);
        }

        return $ticket;
    }

    /**
     * Flow B: Redeem Gift Card dengan proteksi Cloudflare Turnstile, Rate-Limit 5x gagal, & Update Atomik.
     */
    public function redeemGiftCard(
        Buyer $buyer,
        string $rawCode,
        ?string $turnstileToken = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): GiftCard {
        $maxAttempts = max(1, (int) config('services.wallet.gift_card_max_attempts', 5));
        $lockMinutes = max(1, (int) config('services.wallet.gift_card_lock_minutes', 15));
        $buyerRateKey = "giftcard:fail:buyer:{$buyer->id}";
        $ipRateKey = 'giftcard:fail:ip:' . ($ip ?: 'unknown');

        $buyer->refresh();
        if (
            $buyer->isGiftCardLocked()
            || RateLimiter::tooManyAttempts($buyerRateKey, $maxAttempts)
            || RateLimiter::tooManyAttempts($ipRateKey, $maxAttempts)
        ) {
            throw ValidationException::withMessages([
                'code' => "Terlalu banyak percobaan gagal ({$maxAttempts}x). Klaim Gift Card dikunci sementara selama {$lockMinutes} menit.",
            ])->status(429);
        }

        if (!$this->turnstile->verify($turnstileToken, $ip)) {
            throw ValidationException::withMessages([
                'cf_turnstile_response' => 'Verifikasi Captcha / Cloudflare Turnstile tidak valid. Silakan coba lagi.',
            ]);
        }

        if (!$buyer->isActive()) {
            throw ValidationException::withMessages([
                'code' => 'Akun Wallet Anda sedang ditangguhkan.',
            ]);
        }

        $code = strtoupper(trim($rawCode));
        $failureMessage = null;

        $redeemedCard = DB::transaction(function () use ($buyer, $code, $ip, $userAgent, &$failureMessage): ?GiftCard {
            $giftCard = GiftCard::query()
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            if (!$giftCard) {
                $failureMessage = 'Kode Gift Card tidak ditemukan.';
                return null;
            }

            if ($giftCard->status !== GiftCard::STATUS_ACTIVE || $giftCard->redeemed_by_buyer_id !== null) {
                $failureMessage = 'Kode Gift Card sudah pernah diklaim atau tidak aktif.';
                return null;
            }

            if ($giftCard->expires_at !== null && $giftCard->expires_at->isPast()) {
                $giftCard->update(['status' => GiftCard::STATUS_EXPIRED]);
                $failureMessage = 'Kode Gift Card sudah kedaluwarsa.';
                return null;
            }

            $now = now();
            $claimed = DB::table('gift_cards')
                ->where('id', $giftCard->id)
                ->where('status', GiftCard::STATUS_ACTIVE)
                ->whereNull('redeemed_by_buyer_id')
                ->update([
                    'status' => GiftCard::STATUS_REDEEMED,
                    'redeemed_by_buyer_id' => $buyer->id,
                    'redeemed_at' => $now,
                    'redeemed_ip' => $ip,
                    'updated_at' => $now,
                ]);

            if ($claimed !== 1) {
                $failureMessage = 'Kode Gift Card baru saja diklaim oleh pengguna lain.';
                return null;
            }

            $lockedBuyer = Buyer::query()
                ->whereKey($buyer->id)
                ->lockForUpdate()
                ->firstOrFail();

            $amount = (int) $giftCard->amount;
            $balanceBefore = (int) $lockedBuyer->balance;
            $balanceAfter = $balanceBefore + $amount;

            DB::table('buyers')
                ->where('id', $lockedBuyer->id)
                ->update([
                    'balance' => DB::raw('balance + ' . $amount),
                    'failed_gift_card_attempts' => 0,
                    'gift_card_locked_until' => null,
                    'updated_at' => $now,
                ]);

            $this->syncLegacyUserBalance($lockedBuyer->user_id, $balanceAfter);

            Transaction::create([
                'buyer_id' => $lockedBuyer->id,
                'user_id' => $lockedBuyer->user_id,
                'type' => Transaction::TYPE_GIFT_CARD,
                'direction' => Transaction::DIRECTION_CREDIT,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'flow_status' => Transaction::FLOW_COMPLETED,
                'idempotency_key' => "GIFT_CARD_REDEEM:{$giftCard->id}",
                'reference_type' => 'gift_card',
                'reference_id' => $giftCard->id,
                'description' => "Redeem Gift Card {$giftCard->code}",
            ]);

            AuditLog::create([
                'actor_user_id' => $lockedBuyer->user_id,
                'buyer_id' => $lockedBuyer->id,
                'action' => 'GIFT_CARD_REDEEMED',
                'target_type' => 'gift_card',
                'target_id' => $giftCard->id,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reason' => 'Klaim kode Gift Card berhasil',
                'old_values' => ['status' => GiftCard::STATUS_ACTIVE],
                'new_values' => ['status' => GiftCard::STATUS_REDEEMED],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => $now,
            ]);

            return $giftCard->fresh();
        });

        if ($redeemedCard === null) {
            $decaySeconds = $lockMinutes * 60;
            RateLimiter::hit($buyerRateKey, $decaySeconds);
            RateLimiter::hit($ipRateKey, $decaySeconds);

            $attempts = (int) $buyer->failed_gift_card_attempts + 1;
            $lockedUntil = $attempts >= $maxAttempts ? now()->addMinutes($lockMinutes) : null;

            $buyer->update([
                'failed_gift_card_attempts' => $attempts,
                'gift_card_locked_until' => $lockedUntil,
            ]);

            AuditLog::create([
                'actor_user_id' => $buyer->user_id,
                'buyer_id' => $buyer->id,
                'action' => 'GIFT_CARD_REDEEM_FAILED',
                'target_type' => 'gift_card',
                'target_id' => null,
                'amount' => 0,
                'balance_before' => (int) $buyer->balance,
                'balance_after' => (int) $buyer->balance,
                'reason' => $failureMessage,
                'new_values' => [
                    'attempted_code' => Str::limit($code, 32),
                    'failed_attempts' => $attempts,
                    'locked_until' => $lockedUntil?->toIso8601String(),
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            if ($attempts >= $maxAttempts) {
                throw ValidationException::withMessages([
                    'code' => "{$failureMessage} Anda telah gagal {$maxAttempts}x, klaim Gift Card dikunci {$lockMinutes} menit.",
                ])->status(429);
            }

            throw ValidationException::withMessages([
                'code' => "{$failureMessage} (Percobaan {$attempts}/{$maxAttempts})",
            ]);
        }

        RateLimiter::clear($buyerRateKey);
        RateLimiter::clear($ipRateKey);

        return $redeemedCard;
    }

    /**
     * Flow C: Pembayaran Order via Saldo Wallet secara atomik (deductBuyerBalanceIfEnough).
     * Mengunci baris buyer + klausa SQL `WHERE id = ? AND status = 'ACTIVE' AND balance >= ?`
     * di dalam DB::transaction sehingga saldo MUSTAHIL minus saat spam klik paralel.
     */
    public function deductBuyerBalanceIfEnough(
        int $buyerId,
        int $sellPrice,
        string $idempotencyKey,
        string $description,
        ?string $referenceType = 'order',
        ?int $referenceId = null,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Transaction {
        if ($sellPrice < 0) {
            throw ValidationException::withMessages([
                'payment_method' => 'Nominal pembayaran tidak valid.',
            ]);
        }

        return DB::transaction(function () use (
            $buyerId,
            $sellPrice,
            $idempotencyKey,
            $description,
            $referenceType,
            $referenceId,
            $actorUserId,
            $ip,
            $userAgent,
        ): Transaction {
            $existingTx = Transaction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existingTx) {
                return $existingTx;
            }

            $buyer = Buyer::query()
                ->whereKey($buyerId)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$buyer->isActive()) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Akun Wallet Anda sedang ditangguhkan.',
                ]);
            }

            $balanceBefore = (int) $buyer->balance;
            if ($balanceBefore < $sellPrice) {
                throw ValidationException::withMessages([
                    'payment_method' => sprintf(
                        'Saldo Wallet tidak mencukupi. Saldo Anda Rp%s, total pembayaran Rp%s.',
                        number_format($balanceBefore, 0, ',', '.'),
                        number_format($sellPrice, 0, ',', '.'),
                    ),
                ]);
            }

            $now = now();
            if ($sellPrice > 0) {
                $affected = DB::table('buyers')
                    ->where('id', $buyer->id)
                    ->where('status', Buyer::STATUS_ACTIVE)
                    ->where('balance', '>=', $sellPrice)
                    ->update([
                        'balance' => DB::raw('balance - ' . $sellPrice),
                        'updated_at' => $now,
                    ]);

                if ($affected !== 1) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'Saldo Wallet tidak mencukupi (proteksi anti-race-condition aktif).',
                    ]);
                }
            }

            $balanceAfter = $balanceBefore - $sellPrice;
            $this->syncLegacyUserBalance($buyer->user_id, $balanceAfter);

            $tx = Transaction::create([
                'buyer_id' => $buyer->id,
                'user_id' => $buyer->user_id,
                'type' => Transaction::TYPE_ORDER_PAYMENT,
                'direction' => Transaction::DIRECTION_DEBIT,
                'amount' => $sellPrice,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'flow_status' => Transaction::FLOW_PAID,
                'idempotency_key' => $idempotencyKey,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
            ]);

            AuditLog::create([
                'actor_user_id' => $actorUserId ?? $buyer->user_id,
                'buyer_id' => $buyer->id,
                'action' => 'WALLET_ORDER_PAID',
                'target_type' => $referenceType,
                'target_id' => $referenceId,
                'amount' => -$sellPrice,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reason' => $description,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => $now,
            ]);

            return $tx;
        });
    }

    /**
     * Flow D: Auto-Refund Idempoten ke Saldo Wallet Buyer saat order gagal di supplier.
     * Berlaku untuk pembayaran via Saldo Wallet MAUPUN QRIS / DANA / Payment Gateway!
     * Guard atomik: `flow_status !== 'REFUNDED'` + unique `idempotency_key = ORDER_REFUND:{order_id}`.
     */
    public function autoRefundOrderIfEligible(
        int $orderId,
        string $reason = 'Order gagal diproses di supplier Digiflazz',
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): array {
        return DB::transaction(function () use ($orderId, $reason, $actorUserId, $ip, $userAgent): array {
            $order = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();

            if (!$order) {
                return ['refunded' => false, 'reason' => 'order_not_found'];
            }

            if ($order->payment_status !== Order::PAYMENT_STATUS_PAID) {
                return ['refunded' => false, 'reason' => 'order_not_paid'];
            }

            if ($order->flow_status === Order::FLOW_REFUNDED) {
                return ['refunded' => false, 'reason' => 'already_refunded'];
            }

            $buyer = null;
            if ($order->buyer_id) {
                $buyer = Buyer::query()->whereKey($order->buyer_id)->lockForUpdate()->first();
            }
            if (!$buyer && $order->user_id) {
                $user = User::find($order->user_id);
                if ($user) {
                    $resolved = Buyer::resolveForUser($user);
                    $buyer = Buyer::query()->whereKey($resolved->id)->lockForUpdate()->first();
                }
            }

            if (!$buyer) {
                return ['refunded' => false, 'reason' => 'no_buyer_profile'];
            }

            $now = now();
            $updated = DB::table('orders')
                ->where('id', $order->id)
                ->where('payment_status', Order::PAYMENT_STATUS_PAID)
                ->where(function ($query) {
                    $query->whereNull('flow_status')
                        ->orWhere('flow_status', '!=', Order::FLOW_REFUNDED);
                })
                ->update([
                    'buyer_id' => $buyer->id,
                    'status' => Order::STATUS_FAILED,
                    'flow_status' => Order::FLOW_REFUNDED,
                    'refunded_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($updated !== 1) {
                return ['refunded' => false, 'reason' => 'already_refunded'];
            }

            // Kembalikan stok produk bila terbatas
            $product = Product::query()->whereKey($order->product_id)->lockForUpdate()->first();
            if ($product && $product->stock !== -1) {
                $product->increment('stock', (int) $order->quantity);
            }

            $refundAmount = (int) ($order->sell_price_rupiah ?: round((float) $order->final_amount));
            $balanceBefore = (int) $buyer->balance;
            $balanceAfter = $balanceBefore + max(0, $refundAmount);

            if ($refundAmount > 0) {
                DB::table('buyers')
                    ->where('id', $buyer->id)
                    ->update([
                        'balance' => DB::raw('balance + ' . $refundAmount),
                        'updated_at' => $now,
                    ]);

                $this->syncLegacyUserBalance($buyer->user_id, $balanceAfter);

                Transaction::query()
                    ->where('reference_type', 'order')
                    ->where('reference_id', $order->id)
                    ->where('type', Transaction::TYPE_ORDER_PAYMENT)
                    ->update([
                        'flow_status' => Transaction::FLOW_REFUNDED,
                        'updated_at' => $now,
                    ]);

                Transaction::create([
                    'buyer_id' => $buyer->id,
                    'user_id' => $buyer->user_id,
                    'type' => Transaction::TYPE_ORDER_REFUND,
                    'direction' => Transaction::DIRECTION_CREDIT,
                    'amount' => $refundAmount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'flow_status' => Transaction::FLOW_REFUNDED,
                    'idempotency_key' => "ORDER_REFUND:{$order->id}",
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'description' => "Auto-refund order gagal ({$order->order_number})",
                    'metadata' => [
                        'original_payment_method' => $order->payment_method,
                        'reason' => $reason,
                    ],
                ]);
            }

            AuditLog::create([
                'actor_user_id' => $actorUserId,
                'buyer_id' => $buyer->id,
                'action' => 'ORDER_AUTO_REFUNDED',
                'target_type' => 'order',
                'target_id' => $order->id,
                'amount' => $refundAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reason' => $reason,
                'old_values' => [
                    'flow_status' => $order->flow_status,
                    'payment_method' => $order->payment_method,
                ],
                'new_values' => [
                    'flow_status' => Order::FLOW_REFUNDED,
                    'refunded_amount' => $refundAmount,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => $now,
            ]);

            return [
                'refunded' => true,
                'amount' => $refundAmount,
                'buyer_id' => $buyer->id,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
            ];
        });
    }

    /**
     * Flow E: Penyesuaian Saldo oleh Admin (Credit / Debit) + pencatatan wajib ke audit_logs.
     */
    public function adminAdjustBalance(
        int $buyerId,
        string $direction,
        int $amount,
        string $reason,
        User $admin,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Transaction {
        $normalizedDirection = strtoupper(trim($direction));
        if (!in_array($normalizedDirection, [Transaction::DIRECTION_CREDIT, Transaction::DIRECTION_DEBIT], true)) {
            throw ValidationException::withMessages([
                'direction' => 'Tipe penyesuaian harus CREDIT atau DEBIT.',
            ]);
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal penyesuaian saldo harus lebih besar dari Rp0 (rupiah bulat).',
            ]);
        }

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan penyesuaian saldo wajib diisi minimal 5 karakter untuk audit_logs.',
            ]);
        }

        return DB::transaction(function () use (
            $buyerId,
            $normalizedDirection,
            $amount,
            $cleanReason,
            $admin,
            $ip,
            $userAgent,
        ): Transaction {
            $buyer = Buyer::query()
                ->whereKey($buyerId)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();
            $balanceBefore = (int) $buyer->balance;

            if ($normalizedDirection === Transaction::DIRECTION_DEBIT) {
                if ($balanceBefore < $amount) {
                    throw ValidationException::withMessages([
                        'amount' => sprintf(
                            'Saldo buyer tidak mencukupi untuk dikurangi. Saldo saat ini Rp%s.',
                            number_format($balanceBefore, 0, ',', '.'),
                        ),
                    ]);
                }

                $affected = DB::table('buyers')
                    ->where('id', $buyer->id)
                    ->where('balance', '>=', $amount)
                    ->update([
                        'balance' => DB::raw('balance - ' . $amount),
                        'updated_at' => $now,
                    ]);

                if ($affected !== 1) {
                    throw ValidationException::withMessages([
                        'amount' => 'Gagal mengurangi saldo buyer secara atomik (saldo tidak cukup).',
                    ]);
                }

                $balanceAfter = $balanceBefore - $amount;
                $txType = Transaction::TYPE_ADMIN_DEBIT;
                $signedAmount = -$amount;
            } else {
                DB::table('buyers')
                    ->where('id', $buyer->id)
                    ->update([
                        'balance' => DB::raw('balance + ' . $amount),
                        'updated_at' => $now,
                    ]);

                $balanceAfter = $balanceBefore + $amount;
                $txType = Transaction::TYPE_ADMIN_CREDIT;
                $signedAmount = $amount;
            }

            $this->syncLegacyUserBalance($buyer->user_id, $balanceAfter);

            $tx = Transaction::create([
                'buyer_id' => $buyer->id,
                'user_id' => $buyer->user_id,
                'type' => $txType,
                'direction' => $normalizedDirection,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'flow_status' => Transaction::FLOW_COMPLETED,
                'reference_type' => 'admin_adjustment',
                'reference_id' => $admin->id,
                'description' => "Penyesuaian saldo Admin ({$normalizedDirection}): {$cleanReason}",
                'metadata' => [
                    'admin_id' => $admin->id,
                    'admin_email' => $admin->email,
                ],
            ]);

            AuditLog::create([
                'actor_user_id' => $admin->id,
                'buyer_id' => $buyer->id,
                'action' => 'ADMIN_BALANCE_ADJUSTMENT',
                'target_type' => 'buyer',
                'target_id' => $buyer->id,
                'amount' => $signedAmount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reason' => $cleanReason,
                'old_values' => ['balance' => $balanceBefore],
                'new_values' => [
                    'balance' => $balanceAfter,
                    'direction' => $normalizedDirection,
                    'transaction_id' => $tx->id,
                ],
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'created_at' => $now,
            ]);

            return $tx;
        });
    }

    protected function syncLegacyUserBalance(?int $userId, int $balanceRupiah): void
    {
        if ($userId !== null) {
            DB::table('users')
                ->where('id', $userId)
                ->update([
                    'balance' => $balanceRupiah,
                    'updated_at' => now(),
                ]);
        }
    }
}
