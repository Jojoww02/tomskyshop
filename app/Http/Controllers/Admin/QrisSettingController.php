<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ShopeePayQrisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class QrisSettingController extends Controller
{
    public function index(ShopeePayQrisService $qrisService): Response
    {
        $settings = $qrisService->getSettings();
        $token = $settings['token'];
        $maskedToken = $token !== ''
            ? (substr($token, 0, 10) . '...' . substr($token, -8))
            : '';

        $qrisValid = $settings['qris_static'] !== '' && $qrisService->isValidQris($settings['qris_static']);
        $merchantName = $qrisValid ? $qrisService->extractMerchantName($settings['qris_static']) : null;
        $merchantCity = $qrisValid ? $qrisService->extractMerchantCity($settings['qris_static']) : null;

        return Inertia::render('admin/qris/index', [
            'settings' => [
                'has_token' => $token !== '',
                'masked_token' => $maskedToken,
                'merchant_id' => $settings['merchant_id'],
                'store_id' => $settings['store_id'],
                'qris_static' => $settings['qris_static'],
                'qris_valid' => $qrisValid,
                'qris_merchant_name' => $merchantName,
                'qris_merchant_city' => $merchantCity,
                'detector_url' => $settings['detector_url'],
                'has_detector_api_key' => $settings['detector_api_key'] !== '',
                'expires_minutes' => $settings['expires_minutes'],
            ],
            'sessionHealth' => Cache::get('shopeepay:session_health'),
        ]);
    }

    public function update(Request $request, ShopeePayQrisService $qrisService): RedirectResponse
    {
        $validated = $request->validate([
            'qris_static' => ['nullable', 'string', 'max:2000'],
            'token' => ['nullable', 'string', 'max:2000'],
            'merchant_id' => ['required', 'integer', 'min:1'],
            'store_id' => ['required', 'integer', 'min:1'],
            'detector_url' => ['nullable', 'string', 'max:255'],
            'detector_api_key' => ['nullable', 'string', 'max:255'],
            'expires_minutes' => ['required', 'integer', 'min:5', 'max:120'],
        ]);

        try {
            $qrisService->saveSettings($validated);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['qris_static' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('admin.qris.index')
            ->with('success', 'Konfigurasi QRIS ShopeePay Partner berhasil disimpan.');
    }

    public function testToken(Request $request, ShopeePayQrisService $qrisService): JsonResponse
    {
        $overrideToken = trim((string) $request->input('token', ''));
        $result = $qrisService->verifyTokenAndFetchSummary($overrideToken !== '' ? $overrideToken : null);

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function previewDynamic(Request $request, ShopeePayQrisService $qrisService): JsonResponse
    {
        $validated = $request->validate([
            'qris_static' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'integer', 'min:100', 'max:50000000'],
        ]);

        $staticPayload = trim((string) ($validated['qris_static'] ?? ''));
        if ($staticPayload === '') {
            $staticPayload = $qrisService->getSettings()['qris_static'];
        }

        if ($staticPayload === '' || !$qrisService->isValidQris($staticPayload)) {
            return response()->json([
                'ok' => false,
                'message' => 'Payload QRIS statis tidak valid atau belum diisi. Upload gambar QRIS toko atau tempel string 000201... terlebih dahulu.',
            ], 422);
        }

        $dynamicPayload = $qrisService->buildDynamicQris($staticPayload, (int) $validated['amount']);

        return response()->json([
            'ok' => true,
            'payload' => $dynamicPayload,
            'amount' => (int) $validated['amount'],
            'merchant_name' => $qrisService->extractMerchantName($dynamicPayload),
            'merchant_city' => $qrisService->extractMerchantCity($dynamicPayload),
        ]);
    }
}
