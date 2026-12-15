<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Services\FonnteService;
use App\Services\PaymentGatewayService;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        $orders = Order::query()
            ->with(['user', 'game', 'product', 'payment'])
            ->when($request->string('status')->toString(), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->through(function (Order $order) {
                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'target_user_id' => $order->target_user_id,
                    'target_nickname' => $order->target_nickname,
                    'quantity' => $order->quantity,
                    'final_amount' => (float) $order->final_amount,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'payment_method' => $order->payment_method,
                    'payment_proof_url' => $order->payment_proof_url,
                    'created_at' => $order->created_at,
                    'user' => $order->user ? [
                        'id' => $order->user->id,
                        'name' => $order->user->name,
                        'email' => $order->user->email,
                    ] : null,
                    'game' => $order->game ? [
                        'id' => $order->game->id,
                        'name' => $order->game->name,
                    ] : null,
                    'product' => $order->product ? [
                        'id' => $order->product->id,
                        'name' => $order->product->name,
                    ] : null,
                    'payment' => $order->payment ? [
                        'id' => $order->payment->id,
                        'status' => $order->payment->status,
                        'payment_number' => $order->payment->payment_number,
                        'amount' => (float) $order->payment->amount,
                        'paid_at' => $order->payment->paid_at,
                    ] : null,
                ];
            });

        return Inertia::render('admin/orders/index', [
            'orders' => $orders,
            'filters' => [
                'status' => $request->string('status')->toString() ?: null,
            ],
            'statusOptions' => [
                Order::STATUS_PENDING,
                Order::STATUS_PROCESSING,
                Order::STATUS_COMPLETED,
                Order::STATUS_FAILED,
                Order::STATUS_CANCELLED,
            ],
        ]);
    }

    public function show(Order $order): Response
    {
        $order->load(['user', 'game', 'product', 'payment', 'promoUsage.promo']);

        return Inertia::render('admin/orders/show', [
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'target_user_id' => $order->target_user_id,
                'target_nickname' => $order->target_nickname,
                'buyer_phone' => $order->buyer_phone,
                'quantity' => $order->quantity,
                'total_amount' => (float) $order->total_amount,
                'discount_amount' => (float) $order->discount_amount,
                'final_amount' => (float) $order->final_amount,
                'sell_price_rupiah' => (int) ($order->sell_price_rupiah ?: round((float) $order->final_amount)),
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'payment_method' => $order->payment_method,
                'payment_proof_url' => $order->payment_proof_url,
                'paid_at' => $order->paid_at,
                'digiflazz_status' => $order->digiflazz_status,
                'digiflazz_sn' => $order->digiflazz_sn,
                'digiflazz_message' => $order->digiflazz_message,
                'admin_notes' => $order->admin_notes,
                'created_at' => $order->created_at,
                'updated_at' => $order->updated_at,
                'user' => $order->user ? [
                    'id' => $order->user->id,
                    'name' => $order->user->name,
                    'email' => $order->user->email,
                ] : null,
                'game' => $order->game ? [
                    'id' => $order->game->id,
                    'name' => $order->game->name,
                ] : null,
                'product' => $order->product ? [
                    'id' => $order->product->id,
                    'name' => $order->product->name,
                ] : null,
                'payment' => $order->payment ? [
                    'id' => $order->payment->id,
                    'status' => $order->payment->status,
                    'payment_number' => $order->payment->payment_number,
                    'amount' => (float) $order->payment->amount,
                    'paid_at' => $order->payment->paid_at,
                    'payment_reference' => $order->payment->payment_reference,
                    'metadata' => $order->payment->metadata,
                ] : null,
                'promo' => $order->promoUsage && $order->promoUsage->promo ? [
                    'code' => $order->promoUsage->promo->code,
                    'discount_amount' => (float) $order->promoUsage->discount_amount,
                ] : null,
            ],
            'statusOptions' => [
                Order::STATUS_PENDING,
                Order::STATUS_PROCESSING,
                Order::STATUS_COMPLETED,
                Order::STATUS_FAILED,
                Order::STATUS_CANCELLED,
            ],
        ]);
    }

    public function updateStatus(
        Request $request,
        Order $order,
        WalletService $wallet,
        FonnteService $fonnte,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', 'in:pending,processing,completed,failed,cancelled'],
            'admin_notes' => ['nullable', 'string'],
        ]);

        $wasPaid = $order->payment_status === Order::PAYMENT_STATUS_PAID;

        $order->update([
            'status' => $data['status'],
            'admin_notes' => $data['admin_notes'] ?? $order->admin_notes,
        ]);

        if ($data['status'] === Order::STATUS_COMPLETED) {
            $order->update([
                'payment_status' => Order::PAYMENT_STATUS_PAID,
                'flow_status' => Order::FLOW_SUCCESS,
                'paid_at' => $order->paid_at ?? now(),
            ]);

            if ($order->payment) {
                $order->payment->update([
                    'status' => Payment::STATUS_SUCCESS,
                    'paid_at' => $order->payment->paid_at ?? now(),
                ]);
            }

            $fonnte->notifyOrderFulfillmentResult($order->fresh() ?? $order, false);
        }

        if (in_array($data['status'], [Order::STATUS_FAILED, Order::STATUS_CANCELLED], true)) {
            if ($wasPaid) {
                $reason = 'Order dibatalkan/digagalkan oleh Admin'
                    . (!empty($data['admin_notes']) ? ": {$data['admin_notes']}" : '');
                $refund = $wallet->autoRefundOrderIfEligible(
                    orderId: $order->id,
                    reason: $reason,
                    actorUserId: $request->user()?->id,
                    ip: $request->ip(),
                    userAgent: $request->userAgent(),
                );
                $fonnte->notifyOrderFulfillmentResult($order->fresh() ?? $order, (bool) ($refund['refunded'] ?? false));
            } else {
                $order->update([
                    'payment_status' => Order::PAYMENT_STATUS_FAILED,
                    'flow_status' => Order::FLOW_FAILED,
                ]);

                if ($order->payment) {
                    $order->payment->update([
                        'status' => Payment::STATUS_FAILED,
                    ]);
                }
            }
        }

        return redirect()->route('admin.orders.show', $order->order_number);
    }

    public function approveManualPayment(
        Request $request,
        Order $order,
        PaymentGatewayService $paymentGateway,
    ): RedirectResponse {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($order->payment_status === Order::PAYMENT_STATUS_PAID) {
            return back()->withErrors(['approve' => 'Pembayaran order ini sudah disetujui sebelumnya.']);
        }

        if ($order->status !== Order::STATUS_PENDING || $order->payment_status !== Order::PAYMENT_STATUS_UNPAID) {
            return back()->withErrors(['approve' => 'Order tidak berada dalam status menunggu verifikasi pembayaran.']);
        }

        $reference = 'MANUAL-ADMIN-' . $request->user()->id . '-' . now()->format('YmdHis');
        $result = $paymentGateway->processGatewayCallback(
            $order->order_number,
            'success',
            $reference,
            'admin_manual_transfer',
        );

        /** @var Order $updatedOrder */
        $updatedOrder = $result['order'];
        $noteText = !empty($validated['admin_notes'])
            ? 'Bukti transfer disetujui Admin: ' . trim((string) $validated['admin_notes'])
            : 'Bukti transfer manual disetujui oleh Admin (' . $request->user()->name . ')';

        $updatedOrder->update(['admin_notes' => $noteText]);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'buyer_id' => $updatedOrder->buyer_id,
            'action' => 'ORDER_MANUAL_PAYMENT_APPROVED',
            'target_type' => 'order',
            'target_id' => (string) $updatedOrder->id,
            'amount' => (int) ($updatedOrder->payment?->amount ?? $updatedOrder->sell_price_rupiah ?: round((float) $updatedOrder->final_amount)),
            'reason' => $noteText,
            'new_values' => [
                'order_number' => $updatedOrder->order_number,
                'payment_reference' => $reference,
                'payment_proof_url' => $updatedOrder->payment_proof_url,
                'status' => $updatedOrder->status,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        return redirect()
            ->route('admin.orders.show', $order->order_number)
            ->with('success', 'Bukti transfer berhasil di-approve! Pesanan telah diteruskan otomatis ke supplier game.');
    }

    public function rejectManualPayment(
        Request $request,
        Order $order,
        PaymentGatewayService $paymentGateway,
        FonnteService $fonnte,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        if ($order->status !== Order::STATUS_PENDING || $order->payment_status !== Order::PAYMENT_STATUS_UNPAID) {
            return back()->withErrors(['reason' => 'Hanya order pending (belum lunas) yang dapat ditolak bukti transfernya.']);
        }

        $reason = trim((string) $validated['reason']);
        $result = $paymentGateway->processGatewayCallback(
            $order->order_number,
            'failed',
            null,
            'admin_manual_rejected',
        );

        /** @var Order $updatedOrder */
        $updatedOrder = $result['order'];
        $updatedOrder->update([
            'admin_notes' => 'Bukti transfer ditolak Admin: ' . $reason,
        ]);

        if ($updatedOrder->payment) {
            $meta = is_array($updatedOrder->payment->metadata) ? $updatedOrder->payment->metadata : [];
            $meta['rejection_reason'] = $reason;
            $meta['rejected_by'] = $request->user()->name;
            $meta['rejected_at'] = now()->toIso8601String();
            $updatedOrder->payment->update(['metadata' => $meta]);
        }

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'buyer_id' => $updatedOrder->buyer_id,
            'action' => 'ORDER_MANUAL_PAYMENT_REJECTED',
            'target_type' => 'order',
            'target_id' => (string) $updatedOrder->id,
            'amount' => (int) ($updatedOrder->payment?->amount ?? $updatedOrder->sell_price_rupiah ?: round((float) $updatedOrder->final_amount)),
            'reason' => $reason,
            'new_values' => [
                'order_number' => $updatedOrder->order_number,
                'payment_proof_url' => $updatedOrder->payment_proof_url,
                'status' => $updatedOrder->status,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        $buyerPhone = $fonnte->resolveOrderPhone($updatedOrder);
        if ($buyerPhone !== '') {
            $fonnte->sendMessage($buyerPhone, implode("\n", [
                'Mohon maaf kak, bukti transfer untuk order kamu belum dapat kami setujui.',
                "Invoice: {$updatedOrder->order_number}",
                "Alasan: {$reason}",
                'Silakan buat pesanan baru atau hubungi Admin TomSkyShop jika ada kendala.',
            ]));
        }

        return redirect()
            ->route('admin.orders.show', $order->order_number)
            ->with('success', 'Bukti transfer telah ditolak dan stok/kupon pesanan telah dikembalikan.');
    }
}

