import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { PageProps } from '@/types';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import axios from 'axios';
import { useEffect, useState } from 'react';
import { CheckCircle2, Clock, ExternalLink, Loader2, ShieldCheck, XCircle, Zap } from 'lucide-react';

interface OrderDetail {
  id: number;
  order_number: string;
  status: string;
  payment_status: string;
  payment_method: string | null;
  target_user_id: string;
  target_nickname?: string | null;
  quantity: number;
  total_amount: number;
  discount_amount: number;
  final_amount: number;
  created_at: string;
  paid_at: string | null;
  digiflazz_status?: string | null;
  digiflazz_sn?: string | null;
  digiflazz_message?: string | null;
  has_coupon?: boolean;
  game: { id: number; name: string; slug: string } | null;
  product: { id: number; name: string; slug: string } | null;
  payment: {
    id: number;
    status: string;
    payment_number: string | null;
    payment_reference: string | null;
    amount: number;
    paid_at: string | null;
    metadata?: {
      payment_method_name?: string;
      account_number?: string | null;
      account_name?: string | null;
      expires_at?: string | null;
      checkout_url?: string | null;
      dana_response_code?: string | null;
      dana_response_message?: string | null;
    } | null;
  } | null;
}

type OrderShowProps = PageProps<{
  order: OrderDetail;
  simulatorEnabled?: boolean;
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

export default function OrderShow() {
  const { order, simulatorEnabled } = usePage<OrderShowProps>().props;
  const [liveOrder, setLiveOrder] = useState<OrderDetail>(order);
  const [simulating, setSimulating] = useState<'success' | 'expired' | null>(null);

  useEffect(() => {
    setLiveOrder(order);
  }, [order]);

  // Auto-polling selama masih menunggu pembayaran (pending) atau sedang proses top-up Digiflazz (processing)
  useEffect(() => {
    const isActiveFlow = liveOrder.status === 'pending' || liveOrder.status === 'processing';
    if (!isActiveFlow) return;

    const timer = window.setInterval(async () => {
      try {
        const { data } = await axios.get(`/orders/${liveOrder.order_number}/status`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        setLiveOrder((prev) => ({
          ...prev,
          status: data.status ?? prev.status,
          payment_status: data.payment_status ?? prev.payment_status,
          paid_at: data.paid_at ?? prev.paid_at,
          digiflazz_status: data.digiflazz_status ?? prev.digiflazz_status,
          digiflazz_sn: data.digiflazz_sn ?? prev.digiflazz_sn,
          digiflazz_message: data.digiflazz_message ?? prev.digiflazz_message,
          payment: prev.payment && data.payment
            ? {
                ...prev.payment,
                status: data.payment.status ?? prev.payment.status,
                payment_reference: data.payment.payment_reference ?? prev.payment.payment_reference,
                paid_at: data.payment.paid_at ?? prev.payment.paid_at,
              }
            : prev.payment,
        }));
      } catch {
        // Abaikan error jaringan sesaat saat polling
      }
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

  return (
    <AppLayout breadcrumbs={[{ title: 'Orders', href: '/orders' }, { title: liveOrder.order_number, href: `/orders/${liveOrder.order_number}` }]}>
      <Head title={`Order ${liveOrder.order_number}`} />

      <div className="mx-auto w-full max-w-3xl px-4 py-8">
        <div className="mb-6 flex items-center justify-between">
          <div>
            <h1 className="font-orbitron text-2xl font-bold text-white">{liveOrder.order_number}</h1>
            <p className="mt-1 text-slate-400">{liveOrder.game?.name ?? '-'}</p>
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
                  <div className="font-semibold text-white">Menunggu Pembayaran Payment Gateway</div>
                  <p className="mt-1 text-xs text-amber-200/90">
                    Pesanan sedang menunggu konfirmasi pembayaran otomatis. Diamond akan langsung dikirim ke akun game begitu pembayaran terverifikasi (tanpa perlu persetujuan Admin).
                  </p>
                  {!liveOrder.payment?.metadata?.checkout_url && liveOrder.payment?.metadata?.dana_response_message && (
                    <p className="mt-2 text-xs text-amber-300 font-medium">
                      Info DANA: {liveOrder.payment.metadata.dana_response_message}
                    </p>
                  )}
                </div>
              </div>
              {liveOrder.payment?.metadata?.checkout_url ? (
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
              ) : null}
            </div>
          )}

          {isProcessingTopup && (
            <div className="flex items-start gap-3 rounded-2xl border border-blue-500/40 bg-blue-500/10 p-5 text-blue-100">
              <Loader2 className="mt-0.5 h-6 w-6 flex-shrink-0 text-blue-400 animate-spin" />
              <div>
                <div className="font-semibold text-white">Pembayaran Masuk — Mengirim Diamond...</div>
                <p className="mt-1 text-xs text-blue-200/90">
                  Pembayaran telah terkonfirmasi otomatis oleh Payment Gateway. Sistem sedang memproses pengiriman item ke akun game Anda, halaman ini akan diperbarui otomatis.
                </p>
              </div>
            </div>
          )}

          {isCompleted && (
            <div className="flex items-start gap-3 rounded-2xl border border-emerald-500/40 bg-emerald-500/10 p-5 text-emerald-100">
              <CheckCircle2 className="mt-0.5 h-6 w-6 flex-shrink-0 text-emerald-400" />
              <div>
                <div className="font-semibold text-white">Transaksi Selesai — Diamond Telah Masuk!</div>
                <p className="mt-1 text-xs text-emerald-200/90">
                  Pembayaran tervalidasi &amp; produk telah berhasil dikirim ke akun {liveOrder.target_nickname ?? liveOrder.target_user_id}.
                </p>
              </div>
            </div>
          )}

          {isFailedOrCancelled && (
            <div className="flex items-start gap-3 rounded-2xl border border-red-500/40 bg-red-500/10 p-5 text-red-100">
              <XCircle className="mt-0.5 h-6 w-6 flex-shrink-0 text-red-400" />
              <div>
                <div className="font-semibold text-white">
                  {liveOrder.status === 'cancelled' ? 'Pesanan Dibatalkan / Kedaluwarsa' : 'Transaksi Gagal'}
                </div>
                <p className="mt-1 text-xs text-red-200/90">
                  {liveOrder.digiflazz_message ?? 'Pembayaran tidak berhasil atau melewati batas waktu pembayaran.'}
                </p>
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
                  <div className="text-xs text-[#8a8f9e]">Target User ID</div>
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
                  <div className="md:col-span-2">
                    <div className="text-xs text-[#8a8f9e]">Serial Number (SN)</div>
                    <div className="font-mono font-semibold text-emerald-400 break-all">{liveOrder.digiflazz_sn}</div>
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
                    <span className="text-[#8a8f9e]">Nominal</span>
                    <span>{formatRupiah(liveOrder.payment.amount)}</span>
                  </div>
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
