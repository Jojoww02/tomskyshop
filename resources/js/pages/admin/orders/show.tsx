import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageProps } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, ExternalLink, FileCheck2, Save, XCircle } from 'lucide-react';

interface OrderDetail {
  id: number;
  order_number: string;
  target_user_id: string;
  target_nickname?: string | null;
  buyer_phone?: string | null;
  quantity: number;
  total_amount: number;
  discount_amount: number;
  final_amount: number;
  sell_price_rupiah?: number;
  status: string;
  payment_status: string;
  payment_method: string | null;
  payment_proof_url?: string | null;
  paid_at: string | null;
  digiflazz_status?: string | null;
  digiflazz_sn?: string | null;
  digiflazz_message?: string | null;
  admin_notes: string | null;
  created_at: string;
  updated_at: string;
  user: { id: number; name: string; email: string } | null;
  game: { id: number; name: string } | null;
  product: { id: number; name: string } | null;
  payment: {
    id: number;
    status: string;
    payment_number: string;
    amount: number;
    paid_at: string | null;
    payment_reference: string | null;
    metadata: Record<string, unknown> | null;
  } | null;
  promo: { code: string; discount_amount: number } | null;
}

type AdminOrdersShowProps = PageProps<{
  order: OrderDetail;
  statusOptions: string[];
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

function formatDate(value: string | null) {
  if (!value) return '-';
  const d = new Date(value);
  return d.toLocaleString('id-ID');
}

export default function AdminOrdersShow() {
  const { order, statusOptions } = usePage<AdminOrdersShowProps>().props;

  const form = useForm({
    status: order.status,
    admin_notes: order.admin_notes ?? '',
  });

  const approveForm = useForm({
    admin_notes: '',
  });

  const rejectForm = useForm({
    reason: '',
  });

  const paymentMeta = (order.payment?.metadata ?? {}) as Record<string, unknown>;
  const isManualOrder = order.payment_method === 'manual_transfer' || Boolean(order.payment_proof_url);
  const canVerifyManualPayment = order.payment_status === 'unpaid' && order.status === 'pending' && isManualOrder;
  const proofUrl = (order.payment_proof_url ?? '').trim();
  const isProofLink = proofUrl.startsWith('/') || proofUrl.startsWith('http://') || proofUrl.startsWith('https://');
  const isUploadedImageProof =
    proofUrl.includes('/payment-proof-file') || /\.(png|jpe?g|webp|gif)(\?.*)?$/i.test(proofUrl);

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'Admin', href: '/admin' },
        { title: 'Orders', href: '/admin/orders' },
        { title: order.order_number, href: `/admin/orders/${order.order_number}` },
      ]}
    >
      <Head title={`Admin - Order ${order.order_number}`} />

      <div className="mx-auto w-full max-w-6xl min-w-0 overflow-x-clip px-4 py-8">
        <div className="mb-6 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
          <div>
            <h1 className="font-orbitron text-3xl font-bold text-white">Detail Order</h1>
            <p className="mt-1 text-slate-400">{order.order_number}</p>
          </div>
          <div className="flex gap-2">
            <Link href="/admin/orders">
              <Button variant="outline" className="border-slate-700 text-slate-200 hover:bg-slate-800">
                <ArrowLeft className="h-4 w-4 mr-1" />
                Kembali
              </Button>
            </Link>
          </div>
        </div>

        <div className="grid gap-6 lg:grid-cols-5">
          <div className="lg:col-span-3 min-w-0">
            <Card className="min-w-0 overflow-hidden border-slate-800 bg-slate-900/80">
              <CardContent className="p-6">
                <div className="grid gap-4 md:grid-cols-2">
                  <div>
                    <div className="text-sm text-slate-400">User</div>
                    <div className="mt-1 text-white">{order.user?.name ?? '-'}</div>
                    <div className="text-xs text-slate-500">{order.user?.email ?? ''}</div>
                  </div>
                  <div>
                    <div className="text-sm text-slate-400">Game / Produk</div>
                    <div className="mt-1 text-white">{order.game?.name ?? '-'}</div>
                    <div className="text-xs text-slate-500">{order.product?.name ?? ''}</div>
                  </div>
                  <div>
                    <div className="text-sm text-slate-400">Target</div>
                    <div className="mt-1 text-white">{order.target_user_id}</div>
                    {order.target_nickname && (
                      <div className="text-xs text-emerald-400">Nickname: {order.target_nickname}</div>
                    )}
                    <div className="text-xs text-slate-500">Quantity: {order.quantity}</div>
                  </div>
                  <div>
                    <div className="text-sm text-slate-400">Waktu</div>
                    <div className="mt-1 text-white">{formatDate(order.created_at)}</div>
                    <div className="text-xs text-slate-500">Updated: {formatDate(order.updated_at)}</div>
                  </div>
                </div>

                <div className="mt-6 rounded-xl border border-slate-800 bg-slate-950 p-4">
                  <div className="flex items-center justify-between text-sm text-slate-300">
                    <span>Total</span>
                    <span className="text-white">{formatRupiah(order.total_amount)}</span>
                  </div>
                  <div className="mt-2 flex items-center justify-between text-sm text-slate-300">
                    <span>Diskon</span>
                    <span className="text-white">{formatRupiah(order.discount_amount)}</span>
                  </div>
                  <div className="mt-3 flex items-center justify-between border-t border-slate-800 pt-3 text-sm text-slate-300">
                    <span>Final</span>
                    <span className="text-white">{formatRupiah(order.final_amount)}</span>
                  </div>
                  {order.promo && (
                    <div className="mt-3 text-xs text-slate-500">
                      Promo: <span className="text-slate-300">{order.promo.code}</span> ({formatRupiah(order.promo.discount_amount)})
                    </div>
                  )}
                </div>

                <div className="mt-6 grid gap-4 md:grid-cols-2">
                  <div className="rounded-xl border border-slate-800 bg-slate-950 p-4">
                    <div className="text-sm text-slate-400">Status Order</div>
                    <div className="mt-1 text-lg font-semibold text-white">{order.status}</div>
                  </div>
                  <div className="rounded-xl border border-slate-800 bg-slate-950 p-4">
                    <div className="text-sm text-slate-400">Status Pembayaran</div>
                    <div className="mt-1 text-lg font-semibold text-white">{order.payment_status}</div>
                    <div className="mt-1 text-xs text-slate-500">{order.payment_method ?? '-'}</div>
                    <div className="mt-1 text-xs text-slate-500">Paid at: {formatDate(order.paid_at)}</div>
                  </div>
                </div>

                {order.payment && (
                  <div className="mt-6 rounded-xl border border-slate-800 bg-slate-950 p-4">
                    <div className="text-sm text-slate-300">Payment</div>
                    <div className="mt-2 grid gap-2 text-sm">
                      <div className="flex items-center justify-between text-slate-300">
                        <span>Payment Number</span>
                        <span className="text-white">{order.payment.payment_number}</span>
                      </div>
                      <div className="flex items-center justify-between text-slate-300">
                        <span>Status</span>
                        <span className="text-white">{order.payment.status}</span>
                      </div>
                      <div className="flex items-center justify-between text-slate-300">
                        <span>Amount</span>
                        <span className="text-white">{formatRupiah(order.payment.amount)}</span>
                      </div>
                      <div className="flex items-center justify-between text-slate-300">
                        <span>Paid At</span>
                        <span className="text-white">{formatDate(order.payment.paid_at)}</span>
                      </div>
                    </div>
                  </div>
                )}
              </CardContent>
            </Card>
          </div>

          <div className="lg:col-span-2 min-w-0 space-y-6">
            {isManualOrder && (
              <Card className="min-w-0 overflow-hidden border-blue-500/40 bg-slate-900/90">
                <CardContent className="p-6 space-y-4">
                  <div className="flex items-center gap-2 text-lg font-semibold text-white">
                    <FileCheck2 className="h-5 w-5 text-blue-400" />
                    Verifikasi Bukti Transfer Manual
                  </div>

                  <div className="rounded-xl border border-slate-800 bg-slate-950 p-4 space-y-2 text-xs text-slate-300">
                    <div className="flex items-center justify-between">
                      <span className="text-slate-400">Tujuan Transfer</span>
                      <span className="font-semibold text-white">
                        {String(paymentMeta.manual_bank_label ?? paymentMeta.manual_bank ?? '-')} •{' '}
                        {String(paymentMeta.account_number ?? '-')}
                      </span>
                    </div>
                    <div className="flex items-center justify-between">
                      <span className="text-slate-400">Nominal Tagihan Unik</span>
                      <span className="font-bold text-blue-400 text-sm">
                        {formatRupiah(Number(paymentMeta.payable_amount ?? order.payment?.amount ?? order.final_amount))}
                      </span>
                    </div>
                    <div className="flex items-center justify-between">
                      <span className="text-slate-400">Nama Pengirim</span>
                      <span className="font-semibold text-white">{String(paymentMeta.sender_name ?? '-')}</span>
                    </div>
                    {Boolean(paymentMeta.rejection_reason) && (
                      <div className="rounded-lg border border-red-500/30 bg-red-500/10 p-2 text-red-300">
                        Ditolak: {String(paymentMeta.rejection_reason)}
                      </div>
                    )}
                  </div>

                  {proofUrl ? (
                    <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 space-y-3">
                      <div className="text-xs font-semibold text-emerald-300">Bukti Transfer dari Pembeli:</div>
                      {isUploadedImageProof && (
                        <a href={proofUrl} target="_blank" rel="noreferrer" className="block">
                          <img
                            src={proofUrl}
                            alt={`Bukti ${order.order_number}`}
                            className="max-h-64 w-full rounded-lg border border-slate-700 object-contain bg-black/40"
                          />
                        </a>
                      )}
                      {isProofLink ? (
                        <a
                          href={proofUrl}
                          target="_blank"
                          rel="noreferrer"
                          className="inline-flex items-center gap-1.5 text-xs font-semibold text-white underline break-all"
                        >
                          Buka Bukti Transfer <ExternalLink className="h-3.5 w-3.5 flex-shrink-0" />
                        </a>
                      ) : (
                        <div className="font-mono text-xs text-white break-all">{proofUrl}</div>
                      )}
                    </div>
                  ) : (
                    <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
                      Pembeli belum mengunggah bukti transfer. Pastikan dana sudah benar-benar masuk di mutasi rekening sebelum klik Approve.
                    </div>
                  )}

                  {canVerifyManualPayment && (
                    <div className="space-y-4 pt-1">
                      <div className="space-y-2">
                        <Label htmlFor="approve_notes" className="text-xs text-slate-300">
                          Catatan Approval (Opsional)
                        </Label>
                        <Input
                          id="approve_notes"
                          placeholder="Contoh: Mutasi BCA sesuai Rp..."
                          value={approveForm.data.admin_notes}
                          onChange={(e) => approveForm.setData('admin_notes', e.target.value)}
                        />
                        <Button
                          type="button"
                          disabled={approveForm.processing || rejectForm.processing}
                          onClick={() =>
                            approveForm.post(`/admin/orders/${order.order_number}/approve-payment`, {
                              preserveScroll: true,
                            })
                          }
                          className="w-full bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer"
                        >
                          <CheckCircle2 className="h-4 w-4 mr-1.5" />
                          {approveForm.processing ? 'Memproses & Mengirim Diamond...' : 'Approve Bukti & Kirim Diamond'}
                        </Button>
                      </div>

                      <div className="border-t border-slate-800 pt-3 space-y-2">
                        <Label htmlFor="reject_reason" className="text-xs text-red-300">
                          Tolak Bukti Transfer (Wajib isi alasan jika bukti tidak sesuai)
                        </Label>
                        <Input
                          id="reject_reason"
                          placeholder="Contoh: Nominal tidak sesuai / bukti tidak terbaca"
                          value={rejectForm.data.reason}
                          onChange={(e) => rejectForm.setData('reason', e.target.value)}
                        />
                        {rejectForm.errors.reason && (
                          <div className="text-xs text-red-400">{rejectForm.errors.reason}</div>
                        )}
                        <Button
                          type="button"
                          variant="outline"
                          disabled={rejectForm.processing || approveForm.processing || !rejectForm.data.reason.trim()}
                          onClick={() =>
                            rejectForm.post(`/admin/orders/${order.order_number}/reject-payment`, {
                              preserveScroll: true,
                            })
                          }
                          className="w-full border-red-500/40 bg-red-500/10 text-red-300 hover:bg-red-500/20 hover:text-white cursor-pointer"
                        >
                          <XCircle className="h-4 w-4 mr-1.5" />
                          {rejectForm.processing ? 'Menolak...' : 'Tolak Bukti Transfer'}
                        </Button>
                      </div>
                    </div>
                  )}
                </CardContent>
              </Card>
            )}

            <Card className="min-w-0 overflow-hidden border-slate-800 bg-slate-900/80">
              <CardContent className="p-6">
                <div className="text-lg font-semibold text-white">Aksi Admin</div>
                <div className="mt-4 space-y-4">
                  <div className="space-y-2">
                    <Label>Status</Label>
                    <select
                      value={form.data.status}
                      onChange={(e) => form.setData('status', e.target.value)}
                      className="h-10 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white cursor-pointer"
                    >
                      {statusOptions.map((s) => (
                        <option key={s} value={s}>
                          {s}
                        </option>
                      ))}
                    </select>
                    {form.errors.status && <div className="text-sm text-red-400">{form.errors.status}</div>}
                  </div>

                  <div className="space-y-2">
                    <Label htmlFor="admin_notes">Catatan (opsional)</Label>
                    <Input
                      id="admin_notes"
                      value={form.data.admin_notes}
                      onChange={(e) => form.setData('admin_notes', e.target.value)}
                      placeholder="contoh: top up sukses / payment belum masuk"
                    />
                    {form.errors.admin_notes && <div className="text-sm text-red-400">{form.errors.admin_notes}</div>}
                  </div>

                  <Button
                    className="w-full bg-blue-600 hover:bg-blue-500"
                    disabled={form.processing}
                    onClick={(e) => {
                      e.preventDefault();
                      form.put(`/admin/orders/${order.order_number}/status`, { preserveScroll: true });
                    }}
                  >
                    <Save className="h-4 w-4 mr-1" />
                    Simpan Status
                  </Button>

                  <div className="grid grid-cols-2 gap-2">
                    <Button
                      variant="outline"
                      className="border-slate-700 text-slate-200 hover:bg-slate-800"
                      disabled={form.processing}
                      onClick={() => form.setData('status', 'processing')}
                    >
                      Accept
                    </Button>
                    <Button
                      variant="outline"
                      className="border-slate-700 text-slate-200 hover:bg-slate-800"
                      disabled={form.processing}
                      onClick={() => form.setData('status', 'completed')}
                    >
                      Selesai
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>
        </div>
      </div>
    </AppLayout>
  );
}

