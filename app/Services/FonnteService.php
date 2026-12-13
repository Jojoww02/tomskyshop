<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FonnteService
{
    public function isConfigured(): bool
    {
        return trim((string) config('services.fonnte.token', '')) !== '';
    }

    public function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }

    public function resolveOrderPhone(Order $order): string
    {
        $order->loadMissing(['buyer', 'user']);

        $raw = $order->buyer_phone
            ?: $order->buyer?->phone
            ?: $order->user?->phone
            ?: '';

        return $this->normalizePhone($raw);
    }

    /**
     * Kirim pesan WhatsApp melalui API Fonnte (non-blocking terhadap error jaringan).
     */
    public function sendMessage(string $phone, string $message): array
    {
        $normalized = $this->normalizePhone($phone);
        if ($normalized === '') {
            return [
                'ok' => false,
                'skipped' => true,
                'reason' => 'empty_phone',
            ];
        }

        $token = trim((string) config('services.fonnte.token', ''));
        if ($token === '') {
            Log::info('Fonnte notification skipped because FONNTE_TOKEN is not configured', [
                'target' => $normalized,
            ]);

            return [
                'ok' => false,
                'skipped' => true,
                'reason' => 'unconfigured_token',
            ];
        }

        $baseUrl = rtrim((string) config('services.fonnte.base_url', 'https://api.fonnte.com'), '/');
        $countryCode = (string) config('services.fonnte.country_code', '62');

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => $token,
                ])
                ->asForm()
                ->post($baseUrl . '/send', [
                    'target' => $normalized,
                    'message' => $message,
                    'countryCode' => $countryCode,
                ]);

            $json = $response->json();
            $ok = $response->successful() && (!is_array($json) || ($json['status'] ?? true) !== false);

            return [
                'ok' => $ok,
                'status' => $response->status(),
                'target' => $normalized,
                'data' => $json,
                'raw' => $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Fonnte WhatsApp send failed', [
                'target' => $normalized,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'status' => 0,
                'target' => $normalized,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Titik 1: Saat order dibuat (menunggu pembayaran).
     */
    public function notifyOrderCreated(Order $order): array
    {
        $order->loadMissing(['product']);
        $phone = $this->resolveOrderPhone($order);
        if ($phone === '' || !$this->claimNotificationStage($order->id, 'created')) {
            return ['ok' => false, 'skipped' => true];
        }

        $amount = $this->formatRupiah((int) ($order->sell_price_rupiah ?: round((float) $order->final_amount)));
        $productName = $order->product?->name ?? 'Top Up Game';

        $message = implode("\n", [
            'Halo kak, order kamu sudah dibuat.',
            "Invoice: {$order->order_number}",
            "Produk: {$productName}",
            "ID: {$order->target_user_id}",
            "Total: Rp{$amount}",
            'Silakan selesaikan pembayaran ya.',
        ]);

        return $this->sendMessage($phone, $message);
    }

    /**
     * Titik 2: Saat pembayaran diterima / lunas (Callback Payment Gateway atau Saldo Wallet).
     */
    public function notifyOrderPaid(Order $order): array
    {
        $order->loadMissing(['product']);
        $phone = $this->resolveOrderPhone($order);
        if ($phone === '' || !$this->claimNotificationStage($order->id, 'paid')) {
            return ['ok' => false, 'skipped' => true];
        }

        $productName = $order->product?->name ?? 'Pesanan kamu';

        $message = implode("\n", [
            'Pembayaran diterima.',
            "Invoice: {$order->order_number}",
            "{$productName} sedang diproses, mohon ditunggu ya.",
        ]);

        return $this->sendMessage($phone, $message);
    }

    /**
     * Titik 3: Saat Digiflazz berhasil / gagal (termasuk info auto-refund jika gagal).
     */
    public function notifyOrderFulfillmentResult(Order $order, bool $autoRefunded = false): array
    {
        $order->loadMissing(['product']);
        $phone = $this->resolveOrderPhone($order);
        if ($phone === '') {
            return ['ok' => false, 'skipped' => true];
        }

        $productName = $order->product?->name ?? 'Top Up Game';

        if ($order->status === Order::STATUS_COMPLETED) {
            if (!$this->claimNotificationStage($order->id, 'completed')) {
                return ['ok' => false, 'skipped' => true];
            }

            $lines = [
                "Berhasil! {$productName} sudah terkirim ke ID {$order->target_user_id}.",
                "Invoice: {$order->order_number}",
            ];
            if (!empty($order->digiflazz_sn)) {
                $lines[] = "SN: {$order->digiflazz_sn}";
            }
            $lines[] = 'Terima kasih sudah order di TomskyShop.';

            return $this->sendMessage($phone, implode("\n", $lines));
        }

        if ($order->status === Order::STATUS_FAILED) {
            if (!$this->claimNotificationStage($order->id, 'failed')) {
                return ['ok' => false, 'skipped' => true];
            }

            $amount = $this->formatRupiah((int) ($order->sell_price_rupiah ?: round((float) $order->final_amount)));
            $refundLine = ($autoRefunded || $order->flow_status === Order::FLOW_REFUNDED)
                ? "Dana Rp{$amount} sudah dikembalikan otomatis ke Saldo Wallet akun kamu."
                : 'Silakan hubungi Admin TomskyShop untuk bantuan lebih lanjut.';

            $message = implode("\n", [
                "Mohon maaf, pesanan {$productName} ke ID {$order->target_user_id} GAGAL diproses.",
                "Invoice: {$order->order_number}",
                $refundLine,
                'Jika ada kendala, silakan hubungi Admin TomskyShop.',
            ]);

            return $this->sendMessage($phone, $message);
        }

        return ['ok' => false, 'skipped' => true];
    }

    protected function claimNotificationStage(int $orderId, string $stage): bool
    {
        return DB::transaction(function () use ($orderId, $stage): bool {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();
            if (!$order) {
                return false;
            }

            $sent = is_array($order->wa_notifications_sent) ? $order->wa_notifications_sent : [];
            if (!empty($sent[$stage])) {
                return false;
            }

            $sent[$stage] = now()->toIso8601String();
            $order->update(['wa_notifications_sent' => $sent]);

            return true;
        });
    }

    protected function formatRupiah(int $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
