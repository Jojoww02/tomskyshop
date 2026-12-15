<?php

namespace App\Http\Controllers;

use App\Models\Buyer;
use App\Models\Game;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Promo;
use App\Models\PromoUsage;
use App\Services\DanaPaymentService;
use App\Services\DigiflazzService;
use App\Services\FonnteService;
use App\Services\MembershipService;
use App\Services\PaymentGatewayService;
use App\Services\ShopeePayQrisService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function checkout(
        Request $request,
        DigiflazzService $digiflazz,
        MembershipService $membership,
    ): Response {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'target_user_id' => ['required', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10'],
            'discount_code' => ['nullable', 'string', 'max:50'],
        ]);

        $product = Product::query()
            ->with(['game'])
            ->whereKey($data['product_id'])
            ->where('is_active', true)
            ->firstOrFail();

        if ($product->game?->slug === 'mobile-legends') {
            $digits = preg_replace('/\D+/', '', $data['target_user_id']);
            if (strlen((string) $digits) < 6) {
                abort(422, 'Format User ID & Zone ID Mobile Legends tidak valid.');
            }
        }

        $customerNo = $digiflazz->formatCustomerNo($product->game, $data['target_user_id']);
        $verifiedAccount = $product->game
            ? $digiflazz->getCachedVerifiedAccount($product->game->slug, $customerNo)
            : null;

        if ($digiflazz->resolveCheckSkuCode($product->game) !== '' && !$verifiedAccount) {
            abort(422, 'Akun game belum tervalidasi. Silakan lakukan Cek ID terlebih dahulu.');
        }

        $quantity = (int) ($data['quantity'] ?? 1);
        $buyer = $request->user() ? Buyer::resolveForUser($request->user()) : null;
        $tierPricing = $membership->calculateProductPricing($product, $buyer?->membership_tier);
        $unitPrice = (int) $tierPricing['member_price'];
        $regularUnitPrice = (int) $tierPricing['regular_price'];
        $totalAmount = $unitPrice * $quantity;

        $appliedPromoPayload = null;
        $promoError = null;
        $rawDiscountCode = !empty($data['discount_code']) ? strtoupper(trim((string) $data['discount_code'])) : '';
        if ($rawDiscountCode !== '') {
            $promo = Promo::query()->valid()->where('code', $rawDiscountCode)->first();
            $minOrder = $promo ? (int) round((float) $promo->min_order_amount) : 0;
            if (!$promo || !$promo->isValid()) {
                $promoError = 'Kode kupon yang dipilih sudah tidak valid atau kedaluwarsa.';
            } elseif ($totalAmount < $minOrder) {
                $promoError = 'Minimal transaksi untuk kupon ' . $promo->code . ' adalah Rp ' . number_format($minOrder, 0, ',', '.') . '.';
            } else {
                $promoDiscountAmount = (int) round((float) $promo->calculateDiscount($totalAmount));
                $appliedPromoPayload = [
                    'code' => $promo->code,
                    'name' => $promo->name,
                    'discount_amount' => $promoDiscountAmount,
                    'final_amount' => max(0, $totalAmount - $promoDiscountAmount),
                ];
            }
        }

        $paymentMethods = PaymentMethod::query()
            ->active()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PaymentMethod $method) => [
                'id' => $method->id,
                'name' => $method->name,
                'code' => $method->code,
                'type' => $method->type,
                'account_number' => $method->account_number,
                'account_name' => $method->account_name,
                'min_amount' => (float) $method->min_amount,
                'max_amount' => $method->max_amount ? (float) $method->max_amount : null,
            ])
            ->values();

        return Inertia::render('checkout/index', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'price' => (float) $unitPrice,
                'base_price' => (float) $product->price,
                'original_price' => $product->original_price ? (float) $product->original_price : null,
                'is_flash_sale_active' => $product->isFlashSaleActive(),
                'package_type' => $product->package_type,
                'game_currency_amount' => $product->game_currency_amount,
                'bonus_amount' => $product->bonus_amount,
                'stock' => $product->stock,
                'in_stock' => $product->stock === -1 || $product->stock >= $quantity,
            ],
            'game' => $product->game ? [
                'id' => $product->game->id,
                'name' => $product->game->name,
                'slug' => $product->game->slug,
            ] : null,
            'target_user_id' => $data['target_user_id'],
            'target_nickname' => $verifiedAccount['nickname'] ?? null,
            'account_verified' => $verifiedAccount !== null,
            'quantity' => $quantity,
            'pricing' => [
                'unit_price' => $unitPrice,
                'regular_unit_price' => $regularUnitPrice,
                'total_amount' => $totalAmount,
                'membership_tier' => $tierPricing['tier'],
                'membership_tier_name' => $tierPricing['tier_name'],
                'membership_discount_percent' => $tierPricing['discount_percent'],
                'membership_unit_savings' => $tierPricing['savings'],
            ],
            'paymentMethods' => $paymentMethods,
            'appliedPromo' => $appliedPromoPayload,
            'promoError' => $promoError,
            'manualAccounts' => array_values((array) config('services.wallet.manual_accounts', [])),
            'buyerWallet' => $buyer ? [
                'id' => $buyer->id,
                'balance' => (int) $buyer->balance,
                'phone' => $buyer->phone ?: $request->user()?->phone,
                'status' => $buyer->status,
                'membership_tier' => $buyer->membership_tier ?: Buyer::TIER_REGULAR,
            ] : null,
        ]);
    }

    public function store(
        Request $request,
        DigiflazzService $digiflazz,
        PaymentGatewayService $paymentGateway,
        WalletService $wallet,
        FonnteService $fonnte,
        MembershipService $membership,
    ) {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'target_user_id' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
            'payment_method' => ['required', 'string', 'max:50'],
            'discount_code' => ['nullable', 'string', 'max:50'],
            'buyer_phone' => ['nullable', 'string', 'max:25'],
            'manual_bank' => ['nullable', 'string', 'in:BCA,BRI,MANDIRI,BNI,EWALLET'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'payment_proof_url' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $userId = $user->id;
        $buyer = Buyer::resolveForUser($user);
        $normalizedPhone = !empty($data['buyer_phone'])
            ? $fonnte->normalizePhone($data['buyer_phone'])
            : $fonnte->normalizePhone($buyer->phone ?: $user->phone);

        if ($normalizedPhone !== '' && empty($buyer->phone)) {
            $buyer->update(['phone' => $normalizedPhone]);
            if (empty($user->phone)) {
                $user->update(['phone' => $normalizedPhone]);
            }
        }

        $paidWithWallet = false;
        $ip = $request->ip();
        $userAgent = $request->userAgent();

        $order = DB::transaction(function () use (
            $data,
            $userId,
            $buyer,
            $normalizedPhone,
            $digiflazz,
            $paymentGateway,
            $wallet,
            $membership,
            $ip,
            $userAgent,
            &$paidWithWallet,
        ) {
            // Anti-Inspect Element: selalu ambil harga asli produk langsung dari database dengan row lock
            $product = Product::query()
                ->with(['game'])
                ->whereKey($data['product_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();

            if ($product->game?->slug === 'mobile-legends') {
                $digits = preg_replace('/\D+/', '', $data['target_user_id']);
                if (strlen((string) $digits) < 6) {
                    abort(422, 'Format User ID & Zone ID Mobile Legends tidak valid.');
                }
            }

            $customerNo = $digiflazz->formatCustomerNo($product->game, $data['target_user_id']);
            $verifiedAccount = $product->game
                ? $digiflazz->getCachedVerifiedAccount($product->game->slug, $customerNo)
                : null;

            if ($digiflazz->resolveCheckSkuCode($product->game) !== '' && !$verifiedAccount) {
                abort(422, 'Akun game belum tervalidasi. Silakan lakukan Cek ID terlebih dahulu.');
            }

            if ($product->stock !== -1 && $product->stock < $data['quantity']) {
                abort(422, 'Stock tidak mencukupi.');
            }

            $paymentMethod = PaymentMethod::query()
                ->active()
                ->where('code', $data['payment_method'])
                ->firstOrFail();

            // Kalkulasi harga dalam Rupiah bulat (integer) di sisi server + Diskon Otomatis Tier Membership & Margin Floor
            $freshBuyer = Buyer::query()->whereKey($buyer->id)->first() ?? $buyer;
            $tierPricing = $membership->calculateProductPricing($product, $freshBuyer->membership_tier);
            $quantity = (int) $data['quantity'];
            $regularUnitPrice = (int) $tierPricing['regular_price'];
            $unitPrice = (int) $tierPricing['member_price'];
            $regularTotalAmount = $regularUnitPrice * $quantity;
            $totalAmount = $unitPrice * $quantity;
            $membershipDiscountAmount = max(0, $regularTotalAmount - $totalAmount);
            $activeTier = $tierPricing['tier'];

            $discountAmount = 0;
            $discountCode = !empty($data['discount_code']) ? strtoupper(trim($data['discount_code'])) : null;
            $appliedPromo = null;

            // Hanya menerima Kode Kupon / Promo resmi yang dibuat dari Admin Panel (bukan kupon spin wheel)
            if ($discountCode) {
                $promo = Promo::query()
                    ->valid()
                    ->where('code', $discountCode)
                    ->lockForUpdate()
                    ->first();

                if (!$promo || !$promo->isValid()) {
                    abort(422, 'Kode kupon / promo tidak valid atau sudah kedaluwarsa.');
                }

                if ($totalAmount < (int) round((float) $promo->min_order_amount)) {
                    abort(422, 'Nominal belanja belum memenuhi syarat minimum kode kupon ini.');
                }

                $discountAmount = (int) round((float) $promo->calculateDiscount($totalAmount));
                $appliedPromo = $promo;
            }

            $sellPrice = max(0, $totalAmount - $discountAmount);
            $isWalletPayment = $paymentMethod->code === 'wallet';

            if ($isWalletPayment) {
                $paidAt = now();
                $order = Order::create([
                    'order_number' => Order::generateOrderNumber(),
                    'user_id' => $userId,
                    'buyer_id' => $buyer->id,
                    'game_id' => $product->game_id,
                    'product_id' => $product->id,
                    'target_user_id' => $data['target_user_id'],
                    'target_nickname' => $verifiedAccount['nickname'] ?? null,
                    'buyer_phone' => $normalizedPhone ?: null,
                    'quantity' => $data['quantity'],
                    'membership_tier' => $activeTier,
                    'total_amount' => $regularTotalAmount,
                    'discount_amount' => $discountAmount,
                    'membership_discount_amount' => $membershipDiscountAmount,
                    'final_amount' => $sellPrice,
                    'sell_price_rupiah' => $sellPrice,
                    'status' => Order::STATUS_PROCESSING,
                    'payment_status' => Order::PAYMENT_STATUS_PAID,
                    'flow_status' => Order::FLOW_PAID,
                    'payment_method' => 'wallet',
                    'paid_at' => $paidAt,
                    'admin_notes' => 'Dibayar instan via Saldo Wallet Buyer',
                ]);

                // Flow C: Potong saldo buyer secara atomik (balance >= sellPrice di dalam DB::transaction)
                $wallet->deductBuyerBalanceIfEnough(
                    buyerId: $buyer->id,
                    sellPrice: $sellPrice,
                    idempotencyKey: "ORDER_PAY:{$order->id}",
                    description: "Pembayaran order {$order->order_number} ({$product->name})",
                    referenceType: 'order',
                    referenceId: $order->id,
                    actorUserId: $userId,
                    ip: $ip,
                    userAgent: $userAgent,
                );

                Payment::create([
                    'order_id' => $order->id,
                    'payment_method' => 'wallet',
                    'payment_number' => 'PG-WALLET-' . $paidAt->format('YmdHis') . '-' . Str::upper(Str::random(5)),
                    'payment_reference' => 'WALLET-' . $order->order_number,
                    'amount' => $sellPrice,
                    'status' => Payment::STATUS_SUCCESS,
                    'paid_at' => $paidAt,
                    'metadata' => [
                        'payment_method_name' => $paymentMethod->name,
                        'payment_method_type' => 'wallet',
                        'buyer_id' => $buyer->id,
                    ],
                ]);

                $paidWithWallet = true;
            } else {
                $isManualTransfer = $paymentMethod->code === 'manual_transfer';
                $initialProofUrl = ($isManualTransfer && !empty($data['payment_proof_url']))
                    ? trim((string) $data['payment_proof_url'])
                    : null;

                $order = Order::create([
                    'order_number' => Order::generateOrderNumber(),
                    'user_id' => $userId,
                    'buyer_id' => $buyer->id,
                    'game_id' => $product->game_id,
                    'product_id' => $product->id,
                    'target_user_id' => $data['target_user_id'],
                    'target_nickname' => $verifiedAccount['nickname'] ?? null,
                    'buyer_phone' => $normalizedPhone ?: null,
                    'quantity' => $data['quantity'],
                    'membership_tier' => $activeTier,
                    'total_amount' => $regularTotalAmount,
                    'discount_amount' => $discountAmount,
                    'membership_discount_amount' => $membershipDiscountAmount,
                    'final_amount' => $sellPrice,
                    'sell_price_rupiah' => $sellPrice,
                    'status' => Order::STATUS_PENDING,
                    'payment_status' => Order::PAYMENT_STATUS_UNPAID,
                    'flow_status' => Order::FLOW_WAITING_PAYMENT,
                    'payment_method' => $paymentMethod->code,
                    'payment_proof_url' => $initialProofUrl,
                    'paid_at' => null,
                    'admin_notes' => $isManualTransfer
                        ? 'Menunggu transfer manual & verifikasi bukti transfer oleh Admin'
                        : 'Menunggu pembayaran dari Payment Gateway',
                ]);

                $paymentGateway->createPendingPayment($order, $paymentMethod, [
                    'manual_bank' => $data['manual_bank'] ?? 'BCA',
                    'sender_name' => $data['sender_name'] ?? null,
                ]);
            }

            if ($appliedPromo) {
                PromoUsage::create([
                    'user_id' => $userId,
                    'promo_id' => $appliedPromo->id,
                    'order_id' => $order->id,
                    'discount_amount' => $discountAmount,
                    'used_at' => now(),
                ]);

                $appliedPromo->increment('used_count');
            }

            if ($product->stock !== -1) {
                $product->decrement('stock', $data['quantity']);
            }

            return $order;
        });

        if ($paidWithWallet) {
            // Titik 2 WA Fonnte (Pembayaran Wallet diterima) + tembak Digiflazz (dan Auto-Refund Flow D bila gagal)
            $fonnte->notifyOrderPaid($order);
            $paymentGateway->executeSupplierFulfillment($order);
        } elseif ((int) $order->sell_price_rupiah <= 0) {
            // Jika final_amount == 0 (misal diskon 100%), langsung proses otomatis
            $paymentGateway->processGatewayCallback($order->order_number, 'success', 'FREE-PROMO', 'free_discount');
        } else {
            // Titik 1 WA Fonnte: Order dibuat & menunggu pembayaran
            $fonnte->notifyOrderCreated($order);
        }

        return redirect()->route('orders.show', ['orderNumber' => $order->order_number]);
    }

    public function index(Request $request): Response
    {
        $orders = Order::query()
            ->with(['game', 'product', 'payment'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(15)
            ->through(function (Order $order) {
                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'payment_method' => $order->payment_method,
                    'final_amount' => (float) $order->final_amount,
                    'created_at' => $order->created_at,
                    'game' => $order->game ? [
                        'id' => $order->game->id,
                        'name' => $order->game->name,
                        'slug' => $order->game->slug,
                    ] : null,
                    'product' => $order->product ? [
                        'id' => $order->product->id,
                        'name' => $order->product->name,
                        'slug' => $order->product->slug,
                    ] : null,
                ];
            });

        return Inertia::render('orders/index', [
            'orders' => $orders,
        ]);
    }

    public function show(
        Request $request,
        string $orderNumber,
        DigiflazzService $digiflazz,
        PaymentGatewayService $paymentGateway,
        ShopeePayQrisService $shopeePayQris,
    ): Response {
        $order = Order::query()
            ->with(['game', 'product', 'payment'])
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $order = $shopeePayQris->ensureOrderHasDynamicQris($order);

        if ($order->payment_status === Order::PAYMENT_STATUS_PAID && $order->status === Order::STATUS_PROCESSING) {
            $order = $digiflazz->syncOrderStatus($order);
            $order->load(['game', 'product', 'payment']);
        }

        return Inertia::render('orders/show', [
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'flow_status' => $order->flow_status,
                'payment_method' => $order->payment_method,
                'payment_proof_url' => $order->payment_proof_url,
                'target_user_id' => $order->target_user_id,
                'target_nickname' => $order->target_nickname,
                'buyer_phone' => $order->buyer_phone,
                'quantity' => $order->quantity,
                'total_amount' => (float) $order->total_amount,
                'discount_amount' => (float) $order->discount_amount,
                'final_amount' => (float) $order->final_amount,
                'sell_price_rupiah' => (int) ($order->sell_price_rupiah ?: round((float) $order->final_amount)),
                'created_at' => $order->created_at,
                'paid_at' => $order->paid_at,
                'refunded_at' => $order->refunded_at,
                'digiflazz_status' => $order->digiflazz_status,
                'digiflazz_sn' => $order->digiflazz_sn,
                'digiflazz_message' => $order->digiflazz_message,
                'game' => $order->game ? [
                    'id' => $order->game->id,
                    'name' => $order->game->name,
                    'slug' => $order->game->slug,
                ] : null,
                'product' => $order->product ? [
                    'id' => $order->product->id,
                    'name' => $order->product->name,
                    'slug' => $order->product->slug,
                ] : null,
                'payment' => $order->payment ? [
                    'id' => $order->payment->id,
                    'status' => $order->payment->status,
                    'payment_number' => $order->payment->payment_number,
                    'payment_reference' => $order->payment->payment_reference,
                    'amount' => (float) $order->payment->amount,
                    'paid_at' => $order->payment->paid_at,
                    'metadata' => $order->payment->metadata,
                ] : null,
            ],
            'simulatorEnabled' => $paymentGateway->isSimulatorEnabled(),
            'manualAccounts' => array_values((array) config('services.wallet.manual_accounts', [])),
        ]);
    }

    public function status(
        Request $request,
        string $orderNumber,
        DigiflazzService $digiflazz,
        DanaPaymentService $dana,
        ShopeePayQrisService $shopeePayQris,
        PaymentGatewayService $paymentGateway,
    ): JsonResponse {
        $order = Order::query()
            ->with(['payment', 'product', 'game'])
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $gatewayWarning = null;
        $forceCheck = $request->boolean('force');

        // Jika masih unpaid pada metode QRIS / ShopeePay, cek mutasi ShopeePay Partner otomatis
        if (
            $order->payment_status === Order::PAYMENT_STATUS_UNPAID
            && $order->status === Order::STATUS_PENDING
            && $shopeePayQris->isQrisMethod($order->payment_method)
            && $shopeePayQris->isDetectorConfigured()
            && ($forceCheck || !Cache::has("shopeepay:query_throttle:{$order->id}"))
        ) {
            Cache::put("shopeepay:query_throttle:{$order->id}", 1, now()->addSeconds(4));
            $order = $shopeePayQris->ensureOrderHasDynamicQris($order);
            $qrisCheck = $shopeePayQris->checkAndClaimOrderPayment($order);

            if ($qrisCheck['paid'] ?? false) {
                $paymentGateway->processGatewayCallback(
                    $order->order_number,
                    'success',
                    $qrisCheck['reference'] ?? null,
                    'shopeepay_qris',
                );
                $order->refresh()->load(['payment', 'product', 'game']);
            } elseif ($qrisCheck['expired'] ?? false) {
                $paymentGateway->processGatewayCallback(
                    $order->order_number,
                    'expired',
                    null,
                    'shopeepay_qris_expired',
                );
                $order->refresh()->load(['payment', 'product', 'game']);
            } elseif (($qrisCheck['error'] ?? '') === 'AUTH_EXPIRED') {
                $gatewayWarning = $qrisCheck['message'] ?? null;
            }
        }

        // Jika masih unpaid pada metode DANA, cek status aktif ke DANA Query Payment tiap 6 detik
        if (
            $order->payment_status === Order::PAYMENT_STATUS_UNPAID
            && $order->status === Order::STATUS_PENDING
            && $order->payment_method === 'dana'
            && $dana->isConfigured()
            && !empty($order->payment?->metadata['checkout_url'])
            && !Cache::has("dana:query_throttle:{$order->id}")
        ) {
            Cache::put("dana:query_throttle:{$order->id}", 1, now()->addSeconds(6));
            $qRes = $dana->queryPayment($order->order_number);
            if (($qRes['latest_transaction_status'] ?? '') === '00') {
                $paymentGateway->processGatewayCallback(
                    $order->order_number,
                    'success',
                    $qRes['reference_no'] ?? null,
                    'dana_query_status',
                );
                $order->refresh()->load(['payment', 'product', 'game']);
            }
        }

        if ($order->payment_status === Order::PAYMENT_STATUS_PAID && $order->status === Order::STATUS_PROCESSING) {
            $order = $digiflazz->syncOrderStatus($order);
            $order->load(['payment']);
        }

        return response()->json([
            'order_number' => $order->order_number,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'flow_status' => $order->flow_status,
            'payment_proof_url' => $order->payment_proof_url,
            'paid_at' => $order->paid_at,
            'refunded_at' => $order->refunded_at,
            'digiflazz_status' => $order->digiflazz_status,
            'digiflazz_sn' => $order->digiflazz_sn,
            'digiflazz_message' => $order->digiflazz_message,
            'payment' => $order->payment ? [
                'status' => $order->payment->status,
                'payment_number' => $order->payment->payment_number,
                'payment_reference' => $order->payment->payment_reference,
                'amount' => (float) $order->payment->amount,
                'paid_at' => $order->payment->paid_at,
                'metadata' => $order->payment->metadata,
            ] : null,
            'gateway_warning' => $gatewayWarning,
        ]);
    }

    public function simulatePayment(
        Request $request,
        string $orderNumber,
        PaymentGatewayService $paymentGateway,
    ): RedirectResponse {
        abort_unless($paymentGateway->isSimulatorEnabled(), 403, 'Simulator Payment Gateway tidak aktif.');

        $validated = $request->validate([
            'status' => ['required', 'in:success,failed,expired'],
        ]);

        $order = Order::query()
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $paymentGateway->processGatewayCallback(
            $order->order_number,
            $validated['status'],
            'SIM-' . Str::upper(Str::random(10)),
            'simulator',
        );

        return redirect()->route('orders.show', ['orderNumber' => $order->order_number]);
    }

    public function payDana(
        Request $request,
        string $orderNumber,
        DanaPaymentService $dana,
    ): RedirectResponse|\Symfony\Component\HttpFoundation\Response {
        $order = Order::query()
            ->with(['payment', 'product'])
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($order->payment_status !== Order::PAYMENT_STATUS_UNPAID) {
            return redirect()->route('orders.show', ['orderNumber' => $order->order_number]);
        }

        $existingUrl = $order->payment?->metadata['checkout_url'] ?? null;
        if (!empty($existingUrl)) {
            return Inertia::location((string) $existingUrl);
        }

        $danaRes = $dana->createOrder($order);
        if (!empty($danaRes['web_redirect_url']) && $order->payment) {
            $meta = is_array($order->payment->metadata) ? $order->payment->metadata : [];
            $meta['checkout_url'] = $danaRes['web_redirect_url'];
            $meta['dana_response_code'] = $danaRes['response_code'];
            $meta['dana_response_message'] = $danaRes['response_message'];

            $order->payment->update([
                'payment_reference' => $danaRes['reference_no'] ?? $order->payment->payment_reference,
                'metadata' => $meta,
            ]);

            return Inertia::location((string) $danaRes['web_redirect_url']);
        }

        if ($order->payment) {
            $meta = is_array($order->payment->metadata) ? $order->payment->metadata : [];
            $meta['dana_response_code'] = $danaRes['response_code'];
            $meta['dana_response_message'] = ($danaRes['response_code'] === '5005401')
                ? 'Kredensial DANA Sandbox baru dibuat dan sedang proses aktivasi (~30 menit di sisi DANA). Silakan coba beberapa menit lagi.'
                : ($danaRes['response_message'] ?? 'Gagal membuat sesi pembayaran DANA.');
            $order->payment->update(['metadata' => $meta]);
        }

        return redirect()->route('orders.show', ['orderNumber' => $order->order_number]);
    }

    public function uploadPaymentProof(
        Request $request,
        string $orderNumber,
        FonnteService $fonnte,
    ): RedirectResponse {
        $validated = $request->validate([
            'sender_name' => ['required', 'string', 'max:120'],
            'payment_proof_url' => ['nullable', 'string', 'max:500'],
            'proof_file' => ['nullable', 'image', 'max:4096'],
            'manual_bank' => ['nullable', 'string', 'in:BCA,BRI,MANDIRI,BNI,EWALLET'],
        ]);

        $order = Order::query()
            ->with(['payment', 'product'])
            ->where('order_number', $orderNumber)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($order->payment_method !== 'manual_transfer') {
            return back()->withErrors(['payment_proof_url' => 'Order ini tidak menggunakan metode transfer manual.']);
        }

        if ($order->payment_status !== Order::PAYMENT_STATUS_UNPAID || $order->status !== Order::STATUS_PENDING) {
            return back()->withErrors(['payment_proof_url' => 'Status order sudah tidak lagi menunggu konfirmasi bukti transfer.']);
        }

        $hasUploadedFile = $request->hasFile('proof_file');
        $proofText = trim((string) ($validated['payment_proof_url'] ?? ''));

        if (!$hasUploadedFile && $proofText === '' && empty($order->payment_proof_url)) {
            return back()->withErrors([
                'payment_proof_url' => 'Silakan unggah foto bukti transfer atau isi link / nomor referensi bank.',
            ]);
        }

        $storedFilePath = null;
        $resolvedProofUrl = $order->payment_proof_url;

        if ($hasUploadedFile) {
            $storedFilePath = $request->file('proof_file')->store('payment-proofs/' . $order->order_number, 'local');
            $resolvedProofUrl = '/orders/' . $order->order_number . '/payment-proof-file?t=' . time();
        } elseif ($proofText !== '') {
            $resolvedProofUrl = $proofText;
        }

        DB::transaction(function () use ($order, $validated, $resolvedProofUrl, $storedFilePath) {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->first();

            $lockedOrder->update([
                'payment_proof_url' => $resolvedProofUrl,
            ]);

            if ($lockedPayment) {
                $meta = is_array($lockedPayment->metadata) ? $lockedPayment->metadata : [];
                $meta['sender_name'] = trim((string) $validated['sender_name']);
                $meta['proof_submitted_at'] = now()->toIso8601String();
                if ($storedFilePath !== null) {
                    $meta['proof_storage_path'] = $storedFilePath;
                }
                if (!empty($validated['manual_bank'])) {
                    $accounts = (array) config('services.wallet.manual_accounts', []);
                    $bankKey = strtoupper(trim((string) $validated['manual_bank']));
                    if (isset($accounts[$bankKey])) {
                        $meta['manual_bank'] = (string) $accounts[$bankKey]['bank'];
                        $meta['manual_bank_label'] = (string) ($accounts[$bankKey]['label'] ?? $accounts[$bankKey]['bank']);
                        $meta['account_number'] = (string) $accounts[$bankKey]['account_number'];
                        $meta['account_name'] = (string) $accounts[$bankKey]['account_name'];
                    }
                }

                $lockedPayment->update(['metadata' => $meta]);
            }
        });

        $adminPhone = trim((string) config('services.fonnte.admin_phone', ''));
        if ($adminPhone !== '') {
            $payable = (int) ($order->payment?->metadata['payable_amount'] ?? round((float) ($order->payment?->amount ?? $order->final_amount)));
            $fonnte->sendMessage($adminPhone, implode("\n", [
                '[TomSkyShop] Konfirmasi Bukti Transfer Order Masuk',
                "Invoice: {$order->order_number}",
                'Produk: ' . ($order->product?->name ?? '-'),
                'Pengirim: ' . trim((string) $validated['sender_name']),
                'Nominal Tagihan: Rp' . number_format($payable, 0, ',', '.'),
                'Silakan cek & approve di Panel Admin: /admin/orders/' . $order->order_number,
            ]));
        }

        return redirect()
            ->route('orders.show', ['orderNumber' => $order->order_number])
            ->with('success', 'Bukti transfer berhasil dikirim. Admin akan segera memverifikasi pembayaran Anda.');
    }

    public function paymentProofFile(Request $request, string $orderNumber)
    {
        $order = Order::query()
            ->with(['payment'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $user = $request->user();
        $isAdmin = $user && ($user->role === 'admin' || (bool) ($user->is_admin ?? false));
        abort_unless($user && ($user->id === $order->user_id || $isAdmin), 403);

        $storagePath = $order->payment?->metadata['proof_storage_path'] ?? null;
        abort_unless(is_string($storagePath) && $storagePath !== '' && Storage::disk('local')->exists($storagePath), 404);

        return Storage::disk('local')->response($storagePath);
    }
}
