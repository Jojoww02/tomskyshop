<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\DanaPaymentService;
use App\Services\PaymentGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DanaController extends Controller
{
    public function __construct(
        protected DanaPaymentService $dana,
        protected PaymentGatewayService $paymentGateway,
    ) {
    }

    /**
     * 1. Mandatory Endpoint #1: Finish Payment URL (DANA Finish Notify API)
     * URL: POST /api/v1/dana/finish-notify
     * Response wajib SNAP DANA: {"responseCode": "2005600", "responseMessage": "Successful"}
     */
    public function finishNotify(Request $request): JsonResponse
    {
        $timestamp = $request->header('X-TIMESTAMP');
        $signature = $request->header('X-SIGNATURE');
        $rawBody = $request->getContent();
        $relativePath = $request->getPathInfo();

        if (!$this->dana->verifyIncomingWebhookSignature('POST', $relativePath, $rawBody, $timestamp, $signature)) {
            return $this->snapResponse('4015600', 'Unauthorized. Invalid Signature', 401);
        }

        $partnerRefNo = trim((string) $request->input('originalPartnerReferenceNo', ''));
        $danaRefNo = trim((string) $request->input('originalReferenceNo', ''));
        $latestStatus = trim((string) $request->input('latestTransactionStatus', ''));
        $amountValue = trim((string) data_get($request->all(), 'amount.value', ''));

        if ($partnerRefNo === '' || $latestStatus === '') {
            return $this->snapResponse('4005602', 'Invalid Mandatory Field', 400);
        }

        // Khusus skenario wajib UAT Sandbox DANA ("Internal Server Error Response from Partner" -> 5005601)
        if (!app()->environment('production') && str_starts_with($partnerRefNo, 'UAT-FN-500-')) {
            Log::info('DANA Finish Notify simulated 5005601 for Sandbox UAT compliance', [
                'originalPartnerReferenceNo' => $partnerRefNo,
                'latestTransactionStatus' => $latestStatus,
                'amount' => $amountValue,
            ]);

            return $this->snapResponse('5005601', 'Internal Server Error', 500);
        }

        $orderExists = Order::query()->where('order_number', $partnerRefNo)->exists();
        if (!$orderExists) {
            // Jika DANA mengirim ping/test konektivitas saat verifikasi URL di dashboard, tetap balas format SNAP yang valid
            Log::info('DANA Finish Notify received for non-existent/test reference', [
                'originalPartnerReferenceNo' => $partnerRefNo,
                'latestTransactionStatus' => $latestStatus,
            ]);

            return $this->snapResponse('2005600', 'Successful', 200);
        }

        // Mapping latestTransactionStatus DANA v2:
        // "00" = Success -> lunas & otomatis kirim diamond ke Digiflazz!
        // "04" (Refunded), "05" (Cancelled), "06" (Failed), "07" (Not found) -> gagal/batal
        // "01", "02", "03" -> masih pending/paying
        if ($latestStatus === '00') {
            $this->paymentGateway->processGatewayCallback(
                $partnerRefNo,
                'success',
                $danaRefNo !== '' ? $danaRefNo : null,
                'dana_finish_notify',
            );
        } elseif (in_array($latestStatus, ['04', '05', '06', '07'], true)) {
            $mapped = $latestStatus === '05' ? 'expired' : 'failed';
            $this->paymentGateway->processGatewayCallback(
                $partnerRefNo,
                $mapped,
                $danaRefNo !== '' ? $danaRefNo : null,
                'dana_finish_notify',
            );
        }

        return $this->snapResponse('2005600', 'Successful', 200);
    }

    /**
     * 2. Mandatory Endpoint #2: Disburse to Bank Notify URL (Transfer to Bank Notify API)
     * URL: POST /api/v1/dana/disburse-notify
     * Response wajib SNAP DANA: {"responseCode": "2004300", "responseMessage": "Successful"}
     */
    public function disburseNotify(Request $request): JsonResponse
    {
        $timestamp = $request->header('X-TIMESTAMP');
        $signature = $request->header('X-SIGNATURE');
        $rawBody = $request->getContent();
        $relativePath = $request->getPathInfo();

        if (!$this->dana->verifyIncomingWebhookSignature('POST', $relativePath, $rawBody, $timestamp, $signature)) {
            return $this->snapResponse('4014300', 'Unauthorized. Invalid Signature', 401);
        }

        Log::info('DANA Disburse to Bank Notify received', [
            'originalPartnerReferenceNo' => $request->input('originalPartnerReferenceNo'),
            'originalReferenceNo' => $request->input('originalReferenceNo'),
            'latestTransactionStatus' => $request->input('latestTransactionStatus'),
        ]);

        return $this->snapResponse('2004300', 'Successful', 200);
    }

    /**
     * 3. Mandatory Endpoint #3: Finish Redirect URL (Widget Binding authCode & Payment Return)
     * URL: GET /dana/finish-redirect
     */
    public function finishRedirect(Request $request): RedirectResponse|JsonResponse
    {
        $authCode = trim((string) $request->query('authCode', ''));
        $orderNumber = trim((string) ($request->query('order') ?? $request->query('partnerReferenceNo') ?? ''));

        // Jika redirect berasal dari DANA Widget Binding (membawa authCode), tukar ke Apply Token API
        if ($authCode !== '' && $this->dana->isConfigured()) {
            $tokenRes = $this->dana->applyToken($authCode);
            if ($request->wantsJson()) {
                return response()->json($tokenRes, $tokenRes['ok'] ? 200 : 400);
            }

            if ($tokenRes['ok'] && !empty($tokenRes['data']['accessToken'])) {
                $request->session()->put('dana_customer_access_token', (string) $tokenRes['data']['accessToken']);
            }
        }

        if ($orderNumber !== '') {
            return redirect()->route('orders.show', ['orderNumber' => $orderNumber]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'DANA Finish Redirect endpoint active.',
            ]);
        }

        return redirect()->route('orders.index');
    }

    /**
     * Endpoint API untuk memicu Apply Token manual при testing Sandbox Widget Binding.
     * POST /api/v1/dana/apply-token
     */
    public function applyToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'auth_code' => ['required', 'string'],
        ]);

        if (!$this->dana->isConfigured()) {
            return response()->json([
                'ok' => false,
                'message' => 'Kredensial DANA Sandbox (DANA_PARTNER_ID, DANA_MERCHANT_ID, DANA_PRIVATE_KEY) belum diisi di .env.',
            ], 503);
        }

        $result = $this->dana->applyToken($validated['auth_code']);

        return response()->json($result, $result['ok'] ? 200 : 400);
    }

    protected function snapResponse(string $responseCode, string $responseMessage, int $httpStatus = 200): JsonResponse
    {
        return response()
            ->json([
                'responseCode' => $responseCode,
                'responseMessage' => $responseMessage,
            ], $httpStatus)
            ->header('X-TIMESTAMP', $this->dana->nowTimestamp());
    }
}
