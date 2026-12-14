<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Buyer;
use App\Models\MembershipRequest;
use App\Services\MembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MembershipManagementController extends Controller
{
    public function index(MembershipService $membership): Response
    {
        $config = $membership->getMembershipConfig();
        $disabledPayments = $membership->getDisabledPayments();

        $requests = MembershipRequest::query()
            ->with(['buyer', 'processor'])
            ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (MembershipRequest $r) => [
                'id' => $r->id,
                'buyer_id' => $r->buyer_id,
                'buyer_username' => $r->buyer_username,
                'buyer_name' => $r->buyer_name,
                'current_tier' => $r->current_tier,
                'target_tier' => $r->target_tier,
                'target_tier_name' => $membership->getTierDisplayName($r->target_tier, $config),
                'amount' => (int) $r->amount,
                'unique_code' => (int) $r->unique_code,
                'final_amount' => (int) $r->final_amount,
                'payment_method' => $r->payment_method,
                'proof_url' => $r->proof_url,
                'status' => $r->status,
                'note' => $r->note,
                'processor_name' => $r->processor?->name,
                'processed_at' => $r->processed_at,
                'created_at' => $r->created_at,
            ]);

        $buyers = Buyer::query()
            ->orderByRaw("CASE membership_tier WHEN 'tomtomtom' THEN 0 WHEN 'tomtom' THEN 1 WHEN 'tom' THEN 2 ELSE 3 END")
            ->orderByDesc('balance')
            ->limit(60)
            ->get()
            ->map(fn (Buyer $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'email' => $b->email,
                'phone' => $b->phone,
                'balance' => (int) $b->balance,
                'status' => $b->status,
                'membership_tier' => $b->membership_tier ?: Buyer::TIER_REGULAR,
                'membership_tier_name' => $membership->getTierDisplayName($b->membership_tier, $config),
                'membership_updated_at' => $b->membership_updated_at,
            ]);

        return Inertia::render('admin/membership/index', [
            'membershipConfig' => $config,
            'disabledPayments' => $disabledPayments,
            'allowedPayments' => MembershipService::ALLOWED_PAYMENT_METHODS,
            'requests' => $requests,
            'buyers' => $buyers,
        ]);
    }

    public function updateConfig(Request $request, MembershipService $membership): RedirectResponse|JsonResponse
    {
        $tiersInput = $request->input('tiers', $request->input('membershipConfig', []));
        $disabledInput = $request->input('disabled_payments', $request->input('disabledPayments', []));

        $validated = validator(
            [
                'tiers' => $tiersInput,
                'disabled_payments' => is_array($disabledInput) ? $disabledInput : [],
            ],
            [
                'tiers' => ['required', 'array'],
                'tiers.tom.name' => ['required', 'string', 'max:80'],
                'tiers.tom.discountPercent' => ['required', 'numeric', 'min:0', 'max:50'],
                'tiers.tom.price' => ['required', 'integer', 'min:1000'],
                'tiers.tomtom.name' => ['required', 'string', 'max:80'],
                'tiers.tomtom.discountPercent' => ['required', 'numeric', 'min:0', 'max:50'],
                'tiers.tomtom.price' => ['required', 'integer', 'min:1000'],
                'tiers.tomtomtom.name' => ['required', 'string', 'max:80'],
                'tiers.tomtomtom.discountPercent' => ['required', 'numeric', 'min:0', 'max:50'],
                'tiers.tomtomtom.price' => ['required', 'integer', 'min:1000'],
                'disabled_payments' => ['present', 'array'],
                'disabled_payments.*' => ['string'],
            ],
        )->validate();

        $updated = $membership->updateMembershipConfig(
            tiersInput: $validated['tiers'],
            disabledPaymentsInput: $validated['disabled_payments'],
            admin: $request->user(),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'ok' => true,
                'message' => 'Konfigurasi Membership berhasil diperbarui.',
                'data' => $updated,
            ]);
        }

        return redirect()
            ->route('admin.membership.index')
            ->with('success', 'Konfigurasi harga & diskon tier Membership berhasil diperbarui!');
    }

    public function updateBuyerTier(Request $request, Buyer $buyer, MembershipService $membership): RedirectResponse|JsonResponse
    {
        $tierInput = $request->input('membership_tier', $request->input('membershipTier'));
        $validated = validator(
            [
                'membership_tier' => $tierInput,
                'reason' => $request->input('reason'),
            ],
            [
                'membership_tier' => ['required', 'string', 'in:regular,tom,tomtom,tomtomtom'],
                'reason' => ['nullable', 'string', 'max:255'],
            ],
        )->validate();

        $updatedBuyer = $membership->adminUpdateBuyerTier(
            buyer: $buyer,
            targetTier: $validated['membership_tier'],
            admin: $request->user(),
            reason: $validated['reason'] ?? null,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        $tierName = $membership->getTierDisplayName($updatedBuyer->membership_tier);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'ok' => true,
                'message' => "Tier {$updatedBuyer->name} diperbarui ke {$tierName}.",
                'buyer' => $updatedBuyer,
            ]);
        }

        return redirect()
            ->route('admin.membership.index')
            ->with('success', "Tier member {$updatedBuyer->name} berhasil diubah menjadi {$tierName}.");
    }

    public function processRequestAction(
        Request $request,
        MembershipRequest $membershipRequest,
        MembershipService $membership,
    ): RedirectResponse|JsonResponse {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $processed = $membership->processMembershipRequestAction(
            requestId: $membershipRequest->id,
            action: $validated['action'],
            admin: $request->user(),
            note: $validated['note'] ?? null,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'ok' => true,
                'message' => "Permintaan {$processed->id} berhasil di-{$validated['action']}.",
                'data' => $processed,
            ]);
        }

        $msg = $processed->status === MembershipRequest::STATUS_APPROVED
            ? "Permintaan {$processed->id} disetujui! {$processed->buyer_name} sekarang berada di {$membership->getTierDisplayName($processed->target_tier)}."
            : "Permintaan {$processed->id} telah ditolak.";

        return redirect()
            ->route('admin.membership.index')
            ->with('success', $msg);
    }
}
