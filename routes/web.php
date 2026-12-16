<?php

use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PromoController as AdminPromoController;
use App\Http\Controllers\Admin\QrisSettingController as AdminQrisSettingController;
use App\Http\Controllers\Admin\WalletManagementController as AdminWalletManagementController;
use App\Http\Controllers\Admin\MembershipManagementController as AdminMembershipManagementController;
use App\Http\Controllers\Api\DanaController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\WalletController;
use App\Services\DigiflazzService;
use App\Services\MembershipService;
use App\Services\TurnstileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request, DigiflazzService $digiflazz, MembershipService $membership) {
    if ($request->user() && $request->user()->role === 'admin') {
        return redirect()->route('admin.dashboard');
    }

    $digiflazz->autoSyncCatalog();

    $buyer = $request->user() ? \App\Models\Buyer::resolveForUser($request->user()) : null;
    $activeTier = $buyer?->membership_tier ?? \App\Models\Buyer::TIER_REGULAR;
    $membershipCfg = $membership->getMembershipConfig();

    $games = \App\Models\Game::with(['category'])
        ->active()
        ->orderBy('sort_order')
        ->get()
        ->map(function ($game) {
            $categorySlug = $game->category?->slug;

            return [
                'id' => $game->id,
                'name' => $game->name,
                'slug' => $game->slug,
                'description' => $game->description,
                'image_url' => $game->image_url,
                'catalog_group' => DigiflazzService::isVoucherCategorySlug($categorySlug) ? 'voucher' : 'game',
                'category' => $game->category ? [
                    'name' => $game->category->name,
                    'slug' => $game->category->slug,
                ] : null,
                'products_count' => $game->products()->active()->count(),
            ];
        });

    $categories = \App\Models\Category::active()
        ->whereHas('games', fn ($q) => $q->active())
        ->orderBy('name')
        ->get()
        ->map(function ($category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'icon' => $category->icon,
                'catalog_group' => DigiflazzService::isVoucherCategorySlug($category->slug) ? 'voucher' : 'game',
            ];
        });

    $featuredProducts = \App\Models\Product::with(['game'])
        ->active()
        ->featured()
        ->limit(4)
        ->get()
        ->map(function ($product) use ($membership, $activeTier, $membershipCfg) {
            $isFlashSaleActive = $product->isFlashSaleActive();
            $basePrice = (float) $product->price;
            $tierPricing = $membership->calculateProductPricing($product, $activeTier, $membershipCfg);
            $effectivePrice = (float) $tierPricing['member_price'];
            $flashSalePrice = $product->flash_sale_price ? (float) $product->flash_sale_price : null;
            $originalDisplay = $product->original_price
                ? (float) $product->original_price
                : ($tierPricing['savings'] > 0 ? (float) $tierPricing['regular_price'] : null);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'price' => $effectivePrice,
                'base_price' => $basePrice,
                'original_price' => $originalDisplay,
                'flash_sale_price' => $flashSalePrice,
                'is_flash_sale' => (bool) $product->is_flash_sale,
                'is_flash_sale_active' => $isFlashSaleActive,
                'flash_sale_ends_at' => $product->flash_sale_ends_at,
                'package_type' => $product->package_type,
                'game_currency_amount' => $product->game_currency_amount,
                'bonus_amount' => $product->bonus_amount,
                'stock' => $product->stock,
                'in_stock' => $product->stock === -1 || $product->stock > 0,
                'membership_savings' => $tierPricing['savings'],
                'membership_discount_percent' => $tierPricing['discount_percent'],
                'discount_percentage' => $isFlashSaleActive && $flashSalePrice !== null && $basePrice > 0 && $basePrice > $flashSalePrice
                    ? round((($basePrice - $flashSalePrice) / $basePrice) * 100)
                    : $product->getDiscountPercentage(),
                'game' => $product->game ? [
                    'name' => $product->game->name,
                    'slug' => $product->game->slug,
                ] : null,
            ];
        });

    $flashSaleProducts = \App\Models\Product::with(['game'])
        ->active()
        ->where('is_flash_sale', true)
        ->whereNotNull('flash_sale_ends_at')
        ->where('flash_sale_ends_at', '>', now())
        ->get()
        ->map(function ($product) use ($membership, $activeTier, $membershipCfg) {
            $basePrice = (float) $product->price;
            $tierPricing = $membership->calculateProductPricing($product, $activeTier, $membershipCfg);
            $flashSalePrice = (float) $tierPricing['member_price'];

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'originalPrice' => $product->original_price ? (float) $product->original_price : $basePrice,
                'flashPrice' => $flashSalePrice,
                'discount' => $basePrice > 0 && $basePrice > $flashSalePrice
                    ? round((($basePrice - $flashSalePrice) / $basePrice) * 100)
                    : 0,
                'game' => $product->game ? $product->game->name : '',
                'game_slug' => $product->game ? $product->game->slug : '',
                'flash_sale_ends_at' => $product->flash_sale_ends_at,
            ];
        });

    return Inertia::render('Home', [
        'games' => $games,
        'categories' => $categories,
        'featuredProducts' => $featuredProducts,
        'flashSaleProducts' => $flashSaleProducts,
    ]);
})->name('home');

Route::get('/games', function (Request $request) {
    $query = array_filter([
        'search' => $request->query('search'),
        'category' => $request->query('category'),
        'tab' => $request->query('tab'),
    ], fn ($value) => $value !== null && $value !== '');

    return redirect()->route('home', $query);
})->name('games.index');

Route::get('/price-table', [MembershipController::class, 'priceTable'])->name('price-table.index');

Route::get('/security/anti-bot-challenge', function (Request $request, TurnstileService $turnstile) {
    $siteKey = $turnstile->getSiteKey();
    if ($siteKey !== '' && $turnstile->hasSecretKey()) {
        return response()->json([
            'mode' => 'turnstile',
            'site_key' => $siteKey,
        ]);
    }

    $challenge = $turnstile->generateLocalChallenge($request->ip());

    return response()->json([
        'mode' => 'local',
        'site_key' => '',
        'challenge_id' => $challenge['challenge_id'],
        'question' => $challenge['question'],
    ]);
})->middleware('throttle:30,1')->name('security.anti-bot-challenge');

Route::get('/games/{slug}', function (Request $request, string $slug, DigiflazzService $digiflazz, MembershipService $membership) {
    $slugAliases = [
        'call-of-duty' => 'cod-mobile',
        'league-of-legends' => 'lol-wild-rift',
    ];
    if (isset($slugAliases[$slug]) && !\App\Models\Game::where('slug', $slug)->exists()) {
        if (\App\Models\Game::where('slug', $slugAliases[$slug])->exists()) {
            return redirect()->route('games.show', array_merge($request->query(), ['slug' => $slugAliases[$slug]]));
        }
    }

    $digiflazz->autoSyncCatalog();

    $buyer = $request->user() ? \App\Models\Buyer::resolveForUser($request->user()) : null;
    $activeTier = $buyer?->membership_tier ?? \App\Models\Buyer::TIER_REGULAR;
    $membershipCfg = $membership->getMembershipConfig();

    $game = \App\Models\Game::with(['category', 'products' => function ($query) {
        $query->active()->orderBy('price');
    }])
        ->where('slug', $slug)
        ->firstOrFail();

    $isVoucherService = DigiflazzService::isVoucherCategorySlug($game->category?->slug);

    $products = $game->products
        ->sortBy(function ($product) use ($isVoucherService) {
            $isPass = $product->isPassPackage();
            $amount = (int) preg_replace('/\D+/', '', (string) ($product->game_currency_amount ?? '0'));
            $effectivePrice = (float) $product->getEffectivePrice();

            if ($isVoucherService) {
                return [
                    $effectivePrice,
                    $amount,
                    $product->id,
                ];
            }

            return [
                $isPass ? 1 : 0,
                $isPass ? $effectivePrice : $amount,
                $effectivePrice,
                $product->id,
            ];
        })
        ->values()
        ->map(function ($product) use ($membership, $activeTier, $membershipCfg) {
        $isFlashSaleActive = $product->isFlashSaleActive();
        $basePrice = (float) $product->price;
        $tierPricing = $membership->calculateProductPricing($product, $activeTier, $membershipCfg);
        $effectivePrice = (float) $tierPricing['member_price'];
        $flashSalePrice = $product->flash_sale_price ? (float) $product->flash_sale_price : null;
        $originalDisplay = $product->original_price
            ? (float) $product->original_price
            : ($tierPricing['savings'] > 0 ? (float) $tierPricing['regular_price'] : null);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'price' => $effectivePrice,
            'regular_price' => (float) $tierPricing['regular_price'],
            'base_price' => $basePrice,
            'original_price' => $originalDisplay,
            'flash_sale_price' => $flashSalePrice,
            'is_flash_sale' => (bool) $product->is_flash_sale,
            'is_flash_sale_active' => $isFlashSaleActive,
            'flash_sale_ends_at' => $product->flash_sale_ends_at,
            'package_type' => $product->package_type,
            'is_pass' => $product->isPassPackage(),
            'game_currency_amount' => $product->game_currency_amount,
            'bonus_amount' => $product->bonus_amount,
            'is_featured' => $product->is_featured,
            'stock' => $product->stock,
            'in_stock' => $product->stock === -1 || $product->stock > 0,
            'membership_tier' => $tierPricing['tier'],
            'membership_tier_name' => $tierPricing['tier_name'],
            'membership_discount_percent' => $tierPricing['discount_percent'],
            'membership_savings' => $tierPricing['savings'],
            'discount_percentage' => $isFlashSaleActive && $flashSalePrice !== null && $basePrice > 0 && $basePrice > $flashSalePrice
                ? round((($basePrice - $flashSalePrice) / $basePrice) * 100)
                : $product->getDiscountPercentage(),
        ];
    });

    $hasCheckSku = $digiflazz->resolveCheckSkuCode($game) !== '';

    $paymentMethods = \App\Models\PaymentMethod::query()
        ->active()
        ->orderBy('sort_order')
        ->get()
        ->map(fn (\App\Models\PaymentMethod $method) => [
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

    $initialProductId = $request->filled('product_id') ? (int) $request->query('product_id') : null;
    $initialTargetUserId = trim((string) $request->query('target_user_id', ''));
    $initialQuantity = max(1, min(10, (int) ($request->query('quantity', 1) ?: 1)));
    $initialDiscountCode = strtoupper(trim((string) $request->query('discount_code', '')));
    $initialVerifiedNickname = null;

    if ($initialTargetUserId !== '') {
        $customerNo = $digiflazz->formatCustomerNo($game, $initialTargetUserId);
        $cachedAccount = $digiflazz->getCachedVerifiedAccount($game->slug, $customerNo);
        if ($cachedAccount && !empty($cachedAccount['nickname'])) {
            $initialVerifiedNickname = (string) $cachedAccount['nickname'];
        }
    }

    return Inertia::render('games/show', [
        'game' => [
            'id' => $game->id,
            'name' => $game->name,
            'slug' => $game->slug,
            'description' => $game->description,
            'image_url' => $game->image_url,
            'banner_url' => $game->banner_url,
            'has_check_sku' => $hasCheckSku,
            'requires_account_check' => $game->slug === 'mobile-legends' || $hasCheckSku,
            'catalog_group' => DigiflazzService::isVoucherCategorySlug($game->category?->slug) ? 'voucher' : 'game',
            'target_input_mode' => DigiflazzService::resolveTargetInputMode($game->slug, $game->category?->slug),
            'category' => $game->category ? [
                'name' => $game->category->name,
                'slug' => $game->category->slug,
            ] : null,
        ],
        'products' => $products,
        'paymentMethods' => $paymentMethods,
        'manualAccounts' => array_values((array) config('services.wallet.manual_accounts', [])),
        'buyerWallet' => $buyer ? [
            'id' => $buyer->id,
            'balance' => (int) $buyer->balance,
            'phone' => $buyer->phone ?: $request->user()?->phone,
            'status' => $buyer->status,
            'membership_tier' => $buyer->membership_tier ?: \App\Models\Buyer::TIER_REGULAR,
        ] : null,
        'initialOrder' => [
            'product_id' => $initialProductId,
            'target_user_id' => $initialTargetUserId !== '' ? $initialTargetUserId : null,
            'verified_nickname' => $initialVerifiedNickname,
            'quantity' => $initialQuantity,
            'discount_code' => $initialDiscountCode !== '' ? $initialDiscountCode : null,
        ],
    ]);
})->name('games.show');

Route::post('/games/{slug}/check-account', function (Request $request, string $slug, DigiflazzService $digiflazz) {
    $game = \App\Models\Game::where('slug', $slug)->where('is_active', true)->firstOrFail();

    $rules = [
        'user_id' => ['required', 'string', 'max:60'],
        'zone_id' => $game->slug === 'mobile-legends'
            ? ['required', 'string', 'max:20']
            : ['nullable', 'string', 'max:20'],
    ];
    $validated = $request->validate($rules);

    $result = $digiflazz->checkGameAccount(
        $game,
        $validated['user_id'],
        $validated['zone_id'] ?? null,
    );

    $httpStatus = $result['ok']
        ? 200
        : (($result['status'] ?? '') === 'unconfigured' ? 503 : 422);

    return response()->json($result, $httpStatus);
})->middleware('throttle:30,1')->name('games.check-account');

Route::post('/games/validate-promo', function (Request $request, MembershipService $membership) {
    $validated = $request->validate([
        'code' => ['required', 'string', 'max:50'],
        'product_id' => ['required', 'integer'],
        'quantity' => ['nullable', 'integer', 'min:1', 'max:10'],
    ]);

    $product = \App\Models\Product::query()
        ->whereKey($validated['product_id'])
        ->where('is_active', true)
        ->first();

    if (!$product) {
        return response()->json([
            'ok' => false,
            'valid' => false,
            'message' => 'Produk tidak ditemukan atau sedang tidak aktif.',
        ], 422);
    }

    $quantity = (int) ($validated['quantity'] ?? 1);
    $buyer = $request->user() ? \App\Models\Buyer::resolveForUser($request->user()) : null;
    $tierPricing = $membership->calculateProductPricing($product, $buyer?->membership_tier);
    $unitPrice = (int) $tierPricing['member_price'];
    $subtotal = $unitPrice * $quantity;

    $code = strtoupper(trim((string) $validated['code']));
    $promo = \App\Models\Promo::query()->where('code', $code)->first();

    if (!$promo) {
        return response()->json([
            'ok' => false,
            'valid' => false,
            'message' => 'Kode kupon tidak ditemukan. Periksa kembali penulisan kode kupon Anda.',
        ], 422);
    }

    if (!$promo->is_active) {
        return response()->json([
            'ok' => false,
            'valid' => false,
            'message' => 'Kode kupon ini sedang tidak aktif.',
        ], 422);
    }

    $now = now();
    if ($promo->start_date && $now->lt($promo->start_date)) {
        return response()->json([
            'ok' => false,
            'valid' => false,
            'message' => 'Kode kupon ini belum memasuki masa berlaku.',
        ], 422);
    }

    if ($promo->end_date && $now->gt($promo->end_date)) {
        return response()->json([
            'ok' => false,
            'valid' => false,
            'message' => 'Kode kupon ini sudah kedaluwarsa.',
        ], 422);
    }

    if ($promo->usage_limit !== null && $promo->used_count >= $promo->usage_limit) {
        return response()->json([
            'ok' => false,
            'valid' => false,
            'message' => 'Kuota pemakaian kode kupon ini sudah habis.',
        ], 422);
    }

    $minOrder = (int) round((float) $promo->min_order_amount);
    if ($subtotal < $minOrder) {
        return response()->json([
            'ok' => false,
            'valid' => false,
            'message' => 'Minimal pembelian untuk kupon ini adalah Rp ' . number_format($minOrder, 0, ',', '.') . '.',
        ], 422);
    }

    $discountAmount = (int) round((float) $promo->calculateDiscount($subtotal));
    $finalAmount = max(0, $subtotal - $discountAmount);

    return response()->json([
        'ok' => true,
        'valid' => true,
        'code' => $promo->code,
        'name' => $promo->name,
        'type' => $promo->type,
        'unit_price' => $unitPrice,
        'subtotal' => $subtotal,
        'discount_amount' => $discountAmount,
        'final_amount' => $finalAmount,
        'message' => "Kupon {$promo->code} valid! Potongan Rp " . number_format($discountAmount, 0, ',', '.'),
    ]);
})->middleware('throttle:30,1')->name('games.validate-promo');

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('dashboard', function () {
        return redirect()->route('admin.dashboard');
    })->name('dashboard');
});

Route::match(['get', 'post'], '/dana/finish-redirect', [DanaController::class, 'finishRedirect'])->name('dana.finish-redirect');

Route::middleware(['auth'])->group(function () {
    Route::get('checkout', [OrderController::class, 'checkout'])->name('checkout');
    Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{orderNumber}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('orders/{orderNumber}/status', [OrderController::class, 'status'])->name('orders.status');
    Route::post('orders/{orderNumber}/payment-proof', [OrderController::class, 'uploadPaymentProof'])->name('orders.payment-proof');
    Route::get('orders/{orderNumber}/payment-proof-file', [OrderController::class, 'paymentProofFile'])->name('orders.payment-proof-file');
    Route::post('orders/{orderNumber}/pay-dana', [OrderController::class, 'payDana'])->name('orders.pay-dana');
    Route::post('orders/{orderNumber}/simulate-payment', [OrderController::class, 'simulatePayment'])->name('orders.simulate-payment');

    Route::get('wallet', [WalletController::class, 'index'])->name('wallet.index');
    Route::post('wallet/deposits', [WalletController::class, 'storeDeposit'])->name('wallet.deposits.store');
    Route::post('wallet/deposits/{deposit}/proof', [WalletController::class, 'updateDepositProof'])->name('wallet.deposits.proof');
    Route::post('wallet/gift-cards/redeem', [WalletController::class, 'redeemGiftCard'])
        ->middleware('throttle:10,1')
        ->name('wallet.gift-cards.redeem');
    Route::post('wallet/phone', [WalletController::class, 'updatePhone'])->name('wallet.phone.update');

    Route::get('membership', [MembershipController::class, 'index'])->name('membership.index');
    Route::post('membership/upgrade', [MembershipController::class, 'upgrade'])->name('membership.upgrade');
    Route::post('membership/requests/{membershipRequest}/proof', [MembershipController::class, 'updateProof'])->name('membership.requests.proof');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', function () {
        $dailyData = [];
        $now = now();
        for ($i = 6; $i >= 0; $i--) {
            $date = $now->copy()->subDays($i)->format('Y-m-d');
            $ordersCount = \App\Models\Order::whereDate('created_at', $date)->count();
            $salesTotal = \App\Models\Order::whereDate('created_at', $date)
                ->where('status', \App\Models\Order::STATUS_COMPLETED)
                ->sum('final_amount');
            $dailyData[] = [
                'date' => $now->copy()->subDays($i)->format('d M'),
                'orders' => $ordersCount,
                'sales' => (float) $salesTotal,
            ];
        }

        // Get orders by status
        $ordersByStatus = [
            'pending' => \App\Models\Order::where('status', \App\Models\Order::STATUS_PENDING)->count(),
            'processing' => \App\Models\Order::where('status', \App\Models\Order::STATUS_PROCESSING)->count(),
            'completed' => \App\Models\Order::where('status', \App\Models\Order::STATUS_COMPLETED)->count(),
            'failed' => \App\Models\Order::where('status', \App\Models\Order::STATUS_FAILED)->count(),
            'cancelled' => \App\Models\Order::where('status', \App\Models\Order::STATUS_CANCELLED)->count(),
        ];

        // Get active users (users who have sessions in last 5 minutes)
        $activeUsers = \Illuminate\Support\Facades\DB::table('sessions')
            ->where('last_activity', '>=', now()->subMinutes(5)->timestamp)
            ->whereNotNull('user_id')
            ->distinct('user_id')
            ->count('user_id');

        return Inertia::render('admin/dashboard', [
            'stats' => [
                'games' => \App\Models\Game::count(),
                'products' => \App\Models\Product::count(),
                'orders' => \App\Models\Order::count(),
                'users' => \App\Models\User::count(),
                'activeUsers' => $activeUsers,
                'totalSales' => (float) \App\Models\Order::where('status', \App\Models\Order::STATUS_COMPLETED)->sum('final_amount'),
                'pendingOrders' => \App\Models\Order::where('status', \App\Models\Order::STATUS_PENDING)->count(),
            ],
            'dailyData' => $dailyData,
            'ordersByStatus' => $ordersByStatus,
        ]);
    })->name('dashboard');

    Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
    Route::post('/products/sync-digiflazz', [AdminProductController::class, 'syncDigiflazz'])->name('products.sync-digiflazz');
    Route::get('/products/create', [AdminProductController::class, 'create'])->name('products.create');
    Route::post('/products', [AdminProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product:id}/edit', [AdminProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product:id}', [AdminProductController::class, 'update'])->name('products.update');
    Route::delete('/products/{product:id}', [AdminProductController::class, 'destroy'])->name('products.destroy');

    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order:order_number}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::put('/orders/{order:order_number}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status');
    Route::post('/orders/{order:order_number}/approve-payment', [AdminOrderController::class, 'approveManualPayment'])->name('orders.approve-payment');
    Route::post('/orders/{order:order_number}/reject-payment', [AdminOrderController::class, 'rejectManualPayment'])->name('orders.reject-payment');

    Route::get('/promos', [AdminPromoController::class, 'index'])->name('promos.index');
    Route::get('/promos/create', [AdminPromoController::class, 'create'])->name('promos.create');
    Route::post('/promos', [AdminPromoController::class, 'store'])->name('promos.store');
    Route::get('/promos/{promo:id}/edit', [AdminPromoController::class, 'edit'])->name('promos.edit');
    Route::put('/promos/{promo:id}', [AdminPromoController::class, 'update'])->name('promos.update');
    Route::delete('/promos/{promo:id}', [AdminPromoController::class, 'destroy'])->name('promos.destroy');

    Route::get('/qris', [AdminQrisSettingController::class, 'index'])->name('qris.index');
    Route::post('/qris', [AdminQrisSettingController::class, 'update'])->name('qris.update');
    Route::post('/qris/test-token', [AdminQrisSettingController::class, 'testToken'])->name('qris.test-token');
    Route::post('/qris/preview-dynamic', [AdminQrisSettingController::class, 'previewDynamic'])->name('qris.preview-dynamic');

    Route::get('/wallet', [AdminWalletManagementController::class, 'index'])->name('wallet.index');
    Route::post('/wallet/deposits/{deposit}/approve', [AdminWalletManagementController::class, 'approveDeposit'])->name('wallet.deposits.approve');
    Route::post('/wallet/deposits/{deposit}/reject', [AdminWalletManagementController::class, 'rejectDeposit'])->name('wallet.deposits.reject');
    Route::post('/wallet/digiflazz/cek-saldo', [AdminWalletManagementController::class, 'checkDigiflazzSaldo'])->name('wallet.digiflazz.saldo');
    Route::post('/wallet/digiflazz/deposit', [AdminWalletManagementController::class, 'requestDigiflazzDeposit'])->name('wallet.digiflazz.deposit');
    Route::post('/wallet/gift-cards', [AdminWalletManagementController::class, 'storeGiftCards'])->name('wallet.gift-cards.store');
    Route::post('/wallet/gift-cards/{giftCard}/void', [AdminWalletManagementController::class, 'voidGiftCard'])->name('wallet.gift-cards.void');
    Route::post('/wallet/buyers/{buyer}/adjust', [AdminWalletManagementController::class, 'adjustBuyerBalance'])->name('wallet.buyers.adjust');
    Route::post('/wallet/fonnte/test', [AdminWalletManagementController::class, 'sendFonnteTest'])->name('wallet.fonnte.test');

    Route::get('/membership', [AdminMembershipManagementController::class, 'index'])->name('membership.index');
    Route::post('/membership/config', [AdminMembershipManagementController::class, 'updateConfig'])->name('membership.config');
    Route::patch('/membership/buyers/{buyer}', [AdminMembershipManagementController::class, 'updateBuyerTier'])->name('membership.buyers.update');
    Route::post('/membership/requests/{membershipRequest}/action', [AdminMembershipManagementController::class, 'processRequestAction'])->name('membership.requests.action');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
