import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageProps } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Coins, FileText, Gift, MessageSquare, RefreshCw, ShieldAlert, Wallet } from 'lucide-react';
import { useState } from 'react';

interface AdminDepositRow {
  id: number;
  deposit_code: string;
  amount: number;
  unique_code: number;
  final_amount: number;
  payment_method: string;
  sender_name: string | null;
  proof_url: string | null;
  status: string;
  digiflazz_saldo_snapshot: number | null;
  admin_notes: string | null;
  created_at: string;
  buyer: { id: number; name: string; email: string; balance: number } | null;
  approver: { id: number; name: string } | null;
}

interface DigiflazzTicketRow {
  id: number;
  bank: string;
  owner_name: string;
  requested_amount: number;
  transfer_amount: number | null;
  notes: string | null;
  rc: string | null;
  status: string;
  created_at: string;
  requester_name: string | null;
}

interface GiftCardRow {
  id: number;
  code: string;
  amount: number;
  status: string;
  expires_at: string | null;
  redeemed_at: string | null;
  notes: string | null;
  created_at: string;
  redeemed_by: { id: number; name: string; email: string } | null;
}

interface BuyerRow {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  balance: number;
  status: string;
}

interface AuditLogRow {
  id: number;
  action: string;
  target_type: string | null;
  target_id: number | null;
  amount: number | null;
  balance_before: number | null;
  balance_after: number | null;
  reason: string | null;
  ip_address: string | null;
  created_at: string;
  actor_name: string;
  buyer_name: string | null;
  buyer_email: string | null;
}

type AdminWalletProps = PageProps<{
  digiflazzSaldo: number | null;
  fonnteConfigured: boolean;
  deposits: AdminDepositRow[];
  digiflazzDeposits: DigiflazzTicketRow[];
  giftCards: GiftCardRow[];
  buyers: BuyerRow[];
  auditLogs: AuditLogRow[];
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Math.round(value));
}

export default function AdminWalletPage() {
  const { digiflazzSaldo, fonnteConfigured, deposits, digiflazzDeposits, giftCards, buyers, auditLogs, flash } =
    usePage<AdminWalletProps>().props;

  const [rejectReasonById, setRejectReasonById] = useState<Record<number, string>>({});
  const [processingDepositId, setProcessingDepositId] = useState<number | null>(null);

  const dfTicketForm = useForm({
    amount: 200000,
    bank: 'BCA',
    owner_name: '',
  });

  const giftCardForm = useForm({
    amount: 25000,
    quantity: 1,
    custom_code: '',
    expires_at: '',
    notes: '',
  });

  const adjustForm = useForm({
    buyer_id: buyers[0]?.id ?? 0,
    direction: 'CREDIT',
    amount: 10000,
    reason: '',
  });

  const fonnteForm = useForm({
    phone: '',
    message: '',
  });

  const handleApproveDeposit = (depositId: number) => {
    setProcessingDepositId(depositId);
    router.post(
      `/admin/wallet/deposits/${depositId}/approve`,
      { admin_notes: 'Transfer terverifikasi oleh Admin' },
      {
        preserveScroll: true,
        onFinish: () => setProcessingDepositId(null),
      },
    );
  };

  const handleRejectDeposit = (depositId: number) => {
    const reason = (rejectReasonById[depositId] || 'Mutasi transfer tidak ditemukan').trim();
    setProcessingDepositId(depositId);
    router.post(
      `/admin/wallet/deposits/${depositId}/reject`,
      { reason },
      {
        preserveScroll: true,
        onFinish: () => setProcessingDepositId(null),
      },
    );
  };

  return (
    <AppLayout breadcrumbs={[{ title: 'Admin', href: '/admin' }, { title: 'Wallet, Digiflazz & Audit', href: '/admin/wallet' }]}>
      <Head title="Admin Wallet, Digiflazz Deposit & Audit - TomSkyShop" />

      <div className="mx-auto w-full max-w-7xl min-w-0 overflow-x-clip px-4 py-8 space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="font-orbitron text-2xl font-bold text-white">Manajemen Wallet, Digiflazz &amp; Audit Logs</h1>
            <p className="text-sm text-slate-400">
              Seluruh transaksi menggunakan Rupiah bulat (BIGINT) dengan transaksi database atomik &amp; audit trail wajib.
            </p>
          </div>
          <Button
            type="button"
            onClick={() => router.post('/admin/wallet/digiflazz/cek-saldo', {}, { preserveScroll: true })}
            className="bg-blue-600 hover:bg-blue-500 text-white cursor-pointer"
          >
            <RefreshCw className="mr-2 h-4 w-4" />
            Cek Saldo Live Digiflazz
          </Button>
        </div>

        {flash?.success && (
          <div className="flex items-center gap-3 rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-4 text-sm text-emerald-200">
            <CheckCircle2 className="h-5 w-5 text-emerald-400 flex-shrink-0" />
            <span>{flash.success}</span>
          </div>
        )}
        {flash?.error && (
          <div className="flex items-center gap-3 rounded-xl border border-red-500/40 bg-red-500/10 p-4 text-sm text-red-200">
            <ShieldAlert className="h-5 w-5 text-red-400 flex-shrink-0" />
            <span>{flash.error}</span>
          </div>
        )}

        {/* Section 1: Saldo Digiflazz & Request Tiket Deposit Supplier Digiflazz (/v1/deposit) */}
        <div className="grid gap-6 lg:grid-cols-5">
          <Card className="lg:col-span-2 min-w-0 overflow-hidden border-cyan-500/30 bg-gradient-to-br from-[#19283a] to-[#232631]">
            <CardContent className="p-6 space-y-4">
              <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-cyan-300">
                <Coins className="h-4 w-4" />
                API Digiflazz (Cek Saldo &amp; Tiket Deposit)
              </div>
              <div>
                <div className="text-xs text-slate-400">Saldo Deposit Aktif Digiflazz</div>
                <div className="mt-1 font-orbitron text-2xl sm:text-3xl font-extrabold text-white break-all">
                  {digiflazzSaldo !== null ? formatRupiah(digiflazzSaldo) : 'Belum Terhubung'}
                </div>
              </div>

              <form
                className="space-y-3 border-t border-[#2a2d39] pt-4"
                onSubmit={(e) => {
                  e.preventDefault();
                  dfTicketForm.post('/admin/wallet/digiflazz/deposit', { preserveScroll: true });
                }}
              >
                <div className="text-sm font-bold text-white">Request Tiket Deposit ke Digiflazz</div>
                <div className="grid grid-cols-2 gap-2">
                  <div>
                    <Label className="text-xs text-slate-300">Bank Digiflazz</Label>
                    <select
                      value={dfTicketForm.data.bank}
                      onChange={(e) => dfTicketForm.setData('bank', e.target.value)}
                      className="mt-1 h-9 w-full rounded-md border border-[#2a2d39] bg-[#1a1c23] px-3 text-xs text-white"
                    >
                      <option value="BCA">BCA</option>
                      <option value="MANDIRI">MANDIRI</option>
                      <option value="BRI">BRI</option>
                      <option value="BNI">BNI</option>
                    </select>
                  </div>
                  <div>
                    <Label className="text-xs text-slate-300">Nominal (Min 200rb)</Label>
                    <Input
                      type="number"
                      min={200000}
                      step={10000}
                      value={dfTicketForm.data.amount}
                      onChange={(e) => dfTicketForm.setData('amount', Math.round(Number(e.target.value)))}
                      className="mt-1 h-9 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                    />
                  </div>
                </div>
                <div>
                  <Label className="text-xs text-slate-300">Nama Pemilik Rekening Pengirim</Label>
                  <Input
                    required
                    value={dfTicketForm.data.owner_name}
                    onChange={(e) => dfTicketForm.setData('owner_name', e.target.value)}
                    placeholder="Contoh: BUDI SANTOSO"
                    className="mt-1 h-9 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                  />
                </div>
                {(dfTicketForm.errors as Record<string, string>).digiflazz && (
                  <div className="text-xs text-red-400">{(dfTicketForm.errors as Record<string, string>).digiflazz}</div>
                )}
                <Button type="submit" disabled={dfTicketForm.processing} className="w-full bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold cursor-pointer">
                  {dfTicketForm.processing ? 'Meminta Tiket...' : 'Request Tiket Deposit Digiflazz'}
                </Button>
              </form>
            </CardContent>
          </Card>

          <Card className="lg:col-span-3 min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
            <CardContent className="p-6">
              <h2 className="text-base font-bold text-white mb-3">Riwayat Tiket Deposit Supplier Digiflazz</h2>
              {digiflazzDeposits.length === 0 ? (
                <p className="text-xs text-[#8a8f9e]">Belum ada tiket deposit Digiflazz yang diminta.</p>
              ) : (
                <div className="space-y-2.5 max-h-72 overflow-y-auto">
                  {digiflazzDeposits.map((t) => (
                    <div key={t.id} className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-3.5 text-xs">
                      <div className="flex items-center justify-between">
                        <span className="font-bold text-white">
                          {t.bank} • a.n. {t.owner_name}
                        </span>
                        <span
                          className={`rounded-full px-2 py-0.5 font-bold ${
                            t.status === 'REQUESTED' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-red-500/20 text-red-300'
                          }`}
                        >
                          {t.status} (RC: {t.rc ?? '-'})
                        </span>
                      </div>
                      <div className="mt-1.5 flex flex-wrap items-center justify-between gap-2 text-slate-300">
                        <span>
                          Transfer Tepat: <strong className="text-cyan-300">{formatRupiah(t.transfer_amount ?? t.requested_amount)}</strong>
                        </span>
                        <span>
                          Berita Wajib: <strong className="font-mono text-amber-300">{t.notes ?? '-'}</strong>
                        </span>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </CardContent>
          </Card>
        </div>

        {/* Section 2: Flow A - Approval Isi Saldo Manual Buyer (Anti Double-Credit) */}
        <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-6">
            <div className="flex items-center gap-2 mb-4">
              <Wallet className="h-5 w-5 text-emerald-400" />
              <h2 className="text-lg font-bold text-white">Flow A: Permintaan Isi Saldo Buyer (Anti Double-Credit)</h2>
            </div>

            {deposits.length === 0 ? (
              <p className="text-sm text-[#8a8f9e]">Belum ada permintaan isi saldo buyer.</p>
            ) : (
              <div className="space-y-3">
                {deposits.map((dep) => (
                  <div key={dep.id} className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <span className="font-mono font-bold text-white">{dep.deposit_code}</span>
                        <span className="ml-2 rounded bg-slate-800 px-2 py-0.5 text-xs text-blue-300">{dep.payment_method}</span>
                        {dep.buyer && (
                          <span className="ml-2 text-xs text-slate-300">
                            • {dep.buyer.name} ({dep.buyer.email})
                          </span>
                        )}
                      </div>
                      <span
                        className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${
                          dep.status === 'APPROVED'
                            ? 'bg-emerald-500/20 text-emerald-300'
                            : dep.status === 'REJECTED'
                              ? 'bg-red-500/20 text-red-300'
                              : 'bg-amber-500/20 text-amber-300'
                        }`}
                      >
                        {dep.status}
                      </span>
                    </div>

                    <div className="mt-2 grid gap-2 sm:grid-cols-3 text-xs text-slate-300">
                      <div>
                        Nominal Kredit: <strong className="text-emerald-300 text-sm">{formatRupiah(dep.final_amount)}</strong>
                      </div>
                      <div>Pengirim: {dep.sender_name ?? '-'}</div>
                      <div className="truncate">Bukti: {dep.proof_url ?? 'Belum dilampirkan'}</div>
                    </div>

                    {dep.status === 'PENDING' && (
                      <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-[#2a2d39] pt-3">
                        <Button
                          type="button"
                          size="sm"
                          disabled={processingDepositId === dep.id}
                          onClick={() => handleApproveDeposit(dep.id)}
                          className="bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer"
                        >
                          Approve &amp; Kreditkan {formatRupiah(dep.final_amount)}
                        </Button>
                        <Input
                          value={rejectReasonById[dep.id] ?? ''}
                          onChange={(e) => setRejectReasonById((prev) => ({ ...prev, [dep.id]: e.target.value }))}
                          placeholder="Alasan tolak (jika ditolak)"
                          className="h-8 max-w-xs bg-[#232631] border-[#2a2d39] text-white text-xs"
                        />
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          disabled={processingDepositId === dep.id}
                          onClick={() => handleRejectDeposit(dep.id)}
                          className="border-red-500/40 text-red-300 hover:bg-red-500/10 cursor-pointer"
                        >
                          Reject
                        </Button>
                      </div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </CardContent>
        </Card>

        {/* Section 3: Flow B (Gift Card Generator), Flow E (Penyesuaian Saldo Admin), & Langkah 4 (Tes WA Fonnte) */}
        <div className="grid gap-6 lg:grid-cols-3">
          {/* Gift Card Generator */}
          <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
            <CardContent className="p-6 space-y-4">
              <div className="flex items-center gap-2 text-base font-bold text-white">
                <Gift className="h-5 w-5 text-pink-400" />
                Buat Kode Gift Card
              </div>
              <form
                className="space-y-3"
                onSubmit={(e) => {
                  e.preventDefault();
                  giftCardForm.post('/admin/wallet/gift-cards', {
                    preserveScroll: true,
                    onSuccess: () => giftCardForm.reset('custom_code', 'notes'),
                  });
                }}
              >
                <div className="grid grid-cols-2 gap-2">
                  <div>
                    <Label className="text-xs text-slate-300">Nominal Saldo (Rp)</Label>
                    <Input
                      type="number"
                      min={1000}
                      step={1000}
                      value={giftCardForm.data.amount}
                      onChange={(e) => giftCardForm.setData('amount', Math.round(Number(e.target.value)))}
                      className="mt-1 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                    />
                  </div>
                  <div>
                    <Label className="text-xs text-slate-300">Jumlah Voucher</Label>
                    <Input
                      type="number"
                      min={1}
                      max={50}
                      value={giftCardForm.data.quantity}
                      onChange={(e) => giftCardForm.setData('quantity', Number(e.target.value))}
                      className="mt-1 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                    />
                  </div>
                </div>
                <div>
                  <Label className="text-xs text-slate-300">Kode Kustom (Kosongkan = Auto)</Label>
                  <Input
                    value={giftCardForm.data.custom_code}
                    onChange={(e) => giftCardForm.setData('custom_code', e.target.value.toUpperCase())}
                    placeholder="TOMSKY-BONUS-50K"
                    className="mt-1 bg-[#1a1c23] border-[#2a2d39] text-white font-mono text-xs uppercase"
                  />
                  {giftCardForm.errors.custom_code && <div className="text-xs text-red-400">{giftCardForm.errors.custom_code}</div>}
                </div>
                <div>
                  <Label className="text-xs text-slate-300">Catatan</Label>
                  <Input
                    value={giftCardForm.data.notes}
                    onChange={(e) => giftCardForm.setData('notes', e.target.value)}
                    placeholder="Giveaway / Kompensasi"
                    className="mt-1 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                  />
                </div>
                <Button type="submit" disabled={giftCardForm.processing} className="w-full bg-pink-600 hover:bg-pink-500 text-white text-xs font-bold cursor-pointer">
                  Generate Gift Card
                </Button>
              </form>

              <div className="space-y-2 max-h-48 overflow-y-auto pt-2 border-t border-[#2a2d39]">
                {giftCards.slice(0, 10).map((gc) => (
                  <div key={gc.id} className="flex items-center justify-between rounded-lg bg-[#1a1c23] px-3 py-2 text-xs">
                    <div>
                      <div className="font-mono font-bold text-white">{gc.code}</div>
                      <div className="text-[#8a8f9e]">
                        {formatRupiah(gc.amount)} • {gc.status}
                      </div>
                    </div>
                    {gc.status === 'ACTIVE' && (
                      <button
                        type="button"
                        onClick={() => router.post(`/admin/wallet/gift-cards/${gc.id}/void`, {}, { preserveScroll: true })}
                        className="text-red-400 hover:text-red-300 font-semibold cursor-pointer"
                      >
                        Void
                      </button>
                    )}
                  </div>
                ))}
              </div>
            </CardContent>
          </Card>

          {/* Flow E: Penyesuaian Saldo Buyer + Wajib Audit Log */}
          <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
            <CardContent className="p-6 space-y-4">
              <div className="flex items-center gap-2 text-base font-bold text-white">
                <Wallet className="h-5 w-5 text-amber-400" />
                Flow E: Penyesuaian Saldo Buyer
              </div>
              {buyers.length === 0 ? (
                <p className="text-xs text-[#8a8f9e]">Belum ada data buyer terdaftar.</p>
              ) : (
                <form
                  className="space-y-3"
                  onSubmit={(e) => {
                    e.preventDefault();
                    if (!adjustForm.data.buyer_id) return;
                    adjustForm.post(`/admin/wallet/buyers/${adjustForm.data.buyer_id}/adjust`, {
                      preserveScroll: true,
                      onSuccess: () => adjustForm.reset('reason'),
                    });
                  }}
                >
                  <div>
                    <Label className="text-xs text-slate-300">Pilih Buyer</Label>
                    <select
                      value={adjustForm.data.buyer_id}
                      onChange={(e) => adjustForm.setData('buyer_id', Number(e.target.value))}
                      className="mt-1 h-9 w-full rounded-md border border-[#2a2d39] bg-[#1a1c23] px-3 text-xs text-white"
                    >
                      {buyers.map((b) => (
                        <option key={b.id} value={b.id}>
                          {b.name} ({b.email}) — {formatRupiah(b.balance)}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="grid grid-cols-2 gap-2">
                    <div>
                      <Label className="text-xs text-slate-300">Aksi</Label>
                      <select
                        value={adjustForm.data.direction}
                        onChange={(e) => adjustForm.setData('direction', e.target.value)}
                        className="mt-1 h-9 w-full rounded-md border border-[#2a2d39] bg-[#1a1c23] px-3 text-xs text-white"
                      >
                        <option value="CREDIT">CREDIT (+ Tambah)</option>
                        <option value="DEBIT">DEBIT (- Kurangi)</option>
                      </select>
                    </div>
                    <div>
                      <Label className="text-xs text-slate-300">Nominal (Rp Bulat)</Label>
                      <Input
                        type="number"
                        min={1}
                        value={adjustForm.data.amount}
                        onChange={(e) => adjustForm.setData('amount', Math.round(Number(e.target.value)))}
                        className="mt-1 h-9 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                      />
                    </div>
                  </div>
                  <div>
                    <Label className="text-xs text-slate-300">Alasan Wajib (Tercatat Permanen di audit_logs)</Label>
                    <Input
                      required
                      minLength={5}
                      value={adjustForm.data.reason}
                      onChange={(e) => adjustForm.setData('reason', e.target.value)}
                      placeholder="Contoh: Koreksi manual selisih transfer BCA"
                      className="mt-1 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                    />
                    {adjustForm.errors.reason && <div className="text-xs text-red-400">{adjustForm.errors.reason}</div>}
                    {adjustForm.errors.amount && <div className="text-xs text-red-400">{adjustForm.errors.amount}</div>}
                  </div>
                  <Button type="submit" disabled={adjustForm.processing} className="w-full bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold cursor-pointer">
                    Eksekusi &amp; Catat ke Audit Logs
                  </Button>
                </form>
              )}
            </CardContent>
          </Card>

          {/* Langkah 4: Tes Kirim WhatsApp Fonnte */}
          <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
            <CardContent className="p-6 space-y-4">
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-2 text-base font-bold text-white">
                  <MessageSquare className="h-5 w-5 text-emerald-400" />
                  Tes Notif WA Fonnte
                </div>
                <span
                  className={`rounded-full px-2.5 py-0.5 text-[11px] font-bold ${
                    fonnteConfigured ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300'
                  }`}
                >
                  {fonnteConfigured ? 'TOKEN AKTIF' : 'BELUM SET TOKEN'}
                </span>
              </div>
              <p className="text-xs text-[#8a8f9e]">
                Tes kirim notifikasi order dummy ke nomor WhatsApp Anda. Notifikasi otomatis sudah terpasang di 3 titik (Order Dibuat, Pembayaran Diterima, &amp; Digiflazz Sukses/Gagal).
              </p>
              <form
                className="space-y-3"
                onSubmit={(e) => {
                  e.preventDefault();
                  fonnteForm.post('/admin/wallet/fonnte/test', { preserveScroll: true });
                }}
              >
                <div>
                  <Label className="text-xs text-slate-300">Nomor WA Tujuan Tes</Label>
                  <Input
                    required
                    value={fonnteForm.data.phone}
                    onChange={(e) => fonnteForm.setData('phone', e.target.value)}
                    placeholder="081234567890"
                    className="mt-1 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                  />
                </div>
                <div>
                  <Label className="text-xs text-slate-300">Pesan Kustom (Kosongkan = Template Dummy Order)</Label>
                  <Input
                    value={fonnteForm.data.message}
                    onChange={(e) => fonnteForm.setData('message', e.target.value)}
                    placeholder="Kosongkan untuk pakai format Invoice INV-123"
                    className="mt-1 bg-[#1a1c23] border-[#2a2d39] text-white text-xs"
                  />
                </div>
                <Button type="submit" disabled={fonnteForm.processing} className="w-full bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                  {fonnteForm.processing ? 'Mengirim WA...' : 'Kirim WA Dummy Sekarang'}
                </Button>
              </form>
            </CardContent>
          </Card>
        </div>

        {/* Section 4: Tabel Audit Logs */}
        <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-6">
            <div className="flex items-center gap-2 mb-4">
              <FileText className="h-5 w-5 text-blue-400" />
              <h2 className="text-lg font-bold text-white">Audit Logs Finansial &amp; Keamanan</h2>
            </div>
            {auditLogs.length === 0 ? (
              <p className="text-sm text-[#8a8f9e]">Belum ada catatan audit.</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs text-slate-300">
                  <thead className="border-b border-[#2a2d39] text-[#8a8f9e] uppercase">
                    <tr>
                      <th className="py-2 pr-3">Waktu</th>
                      <th className="py-2 pr-3">Aksi</th>
                      <th className="py-2 pr-3">Aktor</th>
                      <th className="py-2 pr-3">Buyer</th>
                      <th className="py-2 pr-3">Nominal</th>
                      <th className="py-2 pr-3">Saldo (Sebelum → Sesudah)</th>
                      <th className="py-2">Alasan / Catatan</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#2a2d39]">
                    {auditLogs.map((log) => (
                      <tr key={log.id}>
                        <td className="py-2.5 pr-3 whitespace-nowrap">{new Date(log.created_at).toLocaleString('id-ID')}</td>
                        <td className="py-2.5 pr-3 font-mono font-bold text-white">{log.action}</td>
                        <td className="py-2.5 pr-3">{log.actor_name}</td>
                        <td className="py-2.5 pr-3">{log.buyer_name ?? '-'}</td>
                        <td className="py-2.5 pr-3 font-semibold">
                          {log.amount !== null ? formatRupiah(log.amount) : '-'}
                        </td>
                        <td className="py-2.5 pr-3 whitespace-nowrap">
                          {log.balance_before !== null && log.balance_after !== null
                            ? `${formatRupiah(log.balance_before)} → ${formatRupiah(log.balance_after)}`
                            : '-'}
                        </td>
                        <td className="py-2.5">{log.reason ?? '-'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
