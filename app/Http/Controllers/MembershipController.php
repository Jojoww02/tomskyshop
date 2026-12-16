<?php

namespace App\Http\Controllers;

use App\Models\Buyer;
use App\Models\Game;
use App\Models\MembershipRequest;
use App\Models\Product;
use App\Services\MembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MembershipController extends Controller
{
    public function index(Request $request, MembershipService $membership): Response
    {
        $buyer = Buyer::resolveForUser($request->user());
        $config = $membership->getMembershipConfig();
        $disabledPayments = $membership->getDisabledPayments();
        $tier = $buyer->membership_tier ?: Buyer::TIER_REGULAR;

        $requests = $buyer->membershipRequests()
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (MembershipRequest $r) => [
                'id' => $r->id,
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
                'processed_at' => $r->processed_at,
                'created_at' => $r->created_at,
            ]);

        return Inertia::render('membership/index', [
            'buyer' => [
                'id' => $buyer->id,
                'name' => $buyer->name,
                'email' => $buyer->email,
                'balance' => (int) $buyer->balance,
                'membership_tier' => $tier,
                'membership_tier_name' => $membership->getTierDisplayName($tier, $config),
                'discount_percent' => $membership->getBuyerMembershipDiscount($buyer, $config),
            ],
            'membershipConfig' => $config,
            'disabledPayments' => $disabledPayments,
            'allowedPayments' => MembershipService::ALLOWED_PAYMENT_METHODS,
            'manualAccounts' => array_values((array) config('services.wallet.manual_accounts', [])),
            'requests' => $requests,
        ]);
    }

    public function upgrade(Request $request, MembershipService $membership): RedirectResponse|JsonResponse
    {
        // Support both snake_case (Inertia) and camelCase (REST API Blueprint)
        $normalizedInput = [
            'target_tier' => $request->input('target_tier', $request->input('targetTier')),
            'payment_method' => $request->input('payment_method', $request->input('paymentMethod')),
            'proof_url' => $request->input('proof_url', $request->input('proofUrl')),
            'note' => $request->input('note'),
        ];

        $validated = validator($normalizedInput, [
            'target_tier' => ['required', 'string', 'in:tom,tomtom,tomtomtom'],
            'payment_method' => ['required', 'string', 'max:40'],
            'proof_url' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ])->validate();

        // Identitas diambil murni dari session/Sanctum user login (bukan dari request body)
        $buyer = Buyer::resolveForUser($request->user());

        $membershipRequest = $membership->upgradeMembership(
            buyer: $buyer,
            targetTier: $validated['target_tier'],
            paymentMethod: $validated['payment_method'],
            proofUrl: $validated['proof_url'] ?? null,
            note: $validated['note'] ?? null,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        $tierName = $membership->getTierDisplayName($membershipRequest->target_tier);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'ok' => true,
                'message' => $membershipRequest->status === MembershipRequest::STATUS_APPROVED
                    ? "Selamat! Membership berhasil di-upgrade ke {$tierName}."
                    : "Permintaan upgrade {$membershipRequest->id} dibuat dan menunggu verifikasi Admin.",
                'data' => $membershipRequest,
                'buyer' => $buyer->fresh(),
            ], $membershipRequest->status === MembershipRequest::STATUS_APPROVED ? 200 : 201);
        }

        $flashMessage = $membershipRequest->status === MembershipRequest::STATUS_APPROVED
            ? "Selamat! Akun Anda langsung naik ke {$tierName}. Diskon member aktif otomatis di seluruh produk!"
            : sprintf(
                'Permintaan upgrade %s ke %s berhasil dibuat! Silakan transfer tepat Rp%s via %s untuk diverifikasi Admin.',
                $membershipRequest->id,
                $tierName,
                number_format((int) $membershipRequest->final_amount, 0, ',', '.'),
                $membershipRequest->payment_method,
            );

        return redirect()
            ->route('membership.index')
            ->with('success', $flashMessage);
    }

    public function updateProof(Request $request, MembershipRequest $membershipRequest): RedirectResponse
    {
        $buyer = Buyer::resolveForUser($request->user());
        abort_unless($membershipRequest->buyer_id === $buyer->id, 403);

        if ($membershipRequest->status !== MembershipRequest::STATUS_PENDING) {
            return redirect()
                ->route('membership.index')
                ->with('error', 'Bukti transfer hanya dapat diperbarui untuk request yang masih Pending.');
        }

        $validated = $request->validate([
            'proof_url' => ['required', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $membershipRequest->update([
            'proof_url' => trim($validated['proof_url']),
            'note' => !empty($validated['note']) ? trim($validated['note']) : $membershipRequest->note,
        ]);

        return redirect()
            ->route('membership.index')
            ->with('success', "Bukti pembayaran untuk {$membershipRequest->id} berhasil disimpan.");
    }

    /**
     * Halaman & API Daftar Harga Perbandingan Tier (Reguler, Tier Tom, Tier TomTom, Tier TomTomTom).
     */
    public function priceTable(Request $request, MembershipService $membership, \App\Services\DigiflazzService $digiflazz): Response|JsonResponse
    {
        $digiflazz->autoSyncCatalog();

        $config = $membership->getMembershipConfig();
        $selectedGameSlug = trim((string) $request->query('game', ''));
        $buyer = $request->user() ? Buyer::resolveForUser($request->user()) : null;

        $games = Game::query()
            ->with(['category:id,name,slug'])
            ->active()
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'image_url', 'category_id'])
            ->map(fn (Game $game) => [
                'id' => $game->id,
                'name' => $game->name,
                'slug' => $game->slug,
                'image_url' => $game->image_url,
                'catalog_group' => \App\Services\DigiflazzService::isVoucherCategorySlug($game->category?->slug)
                    ? 'voucher'
                    : 'game',
            ])
            ->values();

        $productsQuery = Product::query()
            ->with(['game.category'])
            ->whereHas('game', fn ($q) => $q->active())
            ->active()
            ->orderBy('game_id')
            ->orderBy('price');

        if ($selectedGameSlug !== '') {
            $productsQuery->whereHas('game', fn ($q) => $q->where('slug', $selectedGameSlug));
        }

        $rows = $productsQuery->get()->map(function (Product $product) use ($membership, $config) {
            $tiers = $membership->calculateAllTierPrices($product, $config);

            return [
                'id' => $product->id,
                'sku' => $product->buyer_sku_code,
                'name' => $product->name,
                'game_name' => $product->game?->name ?? '-',
                'game_slug' => $product->game?->slug ?? '',
                'catalog_group' => \App\Services\DigiflazzService::isVoucherCategorySlug($product->game?->category?->slug)
                    ? 'voucher'
                    : 'game',
                'in_stock' => $product->stock === -1 || $product->stock > 0,
                'is_flash_sale_active' => $product->isFlashSaleActive(),
                'prices' => $tiers,
            ];
        })->values();

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'ok' => true,
                'membership_config' => $config,
                'current_tier' => $buyer?->membership_tier ?? Buyer::TIER_REGULAR,
                'items' => $rows,
            ]);
        }

        return Inertia::render('price-table/index', [
            'games' => $games,
            'selectedGame' => $selectedGameSlug ?: null,
            'membershipConfig' => $config,
            'currentTier' => $buyer?->membership_tier ?? Buyer::TIER_REGULAR,
            'items' => $rows,
        ]);
    }
}
