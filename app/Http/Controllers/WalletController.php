<?php

namespace App\Http\Controllers;

use App\Models\Buyer;
use App\Models\Deposit;
use App\Services\FonnteService;
use App\Services\TurnstileService;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function index(Request $request, TurnstileService $turnstile): Response
    {
        $buyer = Buyer::resolveForUser($request->user());

        $deposits = $buyer->deposits()
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (Deposit $d) => [
                'id' => $d->id,
                'deposit_code' => $d->deposit_code,
                'amount' => (int) $d->amount,
                'unique_code' => (int) $d->unique_code,
                'final_amount' => (int) $d->final_amount,
                'payment_method' => $d->payment_method,
                'sender_name' => $d->sender_name,
                'proof_url' => $d->proof_url,
                'status' => $d->status,
                'admin_notes' => $d->admin_notes,
                'approved_at' => $d->approved_at,
                'rejected_at' => $d->rejected_at,
                'created_at' => $d->created_at,
            ]);

        $transactions = $buyer->transactions()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn ($tx) => [
                'id' => $tx->id,
                'trx_code' => $tx->trx_code,
                'type' => $tx->type,
                'direction' => $tx->direction,
                'amount' => (int) $tx->amount,
                'balance_before' => (int) $tx->balance_before,
                'balance_after' => (int) $tx->balance_after,
                'flow_status' => $tx->flow_status,
                'description' => $tx->description,
                'created_at' => $tx->created_at,
            ]);

        return Inertia::render('wallet/index', [
            'buyer' => [
                'id' => $buyer->id,
                'name' => $buyer->name,
                'email' => $buyer->email,
                'phone' => $buyer->phone,
                'balance' => (int) $buyer->balance,
                'status' => $buyer->status,
                'failed_gift_card_attempts' => (int) $buyer->failed_gift_card_attempts,
                'gift_card_locked_until' => $buyer->gift_card_locked_until,
            ],
            'deposits' => $deposits,
            'transactions' => $transactions,
            'manualAccounts' => array_values((array) config('services.wallet.manual_accounts', [])),
            'depositLimits' => [
                'min' => (int) config('services.wallet.min_deposit', 10000),
                'max' => (int) config('services.wallet.max_deposit', 10000000),
            ],
            'turnstileSiteKey' => $turnstile->getSiteKey(),
        ]);
    }

    public function storeDeposit(Request $request, WalletService $wallet): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1000'],
            'payment_method' => ['required', 'string', 'in:BCA,MANDIRI,BRI,BNI,EWALLET,QRIS_MANUAL'],
            'sender_name' => ['required', 'string', 'max:120'],
            'proof_url' => ['nullable', 'string', 'max:500'],
        ]);

        $buyer = Buyer::resolveForUser($request->user());

        $deposit = $wallet->createManualDeposit(
            buyer: $buyer,
            amount: (int) $validated['amount'],
            paymentMethod: $validated['payment_method'],
            senderName: $validated['sender_name'],
            proofUrl: $validated['proof_url'] ?? null,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('wallet.index')
            ->with(
                'success',
                sprintf(
                    'Permintaan isi saldo %s dibuat! Silakan transfer tepat Rp%s ke rekening %s agar cepat diverifikasi Admin.',
                    $deposit->deposit_code,
                    number_format((int) $deposit->final_amount, 0, ',', '.'),
                    $deposit->payment_method,
                ),
            );
    }

    public function updateDepositProof(Request $request, Deposit $deposit): RedirectResponse
    {
        $buyer = Buyer::resolveForUser($request->user());
        abort_unless($deposit->buyer_id === $buyer->id, 403);

        if ($deposit->status !== Deposit::STATUS_PENDING) {
            return redirect()
                ->route('wallet.index')
                ->with('error', 'Bukti transfer hanya dapat diperbarui untuk deposit yang masih PENDING.');
        }

        $validated = $request->validate([
            'sender_name' => ['required', 'string', 'max:120'],
            'proof_url' => ['required', 'string', 'max:500'],
        ]);

        $deposit->update([
            'sender_name' => trim($validated['sender_name']),
            'proof_url' => trim($validated['proof_url']),
        ]);

        return redirect()
            ->route('wallet.index')
            ->with('success', "Bukti transfer untuk {$deposit->deposit_code} berhasil disimpan.");
    }

    public function redeemGiftCard(Request $request, WalletService $wallet): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'cf_turnstile_response' => ['nullable', 'string'],
        ]);

        $buyer = Buyer::resolveForUser($request->user());

        // Anti-Mass-Click Mutex Lock: tolak request paralel beruntun sebelum menyentuh database
        $lock = Cache::lock("mutex:giftcard:redeem:{$buyer->id}", 5);
        if (!$lock->get()) {
            throw ValidationException::withMessages([
                'code' => 'Permintaan klaim sebelumnya masih diproses. Mohon jangan melakukan spam klik.',
            ])->status(429);
        }

        try {
            $card = $wallet->redeemGiftCard(
                buyer: $buyer,
                rawCode: $validated['code'],
                turnstileToken: $validated['cf_turnstile_response'] ?? null,
                ip: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } finally {
            $lock->release();
        }

        return redirect()
            ->route('wallet.index')
            ->with(
                'success',
                sprintf(
                    'Berhasil klaim Gift Card! Saldo Rp%s telah masuk ke Wallet Anda.',
                    number_format((int) $card->amount, 0, ',', '.'),
                ),
            );
    }

    public function updatePhone(Request $request, FonnteService $fonnte): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:9', 'max:25'],
        ]);

        $normalized = $fonnte->normalizePhone($validated['phone']);
        if (strlen($normalized) < 10) {
            return redirect()
                ->route('wallet.index')
                ->withErrors(['phone' => 'Format nomor WhatsApp tidak valid.']);
        }

        $user = $request->user();
        $buyer = Buyer::resolveForUser($user);

        $buyer->update(['phone' => $normalized]);
        $user->update(['phone' => $normalized]);

        return redirect()
            ->route('wallet.index')
            ->with('success', "Nomor WhatsApp notifikasi ({$normalized}) berhasil disimpan.");
    }
}
