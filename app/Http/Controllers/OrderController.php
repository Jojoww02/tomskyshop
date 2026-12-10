<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Promo;
use App\Models\PromoUsage;
use App\Services\DanaPaymentService;
use App\Services\DigiflazzService;
use App\Services\PaymentGatewayService;
use App\Services\ShopeePayQrisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function checkout(Request $request, DigiflazzService $digiflazz): Response
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'target_user_id' => ['required', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10'],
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
        $unitPrice = $product->getEffectivePrice();
        $totalAmount = $unitPrice * $quantity;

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
                'unit_price' => (float) $unitPrice,
                'total_amount' => (float) $totalAmount,
            ],
            'paymentMethods' => $paymentMethods,
        ]);
    }

    public function store(Request $request, DigiflazzService $digiflazz, PaymentGatewayService $paymentGateway)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'target_user_id' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
            'payment_method' => ['required', 'string', 'max:50'],
            'discount_code' => ['nullable', 'string', 'max:50'],
        ]);

        $userId = $request->user()->id;

        $order = DB::transaction(function () use ($data, $userId, $digiflazz, $paymentGateway) {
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

            $unitPrice = $product->getEffectivePrice();
            $totalAmount = $unitPrice * $data['quantity'];

            $discountAmount = 0.0;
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

                if ($totalAmount < (float) $promo->min_order_amount) {
                    abort(422, 'Nominal belanja belum memenuhi syarat minimum kode kupon ini.');
                }

                $discountAmount = $promo->calculateDiscount($totalAmount);
                $appliedPromo = $promo;
            }

            $finalAmount = max(0, $totalAmount - $discountAmount);

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => $userId,
                'game_id' => $product->game_id,
                'product_id' => $product->id,
                'target_user_id' => $data['target_user_id'],
                'target_nickname' => $verifiedAccount['nickname'] ?? null,
                'quantity' => $data['quantity'],
                'total_amount' => $totalAmount,
                'discount_amount' => $discountAmount,
                'final_amount' => $finalAmount,
                'status' => Order::STATUS_PENDING,
                'payment_status' => Order::PAYMENT_STATUS_UNPAID,
                'payment_method' => $paymentMethod->code,
                'paid_at' => null,
                'admin_notes' => 'Menunggu pembayaran dari Payment Gateway',
            ]);

            $paymentGateway->createPendingPayment($order, $paymentMethod);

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

        // Jika final_amount == 0 (misal diskon 100%), langsung proses otomatis
        if ((float) $order->final_amount <= 0) {
            $paymentGateway->processGatewayCallback($order->order_number, 'success', 'FREE-PROMO', 'free_discount');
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
                'payment_method' => $order->payment_method,
                'target_user_id' => $order->target_user_id,
                'target_nickname' => $order->target_nickname,
                'quantity' => $order->quantity,
                'total_amount' => (float) $order->total_amount,
                'discount_amount' => (float) $order->discount_amount,
                'final_amount' => (float) $order->final_amount,
                'created_at' => $order->created_at,
                'paid_at' => $order->paid_at,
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
            'paid_at' => $order->paid_at,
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
}
