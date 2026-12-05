<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\ConfirmPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\PaymentGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Payment::with('order');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $payments = $query->orderBy('created_at', 'desc')->paginate(15);

        return PaymentResource::collection($payments);
    }

    public function show(string $orderId): PaymentResource
    {
        $payment = Payment::where('order_id', $orderId)
            ->orWhere('id', $orderId)
            ->firstOrFail();

        return new PaymentResource($payment->load('order'));
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $order = Order::findOrFail($validated['order_id']);

        if ($order->payment_status === Order::PAYMENT_STATUS_PAID) {
            return response()->json([
                'message' => 'Order already paid',
            ], 400);
        }

        $paymentMethod = PaymentMethod::where('code', $validated['payment_method'])->first();

        if (!$paymentMethod) {
            return response()->json([
                'message' => 'Invalid payment method',
            ], 400);
        }

        DB::beginTransaction();
        try {
            $payment = Payment::create([
                'order_id' => $order->id,
                'payment_method' => $validated['payment_method'],
                'payment_number' => $this->generatePaymentNumber($validated['payment_method']),
                'amount' => $order->final_amount,
                'status' => Payment::STATUS_PENDING,
            ]);

            $order->update([
                'payment_method' => $validated['payment_method'],
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Payment created successfully',
                'data' => new PaymentResource($payment->load('order')),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Failed to create payment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function confirm(ConfirmPaymentRequest $request, PaymentGatewayService $paymentGateway): JsonResponse
    {
        $validated = $request->validated();

        $order = Order::findOrFail($validated['order_id']);
        $payment = Payment::where('order_id', $order->id)->first();

        if (!$payment) {
            return response()->json([
                'message' => 'Payment not found',
            ], 404);
        }

        if (!empty($validated['payment_proof'])) {
            $payment->update([
                'payment_proof_url' => $validated['payment_proof'],
            ]);
        }

        $result = $paymentGateway->processGatewayCallback(
            $order->order_number,
            'success',
            $validated['payment_reference'] ?? null,
            'api_confirm',
        );

        return response()->json([
            'message' => 'Payment confirmed successfully',
            'data' => new PaymentResource($result['order']->payment->load('order')),
        ]);
    }

    public function callback(Request $request, PaymentGatewayService $paymentGateway): JsonResponse
    {
        $signature = $request->header('X-Payment-Signature');
        if (!$paymentGateway->verifyCallbackSignature($request->getContent(), $signature)) {
            return response()->json(['message' => 'Invalid payment webhook signature'], 401);
        }

        $validated = $request->validate([
            'order_number' => ['nullable', 'string'],
            'order_id' => ['nullable'],
            'status' => ['required', 'in:pending,success,paid,settlement,failed,expired,cancel,cancelled'],
            'payment_reference' => ['nullable', 'string'],
        ]);

        $identifier = (string) ($validated['order_number'] ?? $validated['order_id'] ?? '');
        if ($identifier === '') {
            return response()->json(['message' => 'order_number or order_id is required'], 422);
        }

        if ($validated['status'] === 'pending') {
            return response()->json(['message' => 'Callback pending acknowledged']);
        }

        $result = $paymentGateway->processGatewayCallback(
            $identifier,
            $validated['status'],
            $validated['payment_reference'] ?? null,
            'webhook',
        );

        return response()->json([
            'message' => 'Callback processed',
            'order_number' => $result['order']->order_number,
            'status' => $result['order']->status,
            'payment_status' => $result['order']->payment_status,
        ]);
    }

    private function generatePaymentNumber(string $method): string
    {
        $prefix = match ($method) {
            'bca' => 'BCA',
            'bni' => 'BNI',
            'bri' => 'BRI',
            'mandiri' => 'MANDIRI',
            'gopay' => 'GOPAY',
            'ovo' => 'OVO',
            'dana' => 'DANA',
            'shopeepay' => 'SPP',
            'tsel', 'xl' => 'PULSA',
            default => 'PAY',
        };

        return $prefix . now()->format('YmdHis') . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
    }
}
