import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { PageProps } from '@/types';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import axios from 'axios';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';
import {
  Building2,
  Check,
  CheckCircle2,
  Clock,
  Copy,
  Download,
  ExternalLink,
  Loader2,
  QrCode,
  RefreshCw,
  ShieldCheck,
  Upload,
  XCircle,
  Zap,
} from 'lucide-react';

interface PaymentMetadata {
  gateway_driver?: string;
  payment_method_name?: string;
  account_number?: string | null;
  account_name?: string | null;
  expires_at?: string | null;
  checkout_url?: string | null;
  dana_response_code?: string | null;
  dana_response_message?: string | null;
  base_amount?: number;
  unique_code?: number;
  qris_amount?: number;
  qris_payload?: string | null;
  qris_merchant_name?: string | null;
  qris_merchant_city?: string | null;
  qris_ready?: boolean;
  qris_warning?: string | null;
  manual_bank?: string | null;
  manual_bank_label?: string | null;
  payable_amount?: number;
  sender_name?: string | null;
  proof_submitted_at?: string | null;
  rejection_reason?: string | null;
}

interface ManualAccountOption {
  bank: string;
  label?: string;
  account_number: string;
  account_name: string;
}

interface OrderDetail {
  id: number;
  order_number: string;
  status: string;
  payment_status: string;
  flow_status?: string | null;
  payment_method: string | null;
  payment_proof_url?: string | null;
  target_user_id: string;
  target_nickname?: string | null;
  buyer_phone?: string | null;
  quantity: number;
  total_amount: number;
  discount_amount: number;
  final_amount: number;
  sell_price_rupiah?: number;
  created_at: string;
  paid_at: string | null;
  refunded_at?: string | null;
  digiflazz_status?: string | null;
  digiflazz_sn?: string | null;
  digiflazz_message?: string | null;
  has_coupon?: boolean;
  game: { id: number; name: string; slug: string; catalog_group?: 'game' | 'voucher' } | null;
  product: { id: number; name: string; slug: string } | null;
  payment: {
    id: number;
    status: string;
    payment_number: string | null;
    payment_reference: string | null;
    amount: number;
    paid_at: string | null;
    metadata?: PaymentMetadata | null;
  } | null;
}

type OrderShowProps = PageProps<{
  order: OrderDetail;
  simulatorEnabled?: boolean;
  manualAccounts?: ManualAccountOption[];
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

function formatCountdown(expiresIso?: string | null): string | null {
  if (!expiresIso) return null;
  const diffMs = new Date(expiresIso).getTime() - Date.now();
  if (Number.isNaN(diffMs)) return null;
  if (diffMs <= 0) return '00:00';
  const totalSec = Math.floor(diffMs / 1000);
  const mins = Math.floor(totalSec / 60);
  const secs = totalSec % 60;
  return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

export default function OrderShow() {
  const { order, simulatorEnabled, manualAccounts = [], auth } = usePage<OrderShowProps>().props;
  const [liveOrder, setLiveOrder] = useState<OrderDetail>(order);
  const [simulating, setSimulating] = useState<'success' | 'expired' | null>(null);
  const [qrDataUrl, setQrDataUrl] = useState<string | null>(null);
  const [copiedAmount, setCopiedAmount] = useState(false);
  const [copiedAccount, setCopiedAccount] = useState(false);
  const [copiedSn, setCopiedSn] = useState(false);
  const [checkingNow, setCheckingNow] = useState(false);
  const [gatewayWarning, setGatewayWarning] = useState<string | null>(null);
  const [countdown, setCountdown] = useState<string | null>(() => formatCountdown(order.payment?.metadata?.expires_at));

  const isAdmin = Boolean(auth?.user?.is_admin || auth?.user?.role === 'admin');
  const isVoucherOrder = liveOrder.game?.catalog_group === 'voucher';
  const isQrisOrder = liveOrder.payment_method === 'qris' || liveOrder.payment_method === 'shopeepay';
  const isManualTransferOrder = liveOrder.payment_method === 'manual_transfer';
  const qrisPayload = liveOrder.payment?.metadata?.qris_payload ?? null;
  const qrisAmount = liveOrder.payment?.metadata?.qris_amount ?? liveOrder.payment?.amount ?? liveOrder.final_amount;
  const manualPayableAmount =
    liveOrder.payment?.metadata?.payable_amount ?? liveOrder.payment?.amount ?? liveOrder.final_amount;
  const uniqueCode = liveOrder.payment?.metadata?.unique_code ?? 0;

  const proofForm = useForm<{
    sender_name: string;
    payment_proof_url: string;
    proof_file: File | null;
    manual_bank: string;
  }>({
    sender_name: order.payment?.metadata?.sender_name ?? '',
    payment_proof_url:
      order.payment_proof_url && !order.payment_proof_url.startsWith('/orders/') ? order.payment_proof_url : '',
    proof_file: null,
    manual_bank: order.payment?.metadata?.manual_bank ?? manualAccounts[0]?.bank ?? 'BCA',
  });

  const activeManualAccount =
    manualAccounts.find((a) => a.bank === proofForm.data.manual_bank) ??
    (liveOrder.payment?.metadata?.account_number
      ? {
          bank: liveOrder.payment.metadata.manual_bank ?? 'BCA',
          label: liveOrder.payment.metadata.manual_bank_label ?? liveOrder.payment.metadata.manual_bank ?? 'BCA',
          account_number: liveOrder.payment.metadata.account_number,
          account_name: liveOrder.payment.metadata.account_name ?? 'Muhammad Pratomo',
        }
      : manualAccounts[0] ?? null);

  useEffect(() => {
    setLiveOrder(order);
  }, [order]);

  useEffect(() => {
    let active = true;
    if (!qrisPayload) {
      setQrDataUrl(null);
      return;
    }

    QRCode.toDataURL(qrisPayload, {
      width: 320,
      margin: 2,
      color: { dark: '#0f172a', light: '#ffffff' },
    })
      .then((url) => {
        if (active) setQrDataUrl(url);
      })
      .catch(() => {
        if (active) setQrDataUrl(null);
      });

    return () => {
      active = false;
    };
  }, [qrisPayload]);

  useEffect(() => {
    const expiresAt = liveOrder.payment?.metadata?.expires_at;
    setCountdown(formatCountdown(expiresAt));
    if (!expiresAt || liveOrder.status !== 'pending') return;

    const id = window.setInterval(() => {
      setCountdown(formatCountdown(expiresAt));
    }, 1000);
    return () => window.clearInterval(id);
  }, [liveOrder.payment?.metadata?.expires_at, liveOrder.status]);

  const pollStatus = async (force = false) => {
    if (force) setCheckingNow(true);
    try {
      const { data } = await axios.get(`/orders/${liveOrder.order_number}/status${force ? '?force=1' : ''}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (data.gateway_warning) {
        setGatewayWarning(data.gateway_warning);
      } else {
        setGatewayWarning(null);
      }
      setLiveOrder((prev) => ({
        ...prev,
        status: data.status ?? prev.status,
        payment_status: data.payment_status ?? prev.payment_status,
        flow_status: data.flow_status ?? prev.flow_status,
        payment_proof_url: data.payment_proof_url ?? prev.payment_proof_url,
        paid_at: data.paid_at ?? prev.paid_at,
        refunded_at: data.refunded_at ?? prev.refunded_at,
        digiflazz_status: data.digiflazz_status ?? prev.digiflazz_status,
        digiflazz_sn: data.digiflazz_sn ?? prev.digiflazz_sn,
        digiflazz_message: data.digiflazz_message ?? prev.digiflazz_message,
        payment:
          prev.payment && data.payment
            ? {
                ...prev.payment,
                status: data.payment.status ?? prev.payment.status,
                amount: data.payment.amount ?? prev.payment.amount,
                payment_reference: data.payment.payment_reference ?? prev.payment.payment_reference,
                paid_at: data.payment.paid_at ?? prev.payment.paid_at,
                metadata: data.payment.metadata ?? prev.payment.metadata,
              }
            : prev.payment,
      }));
    } catch {
      // Abaikan error jaringan sesaat saat polling
    } finally {
      if (force) setCheckingNow(false);
    }
  };

  // Auto-polling selama masih menunggu pembayaran (pending) atau sedang proses top-up Digiflazz (processing)
  useEffect(() => {
    const isActiveFlow = liveOrder.status === 'pending' || liveOrder.status === 'processing';
    if (!isActiveFlow) return;

    const timer = window.setInterval(() => {
      void pollStatus(false);
    }, 4000);

    return () => window.clearInterval(timer);
  }, [liveOrder.order_number, liveOrder.status]);

  const isUnpaid = liveOrder.payment_status === 'unpaid' && liveOrder.status === 'pending';
  const isProcessingTopup = liveOrder.payment_status === 'paid' && liveOrder.status === 'processing';
  const isCompleted = liveOrder.status === 'completed';
  const isFailedOrCancelled = liveOrder.status === 'failed' || liveOrder.status === 'cancelled';

  const triggerSimulation = (status: 'success' | 'expired') => {
    setSimulating(status);
    router.post(
      `/orders/${liveOrder.order_number}/simulate-payment`,
      { status },
      {
        preserveScroll: true,
        onFinish: () => setSimulating(null),
      },
    );
  };

  const handleCopyQrisAmount = async () => {
    try {
      await navigator.clipboard.writeText(String(Math.round(qrisAmount)));
      setCopiedAmount(true);
      window.setTimeout(() => setCopiedAmount(false), 2000);
    } catch {
      // ignore
    }
  };

  return (
    <AppLayout breadcrumbs={[{ title: 'Orders', href: '/orders' }, { title: liveOrder.order_number, href: `/orders/${liveOrder.order_number}` }]}>
      <Head title={`Order ${liveOrder.order_number}`} />

      <div className="mx-auto w-full max-w-3xl min-w-0 overflow-x-clip px-3 sm:px-4 py-6 sm:py-8">
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
          <div className="min-w-0">
            <h1 className="font-orbitron text-lg sm:text-2xl font-bold text-white break-all">{liveOrder.order_number}</h1>
            <p className="mt-1 text-sm text-slate-400 break-words">{liveOrder.game?.name ?? '-'}</p>
          </div>
          <Link href="/orders">
            <Button variant="outline" className="border-slate-700 text-slate-200 hover:bg-slate-800 cursor-pointer">
              Kembali
            </Button>
          </Link>
        </div>

        <div className="space-y-4">
          {/* Live Automated Status Banner */}
          {isUnpaid && (
            <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between rounded-2xl border border-amber-500/40 bg-amber-500/10 p-5 text-amber-100">
              <div className="flex items-start gap-3">
                <Clock className="mt-0.5 h-6 w-6 flex-shrink-0 text-amber-400 animate-pulse" />
                <div>
                  <div className="font-semibold text-white">
                    {isQrisOrder
                      ? 'Menunggu Pembayaran QRIS'
                      : isManualTransferOrder
                        ? liveOrder.payment_proof_url
                          ? 'Bukti Transfer Terkirim — Menunggu Approval Admin'
                          : 'Menunggu Transfer Manual & Bukti Pembayaran'
                        : 'Menunggu Pembayaran Payment Gateway'}
                  </div>
                  <p className="mt-1 text-xs text-amber-200/90">
                    {isManualTransferOrder
                      ? 'Silakan transfer sesuai nominal unik ke rekening Muhammad Pratomo di bawah ini, lalu unggah bukti transfer agar Admin dapat memverifikasi dan memproses pesanan Anda.'
                      : isVoucherOrder
                        ? 'Pesanan sedang menunggu konfirmasi pembayaran otomatis. Kode voucher / paket akan langsung diproses begitu pembayaran terverifikasi.'
                        : 'Pesanan sedang menunggu konfirmasi pembayaran otomatis. Item top-up akan langsung dikirim ke akun game begitu pembayaran terverifikasi (tanpa perlu persetujuan Admin).'}
                  </p>
                  {liveOrder.payment_method === 'dana' &&
                    !liveOrder.payment?.metadata?.checkout_url &&
                    liveOrder.payment?.metadata?.dana_response_message && (
                      <p className="mt-2 text-xs text-amber-300 font-medium">
                        Info DANA: {liveOrder.payment.metadata.dana_response_message}
                      </p>
                    )}
                  {gatewayWarning && <p className="mt-2 text-xs text-orange-300 font-medium">{gatewayWarning}</p>}
                </div>
              </div>
              {liveOrder.payment_method === 'dana' && liveOrder.payment?.metadata?.checkout_url ? (
                <a
                  href={liveOrder.payment.metadata.checkout_url}
                  className="inline-flex items-center justify-center rounded-xl bg-[#108ee9] hover:bg-[#0c7cd5] px-5 py-3 text-sm font-bold text-white shadow-lg transition whitespace-nowrap"
                >
                  Bayar dengan DANA
                  <ExternalLink className="ml-2 h-4 w-4" />
                </a>
              ) : liveOrder.payment_method === 'dana' ? (
                <Button
                  type="button"
                  onClick={() => router.post(`/orders/${liveOrder.order_number}/pay-dana`)}
                  className="bg-[#108ee9] hover:bg-[#0c7cd5] text-white font-bold rounded-xl px-5 py-3 whitespace-nowrap cursor-pointer"
                >
                  Bayar dengan DANA
                  <ExternalLink className="ml-2 h-4 w-4" />
                </Button>
              ) : countdown ? (
                <div className="rounded-xl border border-amber-400/30 bg-black/30 px-4 py-2 text-center whitespace-nowrap">
                  <div className="text-[10px] uppercase tracking-wider text-amber-300/80">Sisa Waktu</div>
                  <div className="font-mono text-lg font-bold text-white">{countdown}</div>
                </div>
              ) : null}
            </div>
          )}

          {/* Panel Instruksi Transfer Manual & Konfirmasi Bukti Transfer */}
          {isUnpaid && isManualTransferOrder && (
            <Card className="border-blue-500/40 bg-[#232631]/95 overflow-hidden">
              <CardContent className="p-6 text-white space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <div className="inline-flex items-center gap-1.5 rounded-full bg-blue-500/15 px-3 py-1 text-xs font-semibold text-blue-300">
                      <Building2 className="h-3.5 w-3.5" />
                      Transfer Bank / E-Wallet Manual
                    </div>
                    <h2 className="mt-2 text-lg font-bold text-white">
                      Transfer Sesuai Nominal Unik &amp; Konfirmasi Bukti Transfer
                    </h2>
                  </div>
                  {liveOrder.payment_proof_url && (
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/40 bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-emerald-300">
                      <CheckCircle2 className="h-3.5 w-3.5" />
                      Bukti Transfer Sudah Dikirim
                    </span>
                  )}
                </div>

                {manualAccounts.length > 0 && (
                  <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                    {manualAccounts.map((acc) => {
                      const active = proofForm.data.manual_bank === acc.bank;
                      return (
                        <button
                          key={acc.bank}
                          type="button"
                          onClick={() => proofForm.setData('manual_bank', acc.bank)}
                          className={`rounded-xl border p-3 text-left transition cursor-pointer ${
                            active
                              ? 'border-blue-500 bg-blue-600/15'
                              : 'border-[#2a2d39] bg-[#1a1c23] hover:border-blue-500/40'
                          }`}
                        >
                          <div className="text-xs font-bold text-white">{acc.label ?? acc.bank}</div>
                          <div className="mt-1 font-mono text-xs text-blue-300">{acc.account_number}</div>
                          <div className="text-[11px] text-slate-400">a.n. {acc.account_name}</div>
                        </button>
                      );
                    })}
                  </div>
                )}

                <div className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4 space-y-3 text-sm">
                  {activeManualAccount && (
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#2a2d39] pb-3">
                      <div>
                        <div className="text-xs text-slate-400">
                          Rekening Tujuan ({activeManualAccount.label ?? activeManualAccount.bank})
                        </div>
                        <div className="font-mono text-base font-bold text-white mt-0.5">
                          {activeManualAccount.account_number}
                        </div>
                        <div className="text-xs text-blue-300">a.n. {activeManualAccount.account_name}</div>
                      </div>
                      <button
                        type="button"
                        onClick={async () => {
                          try {
                            await navigator.clipboard.writeText(activeManualAccount.account_number);
                            setCopiedAccount(true);
                            window.setTimeout(() => setCopiedAccount(false), 2000);
                          } catch {
                            // ignore
                          }
                        }}
                        className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800 hover:bg-slate-700 px-3 py-1.5 text-xs text-slate-200 cursor-pointer"
                      >
                        {copiedAccount ? <Check className="h-3.5 w-3.5 text-emerald-400" /> : <Copy className="h-3.5 w-3.5" />}
                        {copiedAccount ? 'No. Rek Tersalin' : 'Salin No. Rek'}
                      </button>
                    </div>
                  )}

                  <div className="flex items-center justify-between text-xs text-slate-400">
                    <span>Harga Pesanan</span>
                    <span className="text-slate-200">{formatRupiah(liveOrder.final_amount)}</span>
                  </div>
                  {uniqueCode > 0 && (
                    <div className="flex items-center justify-between text-xs text-slate-400">
                      <span>Kode Unik Verifikasi</span>
                      <span className="font-mono text-blue-300">+{formatRupiah(uniqueCode)}</span>
                    </div>
                  )}
                  <div className="flex items-center justify-between border-t border-[#2a2d39] pt-2.5">
                    <span className="font-semibold text-white">Total Transfer Tepat</span>
                    <div className="flex items-center gap-2">
                      <span className="text-lg font-extrabold text-blue-400">{formatRupiah(manualPayableAmount)}</span>
                      <button
                        type="button"
                        onClick={async () => {
                          try {
                            await navigator.clipboard.writeText(String(Math.round(manualPayableAmount)));
                            setCopiedAmount(true);
                            window.setTimeout(() => setCopiedAmount(false), 2000);
                          } catch {
                            // ignore
                          }
                        }}
                        className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800 hover:bg-slate-700 px-2 py-1 text-[11px] text-slate-200 cursor-pointer"
                      >
                        {copiedAmount ? <Check className="h-3.5 w-3.5 text-emerald-400" /> : <Copy className="h-3.5 w-3.5" />}
                        {copiedAmount ? 'Tersalin' : 'Salin'}
                      </button>
                    </div>
                  </div>
                  <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-2.5 text-[11px] text-amber-200">
                    Jika memakai M-Banking harap sertakan keterangan:{' '}
                    <strong>Pembelian Skin/diamond ({liveOrder.product?.name ?? 'Top Up'})</strong>
                  </div>
                </div>

                {liveOrder.payment_proof_url && (
                  <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3.5 text-xs text-emerald-200 flex flex-wrap items-center justify-between gap-2">
                    <div>
                      <strong>Bukti Transfer Tercatat:</strong>{' '}
                      {liveOrder.payment?.metadata?.sender_name && (
                        <span>Pengirim a.n. {liveOrder.payment.metadata.sender_name} • </span>
                      )}
                      <span>Menunggu verifikasi Admin. Anda tetap dapat memperbarui bukti di bawah bila diperlukan.</span>
                    </div>
                    {(liveOrder.payment_proof_url.startsWith('/') ||
                      liveOrder.payment_proof_url.startsWith('http://') ||
                      liveOrder.payment_proof_url.startsWith('https://')) && (
                      <a
                        href={liveOrder.payment_proof_url}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 font-semibold text-white underline"
                      >
                        Lihat Bukti <ExternalLink className="h-3.5 w-3.5" />
                      </a>
                    )}
                  </div>
                )}

                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    proofForm.post(`/orders/${liveOrder.order_number}/payment-proof`, {
                      forceFormData: true,
                      preserveScroll: true,
                    });
                  }}
                  className="space-y-4 rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4"
                >
                  <div className="text-sm font-semibold text-white">Form Konfirmasi Bukti Transfer</div>
                  <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-1.5">
                      <Label htmlFor="proof_sender_name" className="text-xs text-slate-300">
                        Nama Pemilik Rekening Pengirim *
                      </Label>
                      <Input
                        id="proof_sender_name"
                        required
                        placeholder="Contoh: Budi Santoso"
                        value={proofForm.data.sender_name}
                        onChange={(e) => proofForm.setData('sender_name', e.target.value)}
                        className="bg-[#232631] border-[#3a3d49] text-white"
                      />
                      {proofForm.errors.sender_name && (
                        <div className="text-xs text-red-400">{proofForm.errors.sender_name}</div>
                      )}
                    </div>

                    <div className="space-y-1.5">
                      <Label htmlFor="proof_file" className="text-xs text-slate-300">
                        Upload Screenshot Bukti Transfer (JPG/PNG maks 4MB)
                      </Label>
                      <input
                        id="proof_file"
                        type="file"
                        accept="image/*"
                        onChange={(e) => proofForm.setData('proof_file', e.target.files?.[0] ?? null)}
                        className="block w-full rounded-md border border-[#3a3d49] bg-[#232631] px-3 py-1.5 text-xs text-slate-200 file:mr-3 file:rounded file:border-0 file:bg-blue-600 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white cursor-pointer"
                      />
                      {proofForm.errors.proof_file && (
                        <div className="text-xs text-red-400">{proofForm.errors.proof_file}</div>
                      )}
                    </div>
                  </div>

                  <div className="space-y-1.5">
                    <Label htmlFor="proof_url_input" className="text-xs text-slate-300">
                      Atau Link Bukti Transfer / Nomor Referensi M-Banking
                    </Label>
                    <Input
                      id="proof_url_input"
                      placeholder="https://... atau No. Referensi Transfer Bank"
                      value={proofForm.data.payment_proof_url}
                      onChange={(e) => proofForm.setData('payment_proof_url', e.target.value)}
                      className="bg-[#232631] border-[#3a3d49] text-white"
                    />
                    {proofForm.errors.payment_proof_url && (
                      <div className="text-xs text-red-400">{proofForm.errors.payment_proof_url}</div>
                    )}
                  </div>

                  <Button
                    type="submit"
                    disabled={proofForm.processing}
                    className="w-full bg-blue-600 hover:bg-blue-500 text-white font-semibold cursor-pointer"
                  >
                    {proofForm.processing ? (
                      <>
                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                        Mengirim Bukti Transfer...
                      </>
                    ) : (
                      <>
                        <Upload className="mr-2 h-4 w-4" />
                        {liveOrder.payment_proof_url ? 'Perbarui Bukti Transfer' : 'Kirim Bukti Transfer ke Admin'}
                      </>
                    )}
                  </Button>
                </form>
              </CardContent>
            </Card>
          )}

          {/* Panel Pembayaran QRIS Dinamis ShopeePay Partner */}
          {isUnpaid && isQrisOrder && (
            <Card className="border-orange-500/40 bg-[#232631]/95 overflow-hidden">
              <CardContent className="p-6 text-white">
                <div className="flex flex-col gap-6 md:flex-row md:items-center">
                  {/* Left: QR Image Box */}
                  <div className="flex flex-col items-center justify-center w-full max-w-[288px] mx-auto md:mx-0 md:w-72 flex-shrink-0">
                    {qrDataUrl ? (
                      <div className="w-full rounded-2xl bg-white p-3.5 sm:p-4 text-center text-slate-900 shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-2 mb-2">
                          <span className="text-xs font-extrabold tracking-wider text-slate-800">QRIS</span>
                          <span className="rounded bg-orange-100 px-2 py-0.5 text-[10px] font-bold text-orange-700">
                            ShopeePay Partner
                          </span>
                        </div>
                        <div className="text-sm font-bold text-slate-900 truncate">
                          {(() => {
                            const rawName = (liveOrder.payment?.metadata?.qris_merchant_name ?? '').trim();
                            if (!rawName || rawName.toLowerCase() === 'warkop tomsky') {
                              return 'TomSkyShop';
                            }
                            return rawName;
                          })()}
                        </div>
                        <img
                          src={qrDataUrl}
                          alt={`QRIS ${liveOrder.order_number}`}
                          className="mx-auto my-2 h-48 w-48 sm:h-56 sm:w-56 max-w-full rounded-lg"
                        />
                        <div className="text-lg font-extrabold text-orange-600">{formatRupiah(qrisAmount)}</div>
                        <div className="text-[11px] text-slate-500 mt-0.5">Nominal terkunci otomatis saat di-scan</div>
                      </div>
                    ) : (
                      <div className="w-full rounded-2xl border border-dashed border-orange-500/40 bg-orange-500/5 p-6 text-center space-y-3">
                        <QrCode className="mx-auto h-12 w-12 text-orange-400/70" />
                        <div className="text-sm font-semibold text-orange-200">Gambar QRIS Toko Belum Diatur</div>
                        <p className="text-xs text-slate-400">
                          {liveOrder.payment?.metadata?.qris_warning ??
                            'Admin perlu mengunggah gambar QRIS statis ShopeePay Partner terlebih dahulu.'}
                        </p>
                        {isAdmin && (
                          <Link href="/admin/qris">
                            <Button size="sm" className="bg-orange-600 hover:bg-orange-500 text-white cursor-pointer mt-1">
                              Atur QRIS di Panel Admin
                            </Button>
                          </Link>
                        )}
                      </div>
                    )}

                    {qrDataUrl && (
                      <a
                        href={qrDataUrl}
                        download={`QRIS-${liveOrder.order_number}.png`}
                        className="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-xl border border-slate-600 bg-slate-800/80 hover:bg-slate-700 px-4 py-2.5 text-xs font-semibold text-slate-100 transition"
                      >
                        <Download className="h-4 w-4" />
                        Unduh Gambar QRIS
                      </a>
                    )}
                  </div>

                  {/* Right: Payment Nominal & Instructions */}
                  <div className="flex-1 space-y-4">
                    <div>
                      <div className="inline-flex items-center gap-1.5 rounded-full bg-orange-500/15 px-3 py-1 text-xs font-semibold text-orange-300">
                        <QrCode className="h-3.5 w-3.5" />
                        Mendukung Semua E-Wallet &amp; Mobile Banking
                      </div>
                      <h2 className="mt-2 text-lg font-bold text-white">Scan Kode QR untuk Menyelesaikan Pembayaran</h2>
                      <p className="mt-1 text-xs text-slate-300">
                        Buka aplikasi <strong>ShopeePay, GoPay, DANA, OVO, BCA Mobile, Livin&apos; Mandiri, BRImo, SeaBank</strong>, atau aplikasi bank lainnya, lalu scan gambar QR di samping (atau unduh gambar QR lalu pilih dari galeri).
                      </p>
                    </div>

                    <div className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4 space-y-2 text-sm">
                      <div className="flex items-center justify-between text-xs text-slate-400">
                        <span>Harga Pesanan</span>
                        <span className="text-slate-200">{formatRupiah(liveOrder.final_amount)}</span>
                      </div>
                      {uniqueCode > 0 && (
                        <div className="flex items-center justify-between text-xs text-slate-400">
                          <span>Kode Unik Verifikasi Otomatis</span>
                          <span className="text-orange-300 font-mono">+{formatRupiah(uniqueCode)}</span>
                        </div>
                      )}
                      <div className="flex items-center justify-between border-t border-[#2a2d39] pt-2.5">
                        <span className="font-semibold text-white">Total Bayar QRIS</span>
                        <div className="flex items-center gap-2">
                          <span className="text-lg font-extrabold text-orange-400">{formatRupiah(qrisAmount)}</span>
                          <button
                            type="button"
                            onClick={handleCopyQrisAmount}
                            className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800 hover:bg-slate-700 px-2 py-1 text-[11px] text-slate-200 cursor-pointer"
                            title="Salin nominal"
                          >
                            {copiedAmount ? <Check className="h-3.5 w-3.5 text-emerald-400" /> : <Copy className="h-3.5 w-3.5" />}
                            {copiedAmount ? 'Tersalin' : 'Salin'}
                          </button>
                        </div>
                      </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                      <Button
                        type="button"
                        disabled={checkingNow}
                        onClick={() => void pollStatus(true)}
                        className="bg-orange-600 hover:bg-orange-500 text-white font-semibold cursor-pointer"
                      >
                        {checkingNow ? (
                          <>
                            <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                            Mengecek Pembayaran...
                          </>
                        ) : (
                          <>
                            <RefreshCw className="mr-2 h-4 w-4" />
                            Saya Sudah Bayar — Cek Sekarang
                          </>
                        )}
                      </Button>
                      <span className="text-xs text-slate-400">Halaman ini juga mengecek otomatis setiap 4 detik.</span>
                    </div>
                  </div>
                </div>
              </CardContent>
            </Card>
          )}

          {isProcessingTopup && (
            <div className="flex items-start gap-3 rounded-2xl border border-blue-500/40 bg-blue-500/10 p-5 text-blue-100">
              <Loader2 className="mt-0.5 h-6 w-6 flex-shrink-0 text-blue-400 animate-spin" />
              <div>
                <div className="font-semibold text-white">
                  {isVoucherOrder
                    ? 'Pembayaran Masuk — Memproses Voucher / Paket...'
                    : 'Pembayaran Masuk — Mengirim Item Top Up...'}
                </div>
                <p className="mt-1 text-xs text-blue-200/90">
                  Pembayaran telah terkonfirmasi otomatis. Sistem sedang memproses pesanan Anda ke server Digiflazz, halaman ini akan diperbarui otomatis.
                </p>
              </div>
            </div>
          )}

          {isCompleted && (
            <div className="flex items-start gap-3 rounded-2xl border border-emerald-500/40 bg-emerald-500/10 p-5 text-emerald-100">
              <CheckCircle2 className="mt-0.5 h-6 w-6 flex-shrink-0 text-emerald-400" />
              <div>
                <div className="font-semibold text-white">
                  {isVoucherOrder
                    ? 'Transaksi Selesai — Voucher / Paket Berhasil Diproses!'
                    : 'Transaksi Selesai — Top Up Telah Masuk!'}
                </div>
                <p className="mt-1 text-xs text-emerald-200/90">
                  {isVoucherOrder
                    ? `Pembayaran tervalidasi & layanan telah diproses untuk tujuan ${liveOrder.target_user_id}. Cek Kode Voucher / SN di rincian pesanan di bawah.`
                    : `Pembayaran tervalidasi & produk telah berhasil dikirim ke akun ${liveOrder.target_nickname ?? liveOrder.target_user_id}.`}
                </p>
              </div>
            </div>
          )}

          {isFailedOrCancelled && (
            <div className="flex items-start gap-3 rounded-2xl border border-red-500/40 bg-red-500/10 p-5 text-red-100">
              <XCircle className="mt-0.5 h-6 w-6 flex-shrink-0 text-red-400" />
              <div className="space-y-2">
                <div className="font-semibold text-white">
                  {liveOrder.status === 'cancelled' ? 'Pesanan Dibatalkan / Kedaluwarsa' : 'Transaksi Gagal'}
                </div>
                <p className="text-xs text-red-200/90">
                  {liveOrder.payment?.metadata?.rejection_reason
                    ? `Bukti transfer ditolak Admin: ${liveOrder.payment.metadata.rejection_reason}`
                    : (liveOrder.digiflazz_message ?? 'Pembayaran tidak berhasil atau pesanan gagal diproses oleh supplier.')}
                </p>
                {liveOrder.flow_status === 'REFUNDED' && (
                  <div className="rounded-xl border border-emerald-500/40 bg-emerald-500/15 px-3.5 py-2.5 text-xs text-emerald-200">
                    <strong>Auto-Refund Aktif:</strong> Dana sebesar{' '}
                    <span className="font-bold text-white">
                      {formatRupiah(liveOrder.sell_price_rupiah ?? liveOrder.final_amount)}
                    </span>{' '}
                    telah dikembalikan secara otomatis ke{' '}
                    <Link href="/wallet" className="font-bold text-emerald-300 underline">
                      Saldo Wallet Anda
                    </Link>
                    .
                  </div>
                )}
              </div>
            </div>
          )}

          {/* Panel Simulator Callback Payment Gateway (Khusus Mode Testing sebelum PG Live dipasang) */}
          {simulatorEnabled && isUnpaid && (
            <Card className="border-indigo-500/40 bg-indigo-950/30">
              <CardContent className="p-5 text-white">
                <div className="flex items-center gap-2 text-sm font-semibold text-indigo-300">
                  <Zap className="h-4 w-4 text-indigo-400" />
                  Simulator Callback Payment Gateway (Mode Testing)
                </div>
                <p className="mt-1 text-xs text-slate-300">
                  Gunakan tombol di bawah untuk menyimulasikan notifikasi webhook dari Payment Gateway. Saat klik{' '}
                  <strong>Simulasikan Pembayaran Masuk</strong>, sistem otomatis mengubah status ke <code>processing</code>, menembak Digiflazz, dan berubah menjadi <code>completed</code> begitu diamond terkirim.
                </p>
                <div className="mt-4 flex flex-wrap gap-3">
                  <Button
                    type="button"
                    disabled={simulating !== null}
                    onClick={() => triggerSimulation('success')}
                    className="bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer"
                  >
                    {simulating === 'success' ? (
                      <>
                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                        Memproses Callback &amp; Kirim Diamond...
                      </>
                    ) : (
                      <>
                        <ShieldCheck className="mr-2 h-4 w-4" />
                        Simulasikan Pembayaran Masuk (Paid)
                      </>
                    )}
                  </Button>

                  <Button
                    type="button"
                    variant="outline"
                    disabled={simulating !== null}
                    onClick={() => triggerSimulation('expired')}
                    className="border-red-500/40 bg-transparent text-red-300 hover:bg-red-500/10 cursor-pointer"
                  >
                    {simulating === 'expired' ? 'Membatalkan...' : 'Simulasikan Expired / Batal'}
                  </Button>
                </div>
              </CardContent>
            </Card>
          )}

          <Card className="border-[#2a2d39] bg-[#232631]/80">
            <CardContent className="p-6 text-white">
              <div className="flex flex-wrap gap-2 text-xs">
                <span
                  className={`rounded-full px-2.5 py-0.5 font-medium ${
                    isCompleted
                      ? 'bg-emerald-500/20 text-emerald-300'
                      : isProcessingTopup
                        ? 'bg-blue-500/20 text-blue-300'
                        : isFailedOrCancelled
                          ? 'bg-red-500/20 text-red-300'
                          : 'bg-amber-500/20 text-amber-300'
                  }`}
                >
                  {liveOrder.status}
                </span>
                <span
                  className={`rounded-full px-2.5 py-0.5 font-medium ${
                    liveOrder.payment_status === 'paid'
                      ? 'bg-emerald-500/20 text-emerald-300'
                      : liveOrder.payment_status === 'failed'
                        ? 'bg-red-500/20 text-red-300'
                        : 'bg-amber-500/20 text-amber-300'
                  }`}
                >
                  {liveOrder.payment_status}
                </span>
                {liveOrder.payment_method && (
                  <span className="rounded-full bg-[#2a2d39] px-2.5 py-0.5 uppercase">{liveOrder.payment_method}</span>
                )}
              </div>

              <div className="mt-4 grid gap-3 md:grid-cols-2">
                <div>
                  <div className="text-xs text-[#8a8f9e]">Produk</div>
                  <div className="font-semibold text-white">{liveOrder.product?.name ?? '-'}</div>
                </div>
                <div>
                  <div className="text-xs text-[#8a8f9e]">
                    {isVoucherOrder ? 'Tujuan / Nomor Pelanggan' : 'Target User ID'}
                  </div>
                  <div className="font-semibold text-white">{liveOrder.target_user_id}</div>
                  {liveOrder.target_nickname && (
                    <div className="text-xs text-emerald-400 mt-0.5">Nickname: {liveOrder.target_nickname}</div>
                  )}
                </div>
                <div>
                  <div className="text-xs text-[#8a8f9e]">Total</div>
                  <div className="font-semibold text-white">{formatRupiah(liveOrder.total_amount)}</div>
                </div>
                <div>
                  <div className="text-xs text-[#8a8f9e]">Final</div>
                  <div className="font-semibold text-white">{formatRupiah(liveOrder.final_amount)}</div>
                </div>
                {liveOrder.digiflazz_sn && (
                  <div className="md:col-span-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3.5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <div className="text-xs text-emerald-200/80">
                          {isVoucherOrder ? 'Kode Voucher / Serial Number (SN)' : 'Serial Number (SN)'}
                        </div>
                        <div className="mt-0.5 font-mono font-bold text-emerald-300 break-all">
                          {liveOrder.digiflazz_sn}
                        </div>
                      </div>
                      <button
                        type="button"
                        onClick={async () => {
                          try {
                            await navigator.clipboard.writeText(liveOrder.digiflazz_sn ?? '');
                            setCopiedSn(true);
                            window.setTimeout(() => setCopiedSn(false), 2000);
                          } catch {
                            // ignore
                          }
                        }}
                        className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/40 bg-[#1a1c23] hover:bg-slate-800 px-3 py-1.5 text-xs font-semibold text-emerald-300 cursor-pointer"
                      >
                        {copiedSn ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                        {copiedSn ? 'SN Tersalin' : 'Salin SN'}
                      </button>
                    </div>
                  </div>
                )}
                {liveOrder.digiflazz_message && (
                  <div className="md:col-span-2">
                    <div className="text-xs text-[#8a8f9e]">Keterangan Top Up</div>
                    <div className="text-sm text-slate-300">{liveOrder.digiflazz_message}</div>
                  </div>
                )}
              </div>
            </CardContent>
          </Card>

          {liveOrder.payment && (
            <Card className="border-[#2a2d39] bg-[#232631]/80">
              <CardContent className="p-6 text-white">
                <div className="text-sm font-semibold text-white">Pembayaran</div>
                <div className="mt-3 grid gap-2 text-sm">
                  <div className="flex items-center justify-between">
                    <span className="text-[#8a8f9e]">Status</span>
                    <span className="font-medium">{liveOrder.payment.status}</span>
                  </div>
                  <div className="flex items-center justify-between">
                    <span className="text-[#8a8f9e]">Nominal Tagihan</span>
                    <span>{formatRupiah(liveOrder.payment.amount)}</span>
                  </div>
                  {uniqueCode > 0 && (
                    <div className="flex items-center justify-between">
                      <span className="text-[#8a8f9e]">Kode Unik QRIS</span>
                      <span className="font-mono text-xs text-orange-300">+{formatRupiah(uniqueCode)}</span>
                    </div>
                  )}
                  {liveOrder.payment.payment_number && (
                    <div className="flex items-center justify-between">
                      <span className="text-[#8a8f9e]">Nomor Tagihan</span>
                      <span className="font-mono text-xs">{liveOrder.payment.payment_number}</span>
                    </div>
                  )}
                  {liveOrder.payment.payment_reference && (
                    <div className="flex items-center justify-between">
                      <span className="text-[#8a8f9e]">Referensi Gateway</span>
                      <span className="font-mono text-xs text-emerald-400">{liveOrder.payment.payment_reference}</span>
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>
          )}
        </div>
      </div>
    </AppLayout>
  );
}
