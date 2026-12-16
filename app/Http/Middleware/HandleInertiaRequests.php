<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $user = $request->user();
        $buyer = null;
        if ($user) {
            try {
                $resolved = \App\Models\Buyer::resolveForUser($user);
                $membership = app(\App\Services\MembershipService::class);
                $tier = $resolved->membership_tier ?: \App\Models\Buyer::TIER_REGULAR;
                $buyer = [
                    'id' => $resolved->id,
                    'balance' => (int) $resolved->balance,
                    'phone' => $resolved->phone,
                    'status' => $resolved->status,
                    'membership_tier' => $tier,
                    'membership_tier_name' => $membership->getTierDisplayName($tier),
                    'membership_discount_percent' => $membership->getBuyerMembershipDiscount($resolved),
                ];
            } catch (\Throwable) {
                $buyer = null;
            }
        }

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $user,
                'buyer' => $buyer,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'searchableGames' => fn () => $this->resolveSearchableGames(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function resolveSearchableGames(): array
    {
        try {
            return \App\Models\Game::with(['category:id,name,slug'])
                ->active()
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug', 'image_url', 'category_id'])
                ->map(fn (\App\Models\Game $game) => [
                    'id' => $game->id,
                    'name' => $game->name,
                    'slug' => $game->slug,
                    'image_url' => $game->image_url,
                    'catalog_group' => \App\Services\DigiflazzService::isVoucherCategorySlug($game->category?->slug)
                        ? 'voucher'
                        : 'game',
                    'category' => $game->category ? [
                        'name' => $game->category->name,
                        'slug' => $game->category->slug,
                    ] : null,
                ])
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
