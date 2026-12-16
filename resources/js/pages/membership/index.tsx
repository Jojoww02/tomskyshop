import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageProps } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Check, CheckCircle2, Clock, Crown, ShieldAlert, Sparkles, TableProperties, Wallet } from 'lucide-react';
import { useState } from 'react';

interface TierDef {
  name: string;
  discountPercent: number;
  price: number;
}

interface MembershipRequestItem {
  id: string;
  current_tier: string;
  target_tier: string;
  target_tier_name: string;
  amount: number;
  unique_code: number;
  final_amount: number;
  payment_method: string;
  proof_url: string | null;
  status: 'Pending' | 'Approved' | 'Rejected';
  note: string | null;
  processed_at: string | null;
  created_at: string;
}

interface ManualAccount {
  bank: string;
  label?: string;
  account_number: string;
  account_name: string;
}

type MembershipPageProps = PageProps<{
  buyer: {
    id: number;
    name: string;
    email: string;
    balance: number;
    membership_tier: string;
    membership_tier_name: string;
    discount_percent: number;
  };
  membershipConfig: {
    tom: TierDef;
    tomtom: TierDef;
    tomtomtom: TierDef;
  };
  disabledPayments: string[];
  allowedPayments: string[];
  manualAccounts: ManualAccount[];
  requests: MembershipRequestItem[];
}>;

const TIER_RANK: Record<string, number> = {
  regular: 0,
  tom: 1,
  tomtom: 2,
  tomtomtom: 3,
};

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Math.round(value));
}

export default function MembershipPage() {
  const { buyer, membershipConfig, disabledPayments, allowedPayments, manualAccounts, requests, flash } =
    usePage<MembershipPageProps>().props;

  const currentRank = TIER_RANK[buyer.membership_tier] ?? 0;
  const availablePayments = allowedPayments.filter((m) => !disabledPayments.includes(m));
  const defaultTargetTier = currentRank < 1 ? 'tom' : currentRank < 2 ? 'tomtom' : 'tomtomtom';

  const upgradeForm = useForm({
    target_tier: defaultTargetTier,
    payment_method: availablePayments[0] ?? 'SALDO_BUYER',
    proof_url: '',
    note: '',
  });

  const [editingProofId, setEditingProofId] = useState<string | null>(null);
  const proofForm = useForm({
    proof_url: '',
    note: '',
  });

  const tiersList: { key: 'tom' | 'tomtom' | 'tomtomtom'; accent: string; badge: string; rank: number }[] = [
    { key: 'tom', accent: 'border-blue-500/40 from-blue-900/30 to-[#232631]', badge: 'bg-blue-500/20 text-blue-300', rank: 1 },
    { key: 'tomtom', accent: 'border-purple-500/40 from-purple-900/30 to-[#232631]', badge: 'bg-purple-500/20 text-purple-300', rank: 2 },
    { key: 'tomtomtom', accent: 'border-amber-400/50 from-amber-900/30 to-[#232631]', badge: 'bg-amber-500/20 text-amber-300', rank: 3 },
  ];

  const selectedTierCfg = membershipConfig[upgradeForm.data.target_tier as 'tom' | 'tomtom' | 'tomtomtom'];
  const walletShortfall =
    upgradeForm.data.payment_method === 'SALDO_BUYER' && selectedTierCfg && buyer.balance < selectedTierCfg.price;
  const selectedBank = manualAccounts.find((a) => a.bank === upgradeForm.data.payment_method);

  return (
    <AppLayout breadcrumbs={[{ title: 'Beranda', href: '/' }, { title: 'Membership VIP', href: '/membership' }]}>
      <Head title="Upgrade Membership - TomSkyShop" />

      <div className="mx-auto w-full max-w-6xl min-w-0 overflow-x-clip px-3 sm:px-4 py-6 sm:py-8 space-y-6">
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

        {/* Current Membership Banner */}
        <Card className="min-w-0 overflow-hidden border-amber-500/30 bg-gradient-to-br from-[#232034] via-[#232631] to-[#1a1c23]">
          <CardContent className="p-4 sm:p-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4 min-w-0">
            <div className="min-w-0">
              <div className="inline-flex items-center gap-2 rounded-full bg-amber-500/15 px-3 py-1 text-xs font-semibold text-amber-300">
                <Crown className="h-3.5 w-3.5 flex-shrink-0" />
                <span>Status Membership Anda</span>
              </div>
              <div className="mt-2 font-orbitron text-2xl sm:text-3xl font-extrabold text-white break-words">
                {buyer.membership_tier_name}{' '}
                <span className="block sm:inline text-base sm:text-lg text-amber-400 font-semibold">
                  ({buyer.discount_percent > 0 ? `Diskon Otomatis -${buyer.discount_percent}%` : 'Harga Reguler'})
                </span>
              </div>
              <p className="mt-1 text-xs text-slate-300 break-words">
                Saldo Wallet Aktif: <strong className="text-emerald-300">{formatRupiah(buyer.balance)}</strong> • Potongan tier berlaku otomatis di semua produk game &amp; voucher tanpa perlu kode kupon.
              </p>
            </div>
            <div className="flex flex-col sm:flex-row flex-wrap gap-2 w-full md:w-auto">
              <Link href="/price-table" className="w-full sm:w-auto">
                <Button variant="outline" className="w-full sm:w-auto border-slate-700 text-slate-200 hover:bg-slate-800 cursor-pointer">
                  <TableProperties className="mr-2 h-4 w-4" />
                  Cek Tabel Perbandingan Harga
                </Button>
              </Link>
              <Link href="/wallet" className="w-full sm:w-auto">
                <Button className="w-full sm:w-auto bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer">
                  <Wallet className="mr-2 h-4 w-4" />
                  Isi Saldo Wallet
                </Button>
              </Link>
            </div>
          </CardContent>
        </Card>

        {/* 3 Tier Cards */}
        <div className="grid gap-5 md:grid-cols-3">
          {tiersList.map((item) => {
            const cfg = membershipConfig[item.key];
            const isOwned = currentRank >= item.rank;
            const isSelected = upgradeForm.data.target_tier === item.key && !isOwned;

            return (
              <Card
                key={item.key}
                className={`bg-gradient-to-b ${item.accent} transition ${
                  isSelected ? 'ring-2 ring-amber-400 shadow-xl shadow-amber-500/10' : ''
                }`}
              >
                <CardContent className="p-6 flex flex-col justify-between h-full space-y-5">
                  <div className="space-y-3">
                    <div className="flex items-center justify-between">
                      <span className={`rounded-full px-3 py-1 text-xs font-bold ${item.badge}`}>{cfg.name}</span>
                      {item.key === 'tomtomtom' && <Sparkles className="h-5 w-5 text-amber-400" />}
                    </div>
                    <div className="font-orbitron text-3xl font-extrabold text-white">{formatRupiah(cfg.price)}</div>
                    <div className="text-sm font-semibold text-emerald-300">
                      Potongan Otomatis -{cfg.discountPercent}% Semua Game
                    </div>
                    <ul className="space-y-2 pt-2 text-xs text-slate-300">
                      <li className="flex items-center gap-2">
                        <Check className="h-4 w-4 text-emerald-400 flex-shrink-0" />
                        <span>Harga katalog &amp; checkout otomatis terpotong {cfg.discountPercent}%</span>
                      </li>
                      <li className="flex items-center gap-2">
                        <Check className="h-4 w-4 text-emerald-400 flex-shrink-0" />
                        <span>Bisa digabung dengan pembayaran Saldo Wallet maupun QRIS</span>
                      </li>
                      <li className="flex items-center gap-2">
                        <Check className="h-4 w-4 text-emerald-400 flex-shrink-0" />
                        <span>Aktif permanen di akun TomSkyShop Anda</span>
                      </li>
                    </ul>
                  </div>

                  {isOwned ? (
                    <Button disabled className="w-full bg-emerald-500/20 text-emerald-300 font-bold">
                      ✓ Tier Sudah Aktif / Tercapai
                    </Button>
                  ) : (
                    <Button
                      type="button"
                      onClick={() => upgradeForm.setData('target_tier', item.key)}
                      className={`w-full font-bold cursor-pointer ${
                        isSelected
                          ? 'bg-amber-500 hover:bg-amber-400 text-slate-950'
                          : 'bg-[#1a1c23] hover:bg-slate-800 text-white border border-[#2a2d39]'
                      }`}
                    >
                      {isSelected ? '✓ Paket Dipilih' : `Pilih ${cfg.name}`}
                    </Button>
                  )}
                </CardContent>
              </Card>
            );
          })}
        </div>

        {/* Form Checkout Upgrade Membership */}
        {currentRank < 3 && (
          <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
            <CardContent className="p-4 sm:p-6 min-w-0">
              <h2 className="text-lg font-bold text-white">Form Upgrade ke {selectedTierCfg?.name}</h2>
              <p className="text-xs text-[#8a8f9e] mt-1">
                Pilih pembayaran via <strong>SALDO_BUYER</strong> untuk aktif instan otomatis dalam 1 detik, atau Transfer Bank / QRIS untuk verifikasi Admin.
              </p>

              <form
                className="mt-5 space-y-4"
                onSubmit={(e) => {
                  e.preventDefault();
                  upgradeForm.post('/membership/upgrade', { preserveScroll: true });
                }}
              >
                <div className="space-y-2">
                  <Label className="text-white">Metode Pembayaran Upgrade</Label>
                  <div className="grid gap-2.5 sm:grid-cols-3">
                    {availablePayments.map((method) => (
                      <button
                        type="button"
                        key={method}
                        onClick={() => upgradeForm.setData('payment_method', method)}
                        className={`rounded-xl border p-3.5 text-left transition cursor-pointer ${
                          upgradeForm.data.payment_method === method
                            ? 'border-amber-400 bg-amber-500/15'
                            : 'border-[#2a2d39] bg-[#1a1c23] hover:border-slate-600'
                        }`}
                      >
                        <div className="text-xs font-bold text-white">
                          {method === 'SALDO_BUYER'
                            ? 'SALDO WALLET (INSTAN)'
                            : method === 'EWALLET'
                              ? 'OVO / DANA / GOPAY'
                              : method}
                        </div>
                        <div className="mt-1 text-[11px] text-[#8a8f9e]">
                          {method === 'SALDO_BUYER'
                            ? `Saldo: ${formatRupiah(buyer.balance)}`
                            : 'Verifikasi Manual Admin'}
                        </div>
                      </button>
                    ))}
                  </div>
                  {upgradeForm.errors.payment_method && (
                    <div className="text-xs text-red-400">{upgradeForm.errors.payment_method}</div>
                  )}
                  {upgradeForm.errors.target_tier && (
                    <div className="text-xs text-red-400">{upgradeForm.errors.target_tier}</div>
                  )}
                </div>

                {walletShortfall && (
                  <div className="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3.5 text-xs text-amber-200">
                    Saldo Wallet Anda ({formatRupiah(buyer.balance)}) belum cukup untuk paket {selectedTierCfg.name} (
                    {formatRupiah(selectedTierCfg.price)}). Silakan{' '}
                    <Link href="/wallet" className="font-bold text-white underline">
                      Isi Saldo Wallet terlebih dahulu
                    </Link>{' '}
                    atau pilih metode Transfer / QRIS.
                  </div>
                )}

                {upgradeForm.data.payment_method !== 'SALDO_BUYER' && (
                  <div className="space-y-3 rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4">
                    {selectedBank && (
                      <div className="space-y-1 text-xs text-blue-200">
                        <div>
                          Tujuan <strong>{selectedBank.label ?? selectedBank.bank}</strong>:{' '}
                          <span className="font-mono font-bold text-emerald-300">{selectedBank.account_number}</span> a.n.{' '}
                          <strong>{selectedBank.account_name}</strong>
                        </div>
                        <div className="text-[11px] text-amber-200/90">
                          Jika memakai M-Banking harap sertakan Keterangan: <strong>Upgrade Membership TomSkyShop</strong>
                        </div>
                      </div>
                    )}
                    <div className="grid gap-3 sm:grid-cols-2">
                      <div>
                        <Label className="text-xs text-slate-300">Link Bukti Transfer (Opsional)</Label>
                        <Input
                          value={upgradeForm.data.proof_url}
                          onChange={(e) => upgradeForm.setData('proof_url', e.target.value)}
                          placeholder="https://... atau No. Referensi"
                          className="mt-1 bg-[#232631] border-[#2a2d39] text-white text-xs"
                        />
                      </div>
                      <div>
                        <Label className="text-xs text-slate-300">Catatan Pengirim (Opsional)</Label>
                        <Input
                          value={upgradeForm.data.note}
                          onChange={(e) => upgradeForm.setData('note', e.target.value)}
                          placeholder="Transfer a.n. Budi"
                          className="mt-1 bg-[#232631] border-[#2a2d39] text-white text-xs"
                        />
                      </div>
                    </div>
                  </div>
                )}

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-t border-[#2a2d39] pt-4">
                  <div className="flex items-baseline justify-between sm:justify-start gap-2 text-sm text-slate-300">
                    <span>Biaya Upgrade:</span>
                    <strong className="text-lg text-white tabular-nums">{formatRupiah(selectedTierCfg?.price ?? 0)}</strong>
                  </div>
                  <Button
                    type="submit"
                    disabled={upgradeForm.processing || Boolean(walletShortfall)}
                    className="w-full sm:w-auto bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-400 hover:to-orange-400 text-slate-950 font-extrabold cursor-pointer"
                  >
                    {upgradeForm.processing
                      ? 'Memproses Upgrade...'
                      : upgradeForm.data.payment_method === 'SALDO_BUYER'
                        ? `Bayar & Aktifkan ${selectedTierCfg?.name} Sekarang`
                        : `Kirim Permintaan Upgrade ${selectedTierCfg?.name}`}
                  </Button>
                </div>
              </form>
            </CardContent>
          </Card>
        )}

        {/* Riwayat Request Upgrade */}
        <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-4 sm:p-6 min-w-0">
            <h3 className="text-base font-bold text-white mb-4">Riwayat Upgrade Membership</h3>
            {requests.length === 0 ? (
              <p className="text-sm text-[#8a8f9e]">Belum ada riwayat permintaan upgrade.</p>
            ) : (
              <div className="space-y-3">
                {requests.map((req) => (
                  <div key={req.id} className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <span className="font-mono font-bold text-white">{req.id}</span>
                        <span className="ml-2 rounded bg-amber-500/20 px-2 py-0.5 text-xs font-semibold text-amber-300">
                          → {req.target_tier_name}
                        </span>
                        <span className="ml-2 rounded bg-slate-800 px-2 py-0.5 text-xs text-blue-300">
                          {req.payment_method}
                        </span>
                      </div>
                      <span
                        className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${
                          req.status === 'Approved'
                            ? 'bg-emerald-500/20 text-emerald-300'
                            : req.status === 'Rejected'
                              ? 'bg-red-500/20 text-red-300'
                              : 'bg-amber-500/20 text-amber-300'
                        }`}
                      >
                        {req.status}
                      </span>
                    </div>
                    <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-[#8a8f9e]">
                      <div>
                        Total Bayar:{' '}
                        <strong className="text-white">{formatRupiah(req.final_amount)}</strong>
                        {req.unique_code > 0 && <span> (Kode unik +{req.unique_code})</span>}
                      </div>
                      <div>{new Date(req.created_at).toLocaleString('id-ID')}</div>
                    </div>
                    {req.note && <div className="mt-1 text-xs text-slate-300">Catatan: {req.note}</div>}

                    {req.status === 'Pending' && (
                      <div className="mt-3">
                        {editingProofId === req.id ? (
                          <form
                            className="flex flex-col sm:flex-row gap-2"
                            onSubmit={(e) => {
                              e.preventDefault();
                              proofForm.post(`/membership/requests/${req.id}/proof`, {
                                preserveScroll: true,
                                onSuccess: () => setEditingProofId(null),
                              });
                            }}
                          >
                            <Input
                              required
                              value={proofForm.data.proof_url}
                              onChange={(e) => proofForm.setData('proof_url', e.target.value)}
                              placeholder="Link bukti transfer / referensi bank"
                              className="bg-[#232631] border-[#2a2d39] text-white text-xs"
                            />
                            <Input
                              value={proofForm.data.note}
                              onChange={(e) => proofForm.setData('note', e.target.value)}
                              placeholder="Catatan tambahan"
                              className="bg-[#232631] border-[#2a2d39] text-white text-xs"
                            />
                            <Button type="submit" size="sm" className="bg-blue-600 text-white cursor-pointer">
                              Simpan
                            </Button>
                          </form>
                        ) : (
                          <button
                            type="button"
                            onClick={() => {
                              setEditingProofId(req.id);
                              proofForm.setData({ proof_url: req.proof_url ?? '', note: req.note ?? '' });
                            }}
                            className="inline-flex items-center gap-1 text-xs text-blue-400 hover:text-blue-300 cursor-pointer"
                          >
                            <Clock className="h-3.5 w-3.5" />
                            {req.proof_url ? 'Perbarui Bukti Pembayaran' : 'Lampirkan Bukti Pembayaran'}
                          </button>
                        )}
                      </div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
