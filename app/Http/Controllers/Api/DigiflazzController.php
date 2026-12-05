<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Order;
use App\Services\DigiflazzService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DigiflazzController extends Controller
{
    public function __construct(protected DigiflazzService $digiflazz)
    {
    }

    public function saldo(): JsonResponse
    {
        return response()->json($this->digiflazz->cekSaldo());
    }

    public function priceList(Request $request): JsonResponse
    {
        return response()->json($this->digiflazz->priceList(
            code: (string) $request->query('code', ''),
            brand: $request->query('brand'),
            category: $request->query('category'),
            type: $request->query('type'),
            cmd: (string) $request->query('cmd', 'prepaid'),
        ));
    }

    public function mobileLegendsPriceList(): JsonResponse
    {
        return response()->json($this->digiflazz->mobileLegendsPriceList());
    }

    public function syncMobileLegends(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'margin_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'overwrite_prices' => ['nullable', 'boolean'],
        ]);

        $result = $this->digiflazz->syncMobileLegendsProducts(
            marginPercent: (float) ($validated['margin_percent'] ?? 10.0),
            overwritePrices: (bool) ($validated['overwrite_prices'] ?? false),
        );

        return response()->json($result, $result['ok'] ? 200 : 400);
    }

    public function checkAccount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'game_slug' => ['nullable', 'string', 'max:100'],
            'user_id' => ['required', 'string', 'max:60'],
            'zone_id' => ['nullable', 'string', 'max:20'],
        ]);

        $slug = $validated['game_slug'] ?? 'mobile-legends';
        $game = Game::where('slug', $slug)->where('is_active', true)->firstOrFail();

        if ($game->slug === 'mobile-legends' && empty($validated['zone_id'])) {
            return response()->json([
                'ok' => false,
                'status' => 'invalid',
                'message' => 'Zone ID wajib diisi untuk Mobile Legends.',
            ], 422);
        }

        $result = $this->digiflazz->checkGameAccount(
            $game,
            $validated['user_id'],
            $validated['zone_id'] ?? null,
        );

        $httpStatus = $result['ok']
            ? 200
            : (($result['status'] ?? '') === 'unconfigured' ? 503 : 422);

        return response()->json($result, $httpStatus);
    }

    public function transaksi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'buyer_sku_code' => ['required', 'string'],
            'customer_no' => ['required', 'string'],
            'ref_id' => ['required', 'string'],
        ]);

        return response()->json($this->digiflazz->transaksi(
            $validated['buyer_sku_code'],
            $validated['customer_no'],
            $validated['ref_id'],
        ));
    }

    public function webhook(Request $request): JsonResponse
    {
        $allowedIpsRaw = trim((string) config('services.digiflazz.webhook_ips', ''));
        if ($allowedIpsRaw !== '') {
            $allowedIps = array_values(array_filter(array_map('trim', explode(',', $allowedIpsRaw))));
            if (!empty($allowedIps) && !in_array($request->ip(), $allowedIps, true)) {
                return response()->json(['message' => 'Forbidden IP'], 403);
            }
        }

        $webhookSecret = (string) config('services.digiflazz.webhook_secret', '');
        if ($webhookSecret !== '') {
            $expected = 'sha1=' . hash_hmac('sha1', $request->getContent(), $webhookSecret);
            $signature = (string) $request->header('X-Digiflazz-Signature', '');
            if (!hash_equals($expected, $signature)) {
                return response()->json(['message' => 'Invalid webhook signature'], 401);
            }
        }

        $data = $request->input('data');
        if (!is_array($data) || empty($data['ref_id'])) {
            return response()->json(['message' => 'Invalid payload'], 422);
        }

        if ($this->digiflazz->handleAccountCheckWebhook($data)) {
            return response()->json(['ok' => true, 'type' => 'account_check']);
        }

        $refId = (string) $data['ref_id'];
        $order = Order::query()
            ->where('digiflazz_ref_id', $refId)
            ->orWhere('order_number', $refId)
            ->first();

        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        $dfStatus = (string) ($data['status'] ?? '');
        $orderStatus = match (strtolower($dfStatus)) {
            'sukses' => Order::STATUS_COMPLETED,
            'gagal' => Order::STATUS_FAILED,
            default => Order::STATUS_PROCESSING,
        };

        $order->update([
            'status' => $orderStatus,
            'digiflazz_status' => $dfStatus !== '' ? $dfStatus : $order->digiflazz_status,
            'digiflazz_rc' => isset($data['rc']) ? (string) $data['rc'] : $order->digiflazz_rc,
            'digiflazz_sn' => !empty($data['sn']) ? (string) $data['sn'] : $order->digiflazz_sn,
            'digiflazz_message' => isset($data['message']) ? (string) $data['message'] : $order->digiflazz_message,
        ]);

        return response()->json(['ok' => true]);
    }
}
