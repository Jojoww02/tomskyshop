<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Promo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PromoController extends Controller
{
    public function index(): Response
    {
        $promos = Promo::query()
            ->orderByDesc('is_active')
            ->orderByDesc('created_at')
            ->paginate(20)
            ->through(fn (Promo $promo) => [
                'id' => $promo->id,
                'code' => $promo->code,
                'name' => $promo->name,
                'description' => $promo->description,
                'type' => $promo->type,
                'discount_value' => (float) $promo->discount_value,
                'min_order_amount' => (float) $promo->min_order_amount,
                'max_discount' => $promo->max_discount !== null ? (float) $promo->max_discount : null,
                'usage_limit' => $promo->usage_limit,
                'used_count' => $promo->used_count,
                'start_date' => $promo->start_date?->toISOString(),
                'end_date' => $promo->end_date?->toISOString(),
                'is_active' => (bool) $promo->is_active,
                'is_currently_valid' => $promo->isValid(),
            ]);

        return Inertia::render('admin/promos/index', [
            'promos' => $promos,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/promos/form', [
            'mode' => 'create',
            'promo' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePromo($request);
        $data['code'] = strtoupper(trim($data['code']));
        $data['used_count'] = 0;

        Promo::create($data);

        return redirect()->route('admin.promos.index');
    }

    public function edit(Promo $promo): Response
    {
        return Inertia::render('admin/promos/form', [
            'mode' => 'edit',
            'promo' => [
                'id' => $promo->id,
                'code' => $promo->code,
                'name' => $promo->name,
                'description' => $promo->description,
                'type' => $promo->type,
                'discount_value' => (float) $promo->discount_value,
                'min_order_amount' => (float) $promo->min_order_amount,
                'max_discount' => $promo->max_discount !== null ? (float) $promo->max_discount : null,
                'usage_limit' => $promo->usage_limit,
                'used_count' => $promo->used_count,
                'start_date' => $promo->start_date?->toISOString(),
                'end_date' => $promo->end_date?->toISOString(),
                'is_active' => (bool) $promo->is_active,
            ],
        ]);
    }

    public function update(Request $request, Promo $promo): RedirectResponse
    {
        $data = $this->validatePromo($request, $promo);
        $data['code'] = strtoupper(trim($data['code']));

        $promo->update($data);

        return redirect()->route('admin.promos.index');
    }

    public function destroy(Promo $promo): RedirectResponse
    {
        $promo->delete();

        return redirect()->route('admin.promos.index');
    }

    private function validatePromo(Request $request, ?Promo $promo = null): array
    {
        $rules = [
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('promos', 'code')->ignore($promo?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'type' => ['required', 'in:percentage,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_active' => ['required', 'boolean'],
        ];

        $validated = $request->validate($rules);

        if ($validated['type'] === 'percentage' && (float) $validated['discount_value'] > 100) {
            abort(422, 'Persentase diskon tidak boleh melebihi 100%.');
        }

        $validated['min_order_amount'] = (float) ($validated['min_order_amount'] ?? 0);
        if ($validated['type'] === 'fixed') {
            $validated['max_discount'] = null;
        }

        return $validated;
    }
}
