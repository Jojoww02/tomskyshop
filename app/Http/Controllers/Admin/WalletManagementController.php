<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Buyer;
use App\Models\Deposit;
use App\Models\DigiflazzDeposit;
use App\Models\GiftCard;
use App\Services\DigiflazzService;
use App\Services\FonnteService;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WalletManagementController extends Controller
{
    public function index(
        DigiflazzService $digiflazz,
        FonnteService $fonnte,
    ): Response {
        $digiflazzSaldo = $digiflazz->getSaldoRupiah();

        $deposits = Deposit::query()
            ->with(['buyer', 'approver'])
            ->orderByRaw("CASE WHEN status = 'PENDING' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->limit(40)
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
                'digiflazz_saldo_snapshot' => $d->digiflazz_saldo_snapshot !== null ? (int) $d->digiflazz_saldo_snapshot : null,
                'admin_notes' => $d->admin_notes,
                'approved_at' => $d->approved_at,
                'rejected_at' => $d->rejected_at,
                'created_at' => $d->created_at,
                'buyer' => $d->buyer ? [
                    'id' => $d->buyer->id,
                    'name' => $d->buyer->name,
                    'email' => $d->buyer->email,
                    'balance' => (int) $d->buyer->balance,
                ] : null,
                'approver' => $d->approver ? [
                    'id' => $d->approver->id,
                    'name' => $d->approver->name,
                ] : null,
            ]);

        $digiflazzDeposits = DigiflazzDeposit::query()
            ->with(['requester'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (DigiflazzDeposit $t) => [
                'id' => $t->id,
                'bank' => $t->bank,
                'owner_name' => $t->owner_name,
                'requested_amount' => (int) $t->requested_amount,
                'transfer_amount' => $t->transfer_amount !== null ? (int) $t->transfer_amount : null,
                'notes' => $t->notes,
                'rc' => $t->rc,
                'status' => $t->status,
                'created_at' => $t->created_at,
                'requester_name' => $t->requester?->name,
            ]);

        $giftCards = GiftCard::query()
            ->with(['redeemedByBuyer', 'creator'])
            ->orderByDesc('created_at')
            ->limit(30)
            ->get()
            ->map(fn (GiftCard $g) => [
                'id' => $g->id,
                'code' => $g->code,
                'amount' => (int) $g->amount,
                'status' => $g->status,
                'expires_at' => $g->expires_at,
                'redeemed_at' => $g->redeemed_at,
                'notes' => $g->notes,
                'created_at' => $g->created_at,
                'redeemed_by' => $g->redeemedByBuyer ? [
                    'id' => $g->redeemedByBuyer->id,
                    'name' => $g->redeemedByBuyer->name,
                    'email' => $g->redeemedByBuyer->email,
                ] : null,
            ]);

        $buyers = Buyer::query()
            ->orderByDesc('balance')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (Buyer $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'email' => $b->email,
                'phone' => $b->phone,
                'balance' => (int) $b->balance,
                'status' => $b->status,
                'created_at' => $b->created_at,
            ]);

        $auditLogs = AuditLog::query()
            ->with(['actor', 'buyer'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'target_type' => $log->target_type,
                'target_id' => $log->target_id,
                'amount' => $log->amount !== null ? (int) $log->amount : null,
                'balance_before' => $log->balance_before !== null ? (int) $log->balance_before : null,
                'balance_after' => $log->balance_after !== null ? (int) $log->balance_after : null,
                'reason' => $log->reason,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at,
                'actor_name' => $log->actor?->name ?? 'SYSTEM',
                'buyer_name' => $log->buyer?->name,
                'buyer_email' => $log->buyer?->email,
            ]);

        return Inertia::render('admin/wallet/index', [
            'digiflazzSaldo' => $digiflazzSaldo,
            'fonnteConfigured' => $fonnte->isConfigured(),
            'deposits' => $deposits,
            'digiflazzDeposits' => $digiflazzDeposits,
            'giftCards' => $giftCards,
            'buyers' => $buyers,
            'auditLogs' => $auditLogs,
        ]);
    }

    public function approveDeposit(Request $request, Deposit $deposit, WalletService $wallet): RedirectResponse
    {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $approved = $wallet->approveManualDeposit(
            depositId: $deposit->id,
            admin: $request->user(),
            adminNotes: $validated['admin_notes'] ?? null,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('admin.wallet.index')
            ->with(
                'success',
                sprintf(
                    'Deposit %s berhasil disetujui! Saldo Rp%s telah dikreditkan secara atomik.',
                    $approved->deposit_code,
                    number_format((int) $approved->final_amount, 0, ',', '.'),
                ),
            );
    }

    public function rejectDeposit(Request $request, Deposit $deposit, WalletService $wallet): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $rejected = $wallet->rejectManualDeposit(
            depositId: $deposit->id,
            admin: $request->user(),
            reason: $validated['reason'],
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('admin.wallet.index')
            ->with('success', "Deposit {$rejected->deposit_code} telah ditolak.");
    }

    public function checkDigiflazzSaldo(DigiflazzService $digiflazz): RedirectResponse
    {
        $saldo = $digiflazz->getSaldoRupiah(true);
        if ($saldo === null) {
            return redirect()
                ->route('admin.wallet.index')
                ->with('error', 'Gagal mengecek saldo Digiflazz. Pastikan DIGIFLAZZ_USERNAME, DIGIFLAZZ_API_KEY, & Whitelist IP aktif.');
        }

        return redirect()
            ->route('admin.wallet.index')
            ->with('success', 'Saldo aktif Digiflazz saat ini: Rp' . number_format($saldo, 0, ',', '.'));
    }

    public function requestDigiflazzDeposit(Request $request, WalletService $wallet): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:200000'],
            'bank' => ['required', 'string', 'in:BCA,MANDIRI,BRI,BNI'],
            'owner_name' => ['required', 'string', 'min:3', 'max:150'],
        ]);

        $ticket = $wallet->requestDigiflazzDepositTicket(
            admin: $request->user(),
            amount: (int) $validated['amount'],
            bank: $validated['bank'],
            ownerName: $validated['owner_name'],
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('admin.wallet.index')
            ->with(
                'success',
                sprintf(
                    'Tiket Deposit Digiflazz %s berhasil dibuat! Transfer tepat Rp%s dengan berita transfer: %s',
                    $ticket->bank,
                    number_format((int) ($ticket->transfer_amount ?? $ticket->requested_amount), 0, ',', '.'),
                    $ticket->notes ?: '-',
                ),
            );
    }

    public function storeGiftCards(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1000', 'max:10000000'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'custom_code' => ['nullable', 'string', 'min:6', 'max:64', 'unique:gift_cards,code'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $admin = $request->user();
        $amount = (int) $validated['amount'];
        $customCode = !empty($validated['custom_code']) ? strtoupper(trim($validated['custom_code'])) : null;
        $quantity = $customCode ? 1 : (int) ($validated['quantity'] ?? 1);

        $createdCodes = DB::transaction(function () use ($validated, $admin, $amount, $customCode, $quantity, $request): array {
            $codes = [];
            for ($i = 0; $i < $quantity; $i++) {
                $code = $customCode ?: GiftCard::generateCode();
                while (GiftCard::where('code', $code)->exists()) {
                    $code = GiftCard::generateCode();
                }

                $card = GiftCard::create([
                    'code' => $code,
                    'amount' => $amount,
                    'status' => GiftCard::STATUS_ACTIVE,
                    'expires_at' => $validated['expires_at'] ?? null,
                    'created_by' => $admin->id,
                    'notes' => $validated['notes'] ?? null,
                ]);

                AuditLog::create([
                    'actor_user_id' => $admin->id,
                    'buyer_id' => null,
                    'action' => 'GIFT_CARD_CREATED',
                    'target_type' => 'gift_card',
                    'target_id' => $card->id,
                    'amount' => $amount,
                    'reason' => $validated['notes'] ?? 'Pembuatan Gift Card oleh Admin',
                    'new_values' => [
                        'code' => $card->code,
                        'amount' => $amount,
                        'expires_at' => $card->expires_at?->toIso8601String(),
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);

                $codes[] = $card->code;
            }

            return $codes;
        });

        return redirect()
            ->route('admin.wallet.index')
            ->with(
                'success',
                sprintf(
                    'Berhasil membuat %d Gift Card @ Rp%s (%s).',
                    count($createdCodes),
                    number_format($amount, 0, ',', '.'),
                    implode(', ', array_slice($createdCodes, 0, 3)),
                ),
            );
    }

    public function voidGiftCard(Request $request, GiftCard $giftCard): RedirectResponse
    {
        if ($giftCard->status !== GiftCard::STATUS_ACTIVE) {
            return redirect()
                ->route('admin.wallet.index')
                ->with('error', 'Hanya Gift Card berstatus ACTIVE yang dapat di-void.');
        }

        DB::transaction(function () use ($giftCard, $request) {
            $affected = DB::table('gift_cards')
                ->where('id', $giftCard->id)
                ->where('status', GiftCard::STATUS_ACTIVE)
                ->update([
                    'status' => GiftCard::STATUS_VOID,
                    'updated_at' => now(),
                ]);

            if ($affected === 1) {
                AuditLog::create([
                    'actor_user_id' => $request->user()->id,
                    'buyer_id' => null,
                    'action' => 'GIFT_CARD_VOIDED',
                    'target_type' => 'gift_card',
                    'target_id' => $giftCard->id,
                    'amount' => (int) $giftCard->amount,
                    'reason' => 'Gift card dinonaktifkan (VOID) oleh Admin',
                    'old_values' => ['status' => GiftCard::STATUS_ACTIVE],
                    'new_values' => ['status' => GiftCard::STATUS_VOID],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);
            }
        });

        return redirect()
            ->route('admin.wallet.index')
            ->with('success', "Gift Card {$giftCard->code} berhasil di-VOID.");
    }

    public function adjustBuyerBalance(Request $request, Buyer $buyer, WalletService $wallet): RedirectResponse
    {
        $validated = $request->validate([
            'direction' => ['required', 'string', 'in:CREDIT,DEBIT'],
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $tx = $wallet->adminAdjustBalance(
            buyerId: $buyer->id,
            direction: $validated['direction'],
            amount: (int) $validated['amount'],
            reason: $validated['reason'],
            admin: $request->user(),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('admin.wallet.index')
            ->with(
                'success',
                sprintf(
                    'Penyesuaian saldo %s (%s Rp%s) untuk %s berhasil dicatat ke audit_logs. Saldo akhir: Rp%s.',
                    $tx->trx_code,
                    $tx->direction,
                    number_format((int) $tx->amount, 0, ',', '.'),
                    $buyer->name,
                    number_format((int) $tx->balance_after, 0, ',', '.'),
                ),
            );
    }

    public function sendFonnteTest(Request $request, FonnteService $fonnte): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:9', 'max:25'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $defaultDummyMessage = implode("\n", [
            'Halo kak, ini pesan TES DUMMY dari TomskyShop.',
            'Invoice: ORD-DUMMY-TEST',
            'Produk: 86 Diamond ML',
            'ID: 123456 (1234)',
            'Total: Rp25.000',
            'Integrasi Fonnte WhatsApp sudah aktif!',
        ]);

        $result = $fonnte->sendMessage(
            $validated['phone'],
            !empty($validated['message']) ? trim($validated['message']) : $defaultDummyMessage,
        );

        if (!($result['ok'] ?? false)) {
            $reason = $result['reason'] ?? $result['error'] ?? 'Pastikan FONNTE_TOKEN di .env valid & device WhatsApp terhubung.';

            return redirect()
                ->route('admin.wallet.index')
                ->with('error', "Gagal mengirim WA tes Fonnte: {$reason}");
        }

        return redirect()
            ->route('admin.wallet.index')
            ->with('success', "Pesan tes WhatsApp Fonnte berhasil dikirim ke {$result['target']}!");
    }
}
