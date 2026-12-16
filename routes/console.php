<?php

use App\Models\Order;
use App\Services\DanaPaymentService;
use App\Services\DigiflazzService;
use App\Services\PaymentGatewayService;
use App\Services\ShopeePayQrisService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('digiflazz:sync-catalog {--margin=10 : Persentase margin harga jual} {--overwrite-prices : Timpa harga jual produk yang sudah ada}', function (DigiflazzService $digiflazz) {
    $margin = (float) $this->option('margin');
    $overwrite = (bool) $this->option('overwrite-prices');

    $this->info("Menghubungi API Digiflazz untuk sinkronisasi seluruh katalog Game & Voucher (margin {$margin}%)...");

    $result = $digiflazz->syncCatalogProducts($margin, $overwrite);

    if (!$result['ok']) {
        $rcInfo = !empty($result['rc']) ? " [RC: {$result['rc']}]" : '';
        $this->error("Gagal{$rcInfo}: {$result['message']}");
        return self::FAILURE;
    }

    $this->info($result['message']);
    $this->line("Total item Digiflazz       : {$result['total_remote']}");
    $this->line("Item Game & Voucher cocok  : " . ($result['matched_catalog_items'] ?? 0));
    $this->line("Layanan aktif              : " . ($result['services_active'] ?? 0));
    $this->line("Layanan kosong dinonaktif  : " . ($result['services_deactivated'] ?? 0));
    $this->line("Produk baru dibuat         : {$result['created']}");
    $this->line("Produk diperbarui          : {$result['updated']}");
    $this->line("Produk lama dinonaktifkan  : " . ($result['deactivated'] ?? 0));

    foreach (($result['services'] ?? []) as $svc) {
        $statusLabel = ($svc['active'] ?? false) ? 'AKTIF' : 'NONAKTIF';
        $chk = !empty($svc['check_sku_code']) ? " | Cek ID: {$svc['check_sku_code']}" : '';
        $this->line("  - [{$statusLabel}] {$svc['name']} ({$svc['category']}) -> +{$svc['created']} baru / {$svc['updated']} update{$chk}");
    }

    return self::SUCCESS;
})->purpose('Sinkronisasi seluruh katalog Game Top Up & Voucher/Streaming dari Digiflazz');

Artisan::command('digiflazz:sync-ml {--margin=10 : Persentase margin harga jual} {--overwrite-prices : Timpa harga jual produk yang sudah ada}', function (DigiflazzService $digiflazz) {
    $margin = (float) $this->option('margin');
    $overwrite = (bool) $this->option('overwrite-prices');

    $this->info("Menghubungi API Digiflazz untuk sinkronisasi produk Mobile Legends (margin {$margin}%)...");

    $result = $digiflazz->syncMobileLegendsProducts($margin, $overwrite);

    if (!$result['ok']) {
        $rcInfo = !empty($result['rc']) ? " [RC: {$result['rc']}]" : '';
        $this->error("Gagal{$rcInfo}: {$result['message']}");
        return self::FAILURE;
    }

    $this->info($result['message']);
    $this->line("Total dari Digiflazz : {$result['total_remote']}");
    $this->line("Produk baru dibuat   : {$result['created']}");
    $this->line("Produk diperbarui    : {$result['updated']}");
    $this->line("Non-Digiflazz dimatikan : " . ($result['deactivated'] ?? 0));
    if (!empty($result['check_sku_code'])) {
        $this->line("SKU Cek Username     : {$result['check_sku_code']}");
    }

    return self::SUCCESS;
})->purpose('Sinkronisasi daftar produk & harga Mobile Legends dari Digiflazz');

Schedule::command('digiflazz:sync-catalog')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Artisan::command('dana:test {--amount=10000 : Nominal transaksi test (IDR)}', function (DanaPaymentService $dana) {
    if (!$dana->isConfigured()) {
        $this->error('Kredensial DANA belum lengkap di .env (DANA_PARTNER_ID, DANA_MERCHANT_ID, DANA_PRIVATE_KEY).');
        return self::FAILURE;
    }

    $dummy = new Order([
        'order_number' => 'TEST-DANA-' . now()->format('YmdHis'),
        'final_amount' => (float) $this->option('amount'),
    ]);

    $this->info('Menghubungi DANA Sandbox Create Order API...');
    $res = $dana->createOrder($dummy);

    $this->line('HTTP Status      : ' . $res['status']);
    $this->line('Response Code    : ' . ($res['response_code'] ?? '-'));
    $this->line('Response Message : ' . ($res['response_message'] ?? '-'));
    if (!empty($res['debug_message'])) {
        $this->line('Debug Message    : ' . $res['debug_message']);
    }

    if ($res['ok'] && !empty($res['web_redirect_url'])) {
        $this->info('BERHASIL! DANA Sandbox sudah aktif.');
        $this->line('Checkout URL     : ' . $res['web_redirect_url']);
        $this->line('OAuth Bind URL   : ' . $dana->generateWidgetBindingUrl());
        return self::SUCCESS;
    }

    $this->warn('Belum berhasil: ' . ($res['raw'] ?? 'Unknown response'));
    return self::FAILURE;
})->purpose('Tes pembuatan order ke DANA Sandbox API');

Artisan::command('shopeepay:cek-token', function (ShopeePayQrisService $qris) {
    $this->info('Memeriksa token sesi ShopeePay Partner...');
    $res = $qris->verifyTokenAndFetchSummary();

    if (!($res['ok'] ?? false)) {
        $this->error('TOKEN DITOLAK [' . ($res['error'] ?? '-') . ']: ' . ($res['message'] ?? 'Unknown error'));
        return self::FAILURE;
    }

    $this->info('Token BERLAKU. Transaksi 30 hari terakhir: ' . $res['transactions_count']);
    foreach ($res['stores'] as $store) {
        $this->line(sprintf(
            '  SHOPEEPAY_MERCHANT_ID=%d | SHOPEEPAY_STORE_ID=%d | %s - %s (%d transaksi)',
            $store['merchant_id'],
            $store['store_id'],
            $store['merchant_name'],
            $store['store_name'],
            $store['transactions_count'],
        ));
    }

    return self::SUCCESS;
})->purpose('Uji token sesi ShopeePay Partner dan tampilkan merchantId/storeId');

Artisan::command('shopeepay:check-payments', function (ShopeePayQrisService $qris, PaymentGatewayService $gateway) {
    if (!$qris->isDetectorConfigured()) {
        return self::SUCCESS;
    }

    $pendingOrders = Order::query()
        ->with(['payment'])
        ->where('payment_status', Order::PAYMENT_STATUS_UNPAID)
        ->where('status', Order::STATUS_PENDING)
        ->whereIn('payment_method', ['qris', 'shopeepay'])
        ->orderBy('created_at')
        ->limit(30)
        ->get();

    $confirmed = 0;
    $expired = 0;

    foreach ($pendingOrders as $order) {
        $check = $qris->checkAndClaimOrderPayment($order);
        if ($check['paid'] ?? false) {
            $gateway->processGatewayCallback(
                $order->order_number,
                'success',
                $check['reference'] ?? null,
                'shopeepay_qris_cron',
            );
            $confirmed++;
        } elseif ($check['expired'] ?? false) {
            $gateway->processGatewayCallback(
                $order->order_number,
                'expired',
                null,
                'shopeepay_qris_expired',
            );
            $expired++;
        }
    }

    if ($confirmed > 0 || $expired > 0) {
        $this->info("ShopeePay QRIS sync: {$confirmed} lunas, {$expired} expired.");
    }

    return self::SUCCESS;
})->purpose('Cek otomatis mutasi pembayaran QRIS ShopeePay Partner untuk semua order pending');

Schedule::command('shopeepay:check-payments')
    ->everyMinute()
    ->withoutOverlapping();
