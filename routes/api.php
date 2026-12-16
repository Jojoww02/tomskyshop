<?php

use App\Http\Controllers\Admin\MembershipManagementController as AdminMembershipManagementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DanaController;
use App\Http\Controllers\Api\DigiflazzController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\GameController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentMethodController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PromoController;
use App\Http\Controllers\MembershipController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{slug}', [CategoryController::class, 'show']);

    Route::get('/games', [GameController::class, 'index']);
    Route::get('/games/{slug}', [GameController::class, 'show']);
    Route::get('/games/{gameSlug}/products', [ProductController::class, 'index']);
    Route::get('/games/{gameSlug}/products/{slug}', [ProductController::class, 'show']);

    Route::get('/payment-methods', [PaymentMethodController::class, 'index']);
    Route::get('/payment-methods/types', [PaymentMethodController::class, 'types']);
    Route::get('/payment-methods/{code}', [PaymentMethodController::class, 'show']);

    Route::get('/promos', [PromoController::class, 'index']);
    Route::get('/promos/{code}', [PromoController::class, 'show']);
    Route::post('/promos/apply', [PromoController::class, 'apply']);

    Route::get('/price-table', [MembershipController::class, 'priceTable']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{orderNumber}', [OrderController::class, 'show']);

    Route::post('/payments', [PaymentController::class, 'store']);
    Route::get('/payments/{orderId}', [PaymentController::class, 'show']);
    Route::post('/payments/confirm', [PaymentController::class, 'confirm']);
    Route::post('/payments/callback', [PaymentController::class, 'callback']);

    // DANA Business SNAP v2 Sandbox / Production Webhooks & Widget Binding
    Route::get('/dana/finish-notify', fn () => response()->json([
        'responseCode' => '2005600',
        'responseMessage' => 'Successful',
        'info' => 'DANA Finish Notify webhook endpoint active (accepts POST notifications from DANA).',
    ]));
    Route::post('/dana/finish-notify', [DanaController::class, 'finishNotify']);

    Route::get('/dana/disburse-notify', fn () => response()->json([
        'responseCode' => '2004300',
        'responseMessage' => 'Successful',
        'info' => 'DANA Disburse Notify webhook endpoint active (accepts POST notifications from DANA).',
    ]));
    Route::post('/dana/disburse-notify', [DanaController::class, 'disburseNotify']);
    Route::post('/dana/apply-token', [DanaController::class, 'applyToken']);

    Route::get('/digiflazz/saldo', [DigiflazzController::class, 'saldo']);
    Route::get('/digiflazz/price-list', [DigiflazzController::class, 'priceList']);
    Route::get('/digiflazz/mobile-legends/price-list', [DigiflazzController::class, 'mobileLegendsPriceList']);
    Route::post('/digiflazz/check-account', [DigiflazzController::class, 'checkAccount'])->middleware('throttle:30,1');
    Route::post('/digiflazz/webhook', [DigiflazzController::class, 'webhook']);
    Route::post('/digiflazz/transaksi', [DigiflazzController::class, 'transaksi']);

    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/user', [AuthController::class, 'user']);
        Route::put('/user/profile', [AuthController::class, 'updateProfile']);
        Route::put('/user/password', [AuthController::class, 'updatePassword']);
        Route::post('/buyer/membership/upgrade', [MembershipController::class, 'upgrade']);

        Route::middleware('admin')->prefix('admin')->group(function () {
            Route::post('/membership/config', [AdminMembershipManagementController::class, 'updateConfig']);
            Route::patch('/buyers/{buyer}', [AdminMembershipManagementController::class, 'updateBuyerTier']);
            Route::post('/membership-requests/{membershipRequest}/action', [AdminMembershipManagementController::class, 'processRequestAction']);
            Route::post('/games', [GameController::class, 'store']);
            Route::put('/games/{game}', [GameController::class, 'update']);
            Route::delete('/games/{game}', [GameController::class, 'destroy']);

            Route::post('/products', [ProductController::class, 'store']);
            Route::put('/products/{product:id}', [ProductController::class, 'update']);
            Route::delete('/products/{product:id}', [ProductController::class, 'destroy']);

            Route::put('/orders/{order}/status', [OrderController::class, 'updateStatus']);
            Route::delete('/orders/{order}', [OrderController::class, 'destroy']);

            Route::get('/payments', [PaymentController::class, 'index']);
            Route::post('/digiflazz/sync-catalog', [DigiflazzController::class, 'syncCatalog']);
            Route::post('/digiflazz/sync-mobile-legends', [DigiflazzController::class, 'syncMobileLegends']);
            Route::post('/digiflazz/deposit', [DigiflazzController::class, 'deposit']);
        });
    });
});
