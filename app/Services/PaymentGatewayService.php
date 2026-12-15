<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Promo;
use App\Models\PromoUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentGatewayService
{
    public function __construct(
        protected DigiflazzService $digiflazz,
        protected DanaPaymentService $dana,
        protected ShopeePayQrisService $shopeePayQris,
        protected WalletService $wallet,
        protected FonnteService $fonnte,
    ) {
    }

    public function isSimulatorEnabled(): bool
    {
        return !app()->environment('production')
            && (bool) config('services.payment_gateway.simulator_enabled', true);
    }

    public function verifyCallbackSignature(string $rawPayload, ?string $providedSignature): bool
    {
        $secret = trim((string) config('services.payment_gateway.webhook_secret', ''));
        if ($secret === '') {
            // Saat belum ada secret PG produksi di environment non-production, izinkan hanya jika simulator aktif
            return !app()->environment('production');
        }

        if ($providedSignature === null || $providedSignature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawPayload, $secret);
        $cleanProvided = preg_replace('/^sha256=/i', '', trim($providedSignature)) ?? '';

        return hash_equals($expected, $cleanProvided);
    }

    public function signPayload(string $rawPayload): string
    {
        $secret = trim((string) config('services.payment_gateway.webhook_secret', ''));
        if ($secret === '') {
            return '';
        }

        return 'sha256=' . hash_hmac('sha256', $rawPayload, $secret);
    }

    /**
     * Buat tagihan Payment berstatus pending saat order baru dibuat (belum potong saldo Digiflazz).
     */
    public function createPendingPayment(Order $order, PaymentMethod $paymentMethod, array $extraContext = []): Payment
    {
        $prefix = strtoupper($paymentMethod->code);
        $paymentNumber = "PG-{$prefix}-" . now()->format('YmdHis') . '-' . Str::upper(Str::random(5));

        $metadata = [
            'gateway_driver' => (string) config('services.payment_gateway.driver', 'dana'),
            'payment_method_name' => $paymentMethod->name,
            'payment_method_type' => $paymentMethod->type,
            'account_number' => $paymentMethod->account_number,
            'account_name' => $paymentMethod->account_name,
            'expires_at' => now()->addMinutes(25)->toIso8601String(),
        ];

        $paymentReference = null;
        $paymentAmount = (float) $order->final_amount;

        if ($paymentMethod->code === 'manual_transfer') {
            $accounts = (array) config('services.wallet.manual_accounts', []);
            $bankKey = strtoupper(trim((string) ($extraContext['manual_bank'] ?? 'BCA')));
            $selectedAccount = $accounts[$bankKey] ?? ($accounts['BCA'] ?? (reset($accounts) ?: [
                'bank' => 'BCA',
                'label' => 'BCA',
                'account_number' => '6871385316',
                'account_name' => 'Muhammad Pratomo',
            ]));

            $baseAmount = max(0, (int) ($order->sell_price_rupiah ?: round((float) $order->final_amount)));
            $uniqueCode = $baseAmount > 0 ? random_int(11, 499) : 0;
            $payableAmount = $baseAmount + $uniqueCode;

            $metadata = array_merge($metadata, [
                'gateway_driver' => 'manual_transfer',
                'manual_bank' => (string) ($selectedAccount['bank'] ?? $bankKey),
                'manual_bank_label' => (string) ($selectedAccount['label'] ?? ($selectedAccount['bank'] ?? $bankKey)),
                'account_number' => (string) ($selectedAccount['account_number'] ?? ''),
                'account_name' => (string) ($selectedAccount['account_name'] ?? 'Muhammad Pratomo'),
                'base_amount' => $baseAmount,
                'unique_code' => $uniqueCode,
                'payable_amount' => $payableAmount,
                'sender_name' => !empty($extraContext['sender_name']) ? trim((string) $extraContext['sender_name']) : null,
                'proof_submitted_at' => !empty($order->payment_proof_url) ? now()->toIso8601String() : null,
                'expires_at' => now()->addHours(24)->toIso8601String(),
            ]);

            $paymentAmount = (float) $payableAmount;
        } elseif ($this->shopeePayQris->isQrisMethod($paymentMethod->code) && $paymentAmount > 0) {
            $qrisMeta = $this->shopeePayQris->buildOrderQrisMetadata($order);
            $metadata = array_merge($metadata, $qrisMeta);
            $paymentAmount = (float) $qrisMeta['qris_amount'];
        } elseif ($paymentMethod->code === 'dana' && $this->dana->isConfigured()) {
            $order->loadMissing(['product']);
            $danaResult = $this->dana->createOrder($order);
            if (!empty($danaResult['web_redirect_url'])) {
                $metadata['checkout_url'] = $danaResult['web_redirect_url'];
            }
            if (!empty($danaResult['response_code'])) {
                $metadata['dana_response_code'] = $danaResult['response_code'];
                $metadata['dana_response_message'] = $danaResult['response_message'];
            }
            $paymentReference = $danaResult['reference_no'] ?? null;
        }

        return Payment::create([
            'order_id' => $order->id,
            'payment_method' => $paymentMethod->code,
            'payment_number' => $paymentNumber,
            'payment_reference' => $paymentReference,
            'amount' => $paymentAmount,
            'status' => Payment::STATUS_PENDING,
            'paid_at' => null,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Proses callback/notifikasi dari Payment Gateway secara idempotent (anti-double topup).
     * Begitu status 'success' diterima, otomatis menembak Digiflazz tanpa perlu approval Admin.
     */
    public function processGatewayCallback(
        string $orderIdentifier,
        string $gatewayStatus,
        ?string $paymentReference = null,
        string $source = 'webhook',
    ): array {
        $normalizedStatus = strtolower(trim($gatewayStatus));
        $shouldFulfill = false;

        /** @var Order $order */
        $order = DB::transaction(function () use ($orderIdentifier, $normalizedStatus, $paymentReference, $source, &$shouldFulfill) {
            $order = Order::query()
                ->where('order_number', $orderIdentifier)
                ->orWhere('id', is_numeric($orderIdentifier) ? (int) $orderIdentifier : -1)
                ->lockForUpdate()
                ->firstOrFail();

            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->first();

            // Idempotency guard: jika sudah PAID sebelumnya, jangan pernah tembak Digiflazz dua kali!
            if ($order->payment_status === Order::PAYMENT_STATUS_PAID) {
                return $order;
            }

            if ($normalizedStatus === 'success' || $normalizedStatus === 'paid' || $normalizedStatus === 'settlement') {
                $paidAt = now();
                $ref = $paymentReference ?: ('PGREF-' . Str::upper(Str::random(12)));

                if ($payment) {
                    $meta = is_array($payment->metadata) ? $payment->metadata : [];
                    $meta['callback_source'] = $source;
                    $meta['confirmed_at'] = $paidAt->toIso8601String();

                    $payment->update([
                        'status' => Payment::STATUS_SUCCESS,
                        'payment_reference' => $ref,
                        'paid_at' => $paidAt,
                        'metadata' => $meta,
                    ]);
                }

                $order->update([
                    'payment_status' => Order::PAYMENT_STATUS_PAID,
                    'flow_status' => Order::FLOW_PROCESSING_SUPPLIER,
                    'paid_at' => $paidAt,
                    'status' => Order::STATUS_PROCESSING,
                    'admin_notes' => "AUTO: Payment Gateway confirmed ({$source}: {$ref})",
                ]);

                $shouldFulfill = true;

                return $order;
            }

            if (in_array($normalizedStatus, ['failed', 'expired', 'cancel', 'cancelled'], true)) {
                $paymentStatus = $normalizedStatus === 'expired'
                    ? Payment::STATUS_EXPIRED
                    : Payment::STATUS_FAILED;

                if ($payment && $payment->status === Payment::STATUS_PENDING) {
                    $meta = is_array($payment->metadata) ? $payment->metadata : [];
                    $meta['callback_source'] = $source;
                    $meta['closed_at'] = now()->toIso8601String();

                    $payment->update([
                        'status' => $paymentStatus,
                        'payment_reference' => $paymentReference ?: $payment->payment_reference,
                        'metadata' => $meta,
                    ]);
                }

                if ($order->status === Order::STATUS_PENDING) {
                    $product = Product::query()->whereKey($order->product_id)->lockForUpdate()->first();
                    if ($product && $product->stock !== -1) {
                        $product->increment('stock', $order->quantity);
                    }

                    $promoUsage = PromoUsage::query()->where('order_id', $order->id)->first();
                    if ($promoUsage) {
                        Promo::query()
                            ->whereKey($promoUsage->promo_id)
                            ->where('used_count', '>', 0)
                            ->decrement('used_count');
                        $promoUsage->delete();
                    }

                    $order->update([
                        'status' => $normalizedStatus === 'expired' ? Order::STATUS_CANCELLED : Order::STATUS_FAILED,
                        'payment_status' => Order::PAYMENT_STATUS_FAILED,
                        'flow_status' => Order::FLOW_FAILED,
                        'admin_notes' => "AUTO: Payment {$normalizedStatus} ({$source})",
                    ]);
                }
            }

            return $order;
        });

        $fulfillment = null;
        if ($shouldFulfill) {
            // Titik 2 WA Fonnte: Pembayaran diterima
            $this->fonnte->notifyOrderPaid($order);
            $fulfillment = $this->executeSupplierFulfillment($order);
            $order->refresh();
        }

        return [
            'ok' => true,
            'fulfilled' => $shouldFulfill,
            'order' => $order->load(['payment', 'product', 'game']),
            'fulfillment' => $fulfillment,
        ];
    }

    /**
     * Eksekusi order yang sudah lunas (baik via Saldo Wallet maupun QRIS/DANA/Payment Gateway) ke supplier Digiflazz,
     * lengkap dengan Auto-Refund Idempoten (Flow D) bila gagal & Notifikasi WA Fonnte Titik 3.
     */
    public function executeSupplierFulfillment(Order $order): ?array
    {
        $order->load(['product', 'game']);
        $fulfillment = null;

        if (!empty($order->product?->buyer_sku_code)) {
            $fulfillment = $this->digiflazz->fulfillOrder($order);
            $order->refresh();

            if ($order->status === Order::STATUS_COMPLETED) {
                $order->update(['flow_status' => Order::FLOW_SUCCESS]);
                $this->fonnte->notifyOrderFulfillmentResult($order->fresh() ?? $order, false);
            } elseif ($order->status === Order::STATUS_FAILED) {
                $reason = 'Gagal saat pemrosesan ke supplier Digiflazz'
                    . ($order->digiflazz_message ? ": {$order->digiflazz_message}" : '');
                $refund = $this->wallet->autoRefundOrderIfEligible($order->id, $reason);
                $freshOrder = $order->fresh() ?? $order;
                $this->fonnte->notifyOrderFulfillmentResult($freshOrder, (bool) ($refund['refunded'] ?? false));
            } else {
                $order->update(['flow_status' => Order::FLOW_PROCESSING_SUPPLIER]);
            }
        } else {
            $order->update([
                'status' => Order::STATUS_COMPLETED,
                'flow_status' => Order::FLOW_SUCCESS,
            ]);
            $this->fonnte->notifyOrderFulfillmentResult($order->fresh() ?? $order, false);
        }

        return $fulfillment;
    }
}
