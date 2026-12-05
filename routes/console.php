<?php

use App\Models\Order;
use App\Services\DanaPaymentService;
use App\Services\DigiflazzService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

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

Schedule::command('digiflazz:sync-ml')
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
