import AppLayout from '@/layouts/app-layout';
import { SecurityCaptcha } from '@/components/security-captcha';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageProps } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Check, CheckCircle2, Clock, Copy, Gift, Phone, PlusCircle, ShieldAlert, Wallet } from 'lucide-react';
import { useState } from 'react';

interface BuyerInfo {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  balance: number;
  status: string;
  failed_gift_card_attempts: number;
  gift_card_locked_until: string | null;
}

interface DepositItem {
  id: number;
  deposit_code: string;
  amount: number;
  unique_code: number;
  final_amount: number;
  payment_method: string;
  sender_name: string | null;
  proof_url: string | null;
  status: string;
  admin_notes: string | null;
  approved_at: string | null;
  rejected_at: string | null;
  created_at: string;
}

interface TransactionItem {
  id: number;
  trx_code: string;
  type: string;
  direction: 'CREDIT' | 'DEBIT';
  amount: number;
  balance_before: number;
  balance_after: number;
  flow_status: string;
  description: string | null;
  created_at: string;
}

interface ManualAccount {
  bank: string;
  label?: string;
  account_number: string;
  account_name: string;
}

type WalletPageProps = PageProps<{
  buyer: BuyerInfo;
  deposits: DepositItem[];
  transactions: TransactionItem[];
  manualAccounts: ManualAccount[];
  depositLimits: { min: number; max: number };
  turnstileSiteKey?: string;
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Math.round(value));
}

export default function WalletPage() {
  const { buyer, deposits, transactions, manualAccounts, depositLimits, turnstileSiteKey, flash } = usePage<WalletPageProps>().props;

  const depositForm = useForm({
    amount: 50000,
    payment_method: manualAccounts[0]?.bank ?? 'BCA',
    sender_name: buyer.name ?? '',
    proof_url: '',
  });

  const giftForm = useForm({
    code: '',
    cf_turnstile_response: '',
  });

  const phoneForm = useForm({
    phone: buyer.phone ?? '',
  });

  const [editingProofDepositId, setEditingProofDepositId] = useState<number | null>(null);
  const [captchaRefreshKey, setCaptchaRefreshKey] = useState(0);
  const [copiedBankNumber, setCopiedBankNumber] = useState<string | null>(null);
  const proofForm = useForm({
    sender_name: buyer.name ?? '',
    proof_url: '',
  });

  const handleCopyAccount = async (num: string) => {
    try {
      await navigator.clipboard.writeText(num);
      setCopiedBankNumber(num);
      window.setTimeout(() => setCopiedBankNumber(null), 2000);
    } catch {
      // ignore
    }
  };

  const selectedAccount = manualAccounts.find((acc) => acc.bank === depositForm.data.payment_method);

  return (
    <AppLayout breadcrumbs={[{ title: 'Beranda', href: '/' }, { title: 'Wallet & Gift Card', href: '/wallet' }]}>
      <Head title="Saldo Wallet & Gift Card - TomSkyShop" />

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

        {/* Top Header: Saldo Wallet & Nomor WhatsApp Fonnte */}
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3 min-w-0">
          <Card className="min-w-0 overflow-hidden lg:col-span-2 border-emerald-500/30 bg-gradient-to-br from-[#1b2838] via-[#232631] to-[#1a1c23]">
            <CardContent className="p-4 sm:p-6 flex flex-col justify-between h-full min-w-0">
              <div className="flex flex-wrap items-start justify-between gap-3 min-w-0">
                <div className="min-w-0">
                  <div className="inline-flex items-center gap-2 rounded-full bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-emerald-300">
                    <Wallet className="h-3.5 w-3.5 flex-shrink-0" />
                    <span>Saldo Wallet TomSkyShop (Rupiah Bulat)</span>
                  </div>
                  <div className="mt-4 font-orbitron text-2xl sm:text-4xl font-extrabold text-white tracking-tight break-all">
                    {formatRupiah(buyer.balance)}
                  </div>
                  <p className="mt-2 text-xs text-slate-400">
                    Bayar top-up game secara instan tanpa antre &amp; dapatkan proteksi Auto-Refund otomatis 100% bila order gagal di supplier.
                  </p>
                </div>
                <span
                  className={`rounded-full px-3 py-1 text-xs font-bold ${
                    buyer.status === 'ACTIVE' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-red-500/20 text-red-300'
                  }`}
                >
                  {buyer.status}
                </span>
              </div>
            </CardContent>
          </Card>

          <Card className="border-[#2a2d39] bg-[#232631]/90">
            <CardContent className="p-6">
              <div className="flex items-center gap-2 text-sm font-semibold text-white">
                <Phone className="h-4 w-4 text-emerald-400" />
                Notifikasi WhatsApp Order
              </div>
              <p className="mt-1 text-xs text-[#8a8f9e]">
                Simpan nomor WA aktif untuk menerima invoice &amp; status pengiriman diamond otomatis.
              </p>
              <form
                className="mt-4 space-y-3"
                onSubmit={(e) => {
                  e.preventDefault();
                  phoneForm.post('/wallet/phone', { preserveScroll: true });
                }}
              >
                <Input
                  value={phoneForm.data.phone}
                  onChange={(e) => phoneForm.setData('phone', e.target.value)}
                  placeholder="081234567890"
                  className="bg-[#1a1c23] border-[#2a2d39] text-white"
                />
                {phoneForm.errors.phone && <div className="text-xs text-red-400">{phoneForm.errors.phone}</div>}
                <Button
                  type="submit"
                  disabled={phoneForm.processing}
                  className="w-full bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold cursor-pointer"
                >
                  {phoneForm.processing ? 'Menyimpan...' : 'Simpan Nomor WhatsApp'}
                </Button>
              </form>
            </CardContent>
          </Card>
        </div>

        {/* Flow A (Isi Saldo Manual) & Flow B (Redeem Gift Card) */}
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 min-w-0">
          {/* Flow A: Isi Saldo Manual */}
          <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
            <CardContent className="p-4 sm:p-6 space-y-5 min-w-0">
              <div className="flex items-center gap-2.5">
                <PlusCircle className="h-5 w-5 text-blue-400" />
                <div>
                  <h2 className="text-lg font-bold text-white">Isi Saldo Manual</h2>
                  <p className="text-xs text-[#8a8f9e]">
                    Transfer bank sesuai nominal unik, saldo masuk otomatis setelah diverifikasi Admin.
                  </p>
                </div>
              </div>

              <form
                className="space-y-4"
                onSubmit={(e) => {
                  e.preventDefault();
                  depositForm.post('/wallet/deposits', { preserveScroll: true });
                }}
              >
                <div className="space-y-2">
                  <Label className="text-white">Pilih Nominal Cepat</Label>
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    {[25000, 50000, 100000, 250000].map((preset) => (
                      <button
                        key={preset}
                        type="button"
                        onClick={() => depositForm.setData('amount', preset)}
                        className={`rounded-lg border px-2 py-2 text-xs font-semibold transition cursor-pointer ${
                          depositForm.data.amount === preset
                            ? 'border-blue-500 bg-blue-500/20 text-white'
                            : 'border-[#2a2d39] bg-[#1a1c23] text-slate-300 hover:border-blue-400'
                        }`}
                      >
                        {formatRupiah(preset)}
                      </button>
                    ))}
                  </div>
                </div>

                <div className="space-y-2">
                  <Label htmlFor="deposit_amount" className="text-white">
                    Nominal Isi Saldo (Rp {depositLimits.min.toLocaleString('id-ID')} - Rp {depositLimits.max.toLocaleString('id-ID')})
                  </Label>
                  <Input
                    id="deposit_amount"
                    type="number"
                    min={depositLimits.min}
                    max={depositLimits.max}
                    step={1000}
                    value={depositForm.data.amount}
                    onChange={(e) => depositForm.setData('amount', Math.round(Number(e.target.value)))}
                    className="bg-[#1a1c23] border-[#2a2d39] text-white"
                  />
                  {depositForm.errors.amount && <div className="text-xs text-red-400">{depositForm.errors.amount}</div>}
                </div>

                <div className="space-y-2">
                  <Label className="text-white">Bank / E-Wallet Tujuan Transfer</Label>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    {manualAccounts.map((acc) => (
                      <button
                        type="button"
                        key={acc.bank}
                        onClick={() => depositForm.setData('payment_method', acc.bank)}
                        className={`rounded-xl border p-3 text-left transition cursor-pointer ${
                          depositForm.data.payment_method === acc.bank
                            ? 'border-blue-500 bg-blue-500/15'
                            : 'border-[#2a2d39] bg-[#1a1c23] hover:border-slate-600'
                        }`}
                      >
                        <div className="text-xs font-bold text-white">{acc.label ?? acc.bank}</div>
                        <div className="mt-0.5 font-mono text-xs text-blue-300">{acc.account_number}</div>
                        <div className="text-[11px] text-[#8a8f9e] truncate">a.n. {acc.account_name}</div>
                      </button>
                    ))}
                  </div>
                </div>

                {selectedAccount && (
                  <div className="rounded-xl border border-blue-500/30 bg-blue-500/10 p-3.5 text-xs text-blue-100 space-y-2">
                    <div className="flex items-center justify-between gap-2">
                      <div>
                        Tujuan <strong>{selectedAccount.label ?? selectedAccount.bank}</strong>:{' '}
                        <span className="font-mono font-bold text-sm text-emerald-300">{selectedAccount.account_number}</span>{' '}
                        a.n. <strong>{selectedAccount.account_name}</strong>
                      </div>
                      <button
                        type="button"
                        onClick={() => void handleCopyAccount(selectedAccount.account_number)}
                        className="inline-flex items-center gap-1 rounded-md border border-blue-400/30 bg-blue-500/20 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-blue-500/30 cursor-pointer flex-shrink-0"
                      >
                        {copiedBankNumber === selectedAccount.account_number ? (
                          <>
                            <Check className="h-3 w-3 text-emerald-300" />
                            Tersalin
                          </>
                        ) : (
                          <>
                            <Copy className="h-3 w-3" />
                            Salin
                          </>
                        )}
                      </button>
                    </div>
                    <div className="text-[11px] text-amber-200/90 border-t border-blue-500/20 pt-1.5">
                      Jika memakai M-Banking harap sertakan Keterangan: <strong>Isi Saldo / Pembelian Diamond TomSkyShop</strong>
                    </div>
                  </div>
                )}

                <div className="grid gap-3 sm:grid-cols-2">
                  <div className="space-y-1.5">
                    <Label htmlFor="sender_name" className="text-white text-xs">Nama Pengirim Rekening</Label>
                    <Input
                      id="sender_name"
                      required
                      value={depositForm.data.sender_name}
                      onChange={(e) => depositForm.setData('sender_name', e.target.value)}
                      placeholder="Nama pemilik rekening"
                      className="bg-[#1a1c23] border-[#2a2d39] text-white"
                    />
                    {depositForm.errors.sender_name && <div className="text-xs text-red-400">{depositForm.errors.sender_name}</div>}
                  </div>
                  <div className="space-y-1.5">
                    <Label htmlFor="proof_url" className="text-white text-xs">Link Bukti Transfer (Opsional)</Label>
                    <Input
                      id="proof_url"
                      value={depositForm.data.proof_url}
                      onChange={(e) => depositForm.setData('proof_url', e.target.value)}
                      placeholder="https://... / No. Ref Bank"
                      className="bg-[#1a1c23] border-[#2a2d39] text-white"
                    />
                  </div>
                </div>

                <Button
                  type="submit"
                  disabled={depositForm.processing}
                  className="w-full bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-blue-600 hover:to-blue-500 text-white font-bold cursor-pointer"
                >
                  {depositForm.processing ? 'Membuat Tiket Deposit...' : 'Buat Permintaan Isi Saldo'}
                </Button>
              </form>
            </CardContent>
          </Card>

          {/* Flow B: Redeem Gift Card */}
          <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
            <CardContent className="p-4 sm:p-6 space-y-5 min-w-0">
              <div className="flex items-center gap-2.5">
                <Gift className="h-5 w-5 text-pink-400" />
                <div>
                  <h2 className="text-lg font-bold text-white">Klaim Kode Gift Card</h2>
                  <p className="text-xs text-[#8a8f9e]">
                    Masukkan kode voucher resmi TomSkyShop untuk menambah saldo instan secara atomik.
                  </p>
                </div>
              </div>

              {buyer.gift_card_locked_until && new Date(buyer.gift_card_locked_until).getTime() > Date.now() && (
                <div className="rounded-xl border border-red-500/40 bg-red-500/10 p-3.5 text-xs text-red-200">
                  Akun Anda sedang dikunci sementara dari klaim Gift Card karena gagal 5x berturut-turut. Silakan coba lagi setelah{' '}
                  <strong>{new Date(buyer.gift_card_locked_until).toLocaleTimeString('id-ID')}</strong>.
                </div>
              )}

              <form
                className="space-y-4"
                onSubmit={(e) => {
                  e.preventDefault();
                  if (giftForm.processing) return;
                  giftForm.post('/wallet/gift-cards/redeem', {
                    preserveScroll: true,
                    onSuccess: () => {
                      giftForm.reset('code', 'cf_turnstile_response');
                    },
                    onFinish: () => {
                      setCaptchaRefreshKey((prev) => prev + 1);
                    },
                  });
                }}
              >
                <div className="space-y-2">
                  <Label htmlFor="gift_code" className="text-white">Kode Gift Card</Label>
                  <Input
                    id="gift_code"
                    required
                    value={giftForm.data.code}
                    onChange={(e) => giftForm.setData('code', e.target.value.toUpperCase())}
                    placeholder="TOMSKY-XXXX-XXXX-XXXX"
                    className="bg-[#1a1c23] border-[#2a2d39] font-mono text-white uppercase tracking-wider"
                  />
                  {giftForm.errors.code && <div className="text-xs text-red-400">{giftForm.errors.code}</div>}
                </div>

                <SecurityCaptcha
                  siteKey={turnstileSiteKey}
                  value={giftForm.data.cf_turnstile_response}
                  onChange={(token) => giftForm.setData('cf_turnstile_response', token)}
                  error={giftForm.errors.cf_turnstile_response}
                  refreshKey={captchaRefreshKey}
                />

                <div className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-3 text-xs text-[#8a8f9e]">
                  Proteksi Keamanan: Maksimal <strong>5x percobaan salah</strong> dalam 15 menit &amp; dilindungi token anti-bot sekali pakai (anti mass-click).
                </div>

                <Button
                  type="submit"
                  disabled={giftForm.processing || !giftForm.data.code.trim() || !giftForm.data.cf_turnstile_response}
                  className="w-full bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-500 hover:to-purple-500 text-white font-bold cursor-pointer"
                >
                  {giftForm.processing ? 'Memverifikasi Kode & Keamanan...' : 'Redeem Gift Card Sekarang'}
                </Button>
              </form>
            </CardContent>
          </Card>
        </div>

        {/* Daftar Permintaan Deposit Buyer */}
        <Card className="border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-6">
            <h3 className="text-base font-bold text-white mb-4">Riwayat Permintaan Isi Saldo</h3>
            {deposits.length === 0 ? (
              <p className="text-sm text-[#8a8f9e]">Belum ada permintaan isi saldo.</p>
            ) : (
              <div className="space-y-3">
                {deposits.map((dep) => (
                  <div key={dep.id} className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <span className="font-mono font-bold text-white">{dep.deposit_code}</span>
                        <span className="ml-2 rounded bg-slate-800 px-2 py-0.5 text-xs text-blue-300">{dep.payment_method}</span>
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

                    <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-[#8a8f9e]">
                      <div>
                        Nominal Transfer Tepat:{' '}
                        <strong className="text-base text-emerald-300">{formatRupiah(dep.final_amount)}</strong>{' '}
                        <span>(Kode unik +{dep.unique_code})</span>
                      </div>
                      <div>{new Date(dep.created_at).toLocaleString('id-ID')}</div>
                    </div>

                    {dep.admin_notes && <div className="mt-1.5 text-xs text-slate-300">Catatan Admin: {dep.admin_notes}</div>}

                    {dep.status === 'PENDING' && (
                      <div className="mt-3">
                        {editingProofDepositId === dep.id ? (
                          <form
                            className="flex flex-col sm:flex-row gap-2"
                            onSubmit={(e) => {
                              e.preventDefault();
                              proofForm.post(`/wallet/deposits/${dep.id}/proof`, {
                                preserveScroll: true,
                                onSuccess: () => setEditingProofDepositId(null),
                              });
                            }}
                          >
                            <Input
                              value={proofForm.data.sender_name}
                              onChange={(e) => proofForm.setData('sender_name', e.target.value)}
                              placeholder="Nama pengirim"
                              className="bg-[#232631] border-[#2a2d39] text-white text-xs"
                            />
                            <Input
                              required
                              value={proofForm.data.proof_url}
                              onChange={(e) => proofForm.setData('proof_url', e.target.value)}
                              placeholder="URL bukti / Nomor referensi mutasi"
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
                              setEditingProofDepositId(dep.id);
                              proofForm.setData({
                                sender_name: dep.sender_name ?? buyer.name,
                                proof_url: dep.proof_url ?? '',
                              });
                            }}
                            className="inline-flex items-center gap-1 text-xs text-blue-400 hover:text-blue-300 cursor-pointer"
                          >
                            <Clock className="h-3.5 w-3.5" />
                            {dep.proof_url ? 'Perbarui Bukti Transfer' : 'Kirim Konfirmasi / Bukti Transfer'}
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

        {/* Riwayat Mutasi Saldo (Transactions) */}
        <Card className="border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-6">
            <h3 className="text-base font-bold text-white mb-4">Buku Besar Mutasi Saldo (Rupiah Bulat)</h3>
            {transactions.length === 0 ? (
              <p className="text-sm text-[#8a8f9e]">Belum ada riwayat mutasi saldo.</p>
            ) : (
              <div className="space-y-2.5">
                {transactions.map((tx) => {
                  const isCredit = tx.direction === 'CREDIT';
                  return (
                    <div
                      key={tx.id}
                      className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 rounded-xl border border-[#2a2d39] bg-[#1a1c23] px-4 py-3 text-sm"
                    >
                      <div className="flex items-start gap-3">
                        <div
                          className={`mt-0.5 rounded-lg p-2 ${
                            isCredit ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-400'
                          }`}
                        >
                          {isCredit ? <ArrowDownLeft className="h-4 w-4" /> : <ArrowUpRight className="h-4 w-4" />}
                        </div>
                        <div>
                          <div className="font-semibold text-white">{tx.description ?? tx.type}</div>
                          <div className="text-xs text-[#8a8f9e]">
                            <span className="font-mono">{tx.trx_code}</span> • {tx.type} •{' '}
                            {new Date(tx.created_at).toLocaleString('id-ID')}
                          </div>
                        </div>
                      </div>
                      <div className="text-right">
                        <div className={`font-bold ${isCredit ? 'text-emerald-400' : 'text-amber-300'}`}>
                          {isCredit ? '+' : '-'}
                          {formatRupiah(tx.amount)}
                        </div>
                        <div className="text-[11px] text-[#8a8f9e]">
                          Saldo: {formatRupiah(tx.balance_before)} → <span className="text-slate-200">{formatRupiah(tx.balance_after)}</span>
                        </div>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
