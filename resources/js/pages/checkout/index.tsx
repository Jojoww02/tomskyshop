import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageProps } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

interface ProductCheckout {
  id: number;
  name: string;
  price: number;
  base_price: number;
  original_price: number | null;
  is_flash_sale_active: boolean;
  package_type: string | null;
  game_currency_amount: string | null;
  bonus_amount: string | null;
  stock: number;
  in_stock: boolean;
}

interface GameCheckout {
  id: number;
  name: string;
  slug: string;
}

interface PaymentMethodOption {
  id: number;
  name: string;
  code: string;
  type: string;
  account_number: string | null;
  account_name: string | null;
  min_amount: number;
  max_amount: number | null;
}

interface BuyerWalletCheckout {
  id: number;
  balance: number;
  phone?: string | null;
  status: string;
}

interface AppliedPromoCheckout {
  code: string;
  name: string;
  discount_amount: number;
  final_amount: number;
}

interface ManualAccountOption {
  bank: string;
  label?: string;
  account_number: string;
  account_name: string;
}

type CheckoutPageProps = PageProps<{
  product: ProductCheckout;
  game: GameCheckout | null;
  target_user_id: string;
  target_nickname?: string | null;
  account_verified?: boolean;
  quantity: number;
  pricing: {
    unit_price: number;
    regular_unit_price?: number;
    total_amount: number;
    membership_tier?: string;
    membership_tier_name?: string;
    membership_discount_percent?: number;
    membership_unit_savings?: number;
  };
  paymentMethods: PaymentMethodOption[];
  appliedPromo?: AppliedPromoCheckout | null;
  promoError?: string | null;
  manualAccounts?: ManualAccountOption[];
  buyerWallet?: BuyerWalletCheckout | null;
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

export default function CheckoutIndex() {
  const {
    product,
    game,
    target_user_id,
    target_nickname,
    account_verified,
    quantity,
    pricing,
    paymentMethods,
    appliedPromo,
    promoError,
    manualAccounts = [],
    buyerWallet,
  } = usePage<CheckoutPageProps>().props;

  const walletBalance = Number(buyerWallet?.balance ?? 0);
  const initialPayableTotal = appliedPromo ? appliedPromo.final_amount : pricing.total_amount;
  const defaultMethod =
    paymentMethods.find((m) => m.code === 'wallet' && walletBalance >= initialPayableTotal)?.code ??
    paymentMethods.find((m) => m.code !== 'wallet')?.code ??
    paymentMethods[0]?.code ??
    '';

  const form = useForm({
    product_id: product.id,
    target_user_id,
    quantity,
    payment_method: defaultMethod,
    discount_code: appliedPromo?.code ?? '',
    buyer_phone: buyerWallet?.phone ?? '',
    manual_bank: manualAccounts[0]?.bank ?? 'BCA',
    sender_name: '',
    payment_proof_url: '',
  });

  const subtotalBeforeCoupon = Math.round(pricing.unit_price) * form.data.quantity;
  const couponDiscount = appliedPromo ? Math.min(subtotalBeforeCoupon, appliedPromo.discount_amount) : 0;
  const estimatedTotal = Math.max(0, subtotalBeforeCoupon - couponDiscount);
  const walletInsufficient = form.data.payment_method === 'wallet' && walletBalance < estimatedTotal;
  const selectedManualAccount =
    manualAccounts.find((a) => a.bank === form.data.manual_bank) ?? manualAccounts[0] ?? null;

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'Game', href: game ? `/games/${game.slug}` : '/' },
        { title: 'Checkout', href: '/checkout' },
      ]}
    >
      <Head title="Checkout - TomSkyShop" />

      <div className="mx-auto w-full max-w-5xl px-4 py-10">
        <div className="mb-6 flex items-center justify-between">
          <div>
            <h1 className="font-orbitron text-3xl font-bold text-white">Checkout</h1>
            <p className="mt-1 text-slate-400">Pilih metode pembayaran, lalu buat order.</p>
          </div>
          {game && (
            <Link href={`/games/${game.slug}`}>
              <Button variant="outline" className="border-slate-700 text-slate-200 hover:bg-slate-800">
                Kembali
              </Button>
            </Link>
          )}
        </div>

        {!product.in_stock && (
          <div className="mb-6 rounded-xl border border-red-500/40 bg-red-500/10 p-4 text-sm text-red-200">
            Stock tidak mencukupi untuk quantity yang dipilih.
          </div>
        )}

        <div className="grid gap-6 lg:grid-cols-5">
          <div className="lg:col-span-3">
            <Card className="border-[#2a2d39] bg-[#232631]/80">
              <CardContent className="p-6">
                <div className="space-y-6">
                  <div className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4">
                    <div className="text-sm text-[#8a8f9e]">Paket</div>
                    <div className="mt-1 text-lg font-semibold text-white">{product.name}</div>
                    <div className="mt-2 flex flex-wrap items-center gap-2 text-sm text-[#8a8f9e]">
                      {product.game_currency_amount && product.package_type && (
                        <span className="rounded-full bg-[#2a2d39] px-3 py-1">
                          {product.game_currency_amount} {product.package_type}
                        </span>
                      )}
                      {product.bonus_amount && (
                        <span className="rounded-full bg-[#3b82f6]/20 px-3 py-1 text-cyan-200">+{product.bonus_amount} bonus</span>
                      )}
                      {product.is_flash_sale_active && (
                        <span className="rounded-full bg-gradient-to-r from-[#1e40af]/20 to-[#3b82f6]/20 px-3 py-1 text-blue-200">Flash Sale</span>
                      )}
                    </div>
                  </div>

                  <div className="grid gap-4 md:grid-cols-2">
                    <div className="space-y-2">
                      <Label htmlFor="target_user_id" className="text-white">User ID / Target</Label>
                      <Input
                        id="target_user_id"
                        value={form.data.target_user_id}
                        readOnly={Boolean(account_verified)}
                        onChange={(e) => {
                          if (!account_verified) {
                            form.setData('target_user_id', e.target.value);
                          }
                        }}
                        className="bg-[#1a1c23] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                      />
                      {target_nickname && (
                        <div className="text-xs text-emerald-400 font-medium">
                          ✓ Nickname: <span className="text-white font-semibold">{target_nickname}</span>
                        </div>
                      )}
                      {form.errors.target_user_id && <div className="text-sm text-red-400">{form.errors.target_user_id}</div>}
                    </div>

                    <div className="space-y-2">
                      <Label htmlFor="quantity" className="text-white">Quantity</Label>
                      <Input
                        id="quantity"
                        type="number"
                        min={1}
                        max={10}
                        value={form.data.quantity}
                        onChange={(e) => form.setData('quantity', Number(e.target.value))}
                        className="bg-[#1a1c23] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                      />
                      {form.errors.quantity && <div className="text-sm text-red-400">{form.errors.quantity}</div>}
                    </div>
                  </div>

                  <div className="space-y-2">
                    <Label htmlFor="buyer_phone" className="text-white">Nomor WhatsApp (Notifikasi Status Order)</Label>
                    <Input
                      id="buyer_phone"
                      placeholder="Contoh: 081234567890"
                      value={form.data.buyer_phone}
                      onChange={(e) => form.setData('buyer_phone', e.target.value)}
                      className="bg-[#1a1c23] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                    />
                    <div className="text-xs text-[#8a8f9e]">
                      Invoice, konfirmasi pembayaran, dan status pengiriman diamond akan dikirim otomatis ke WhatsApp ini.
                    </div>
                    {form.errors.buyer_phone && <div className="text-sm text-red-400">{form.errors.buyer_phone}</div>}
                  </div>

                  <div className="space-y-3">
                    <div className="flex items-center justify-between">
                      <Label className="text-white">Metode Pembayaran</Label>
                      <Link href="/wallet" className="text-xs font-medium text-emerald-400 hover:text-emerald-300">
                        + Isi Saldo / Klaim Gift Card
                      </Link>
                    </div>
                    <div className="grid gap-3">
                      {paymentMethods.map((m) => (
                        <button
                          type="button"
                          key={m.code}
                          onClick={() => form.setData('payment_method', m.code)}
                          className={`flex items-center justify-between rounded-xl border px-4 py-3 text-left transition ${
                            form.data.payment_method === m.code
                              ? 'border-blue-500 bg-gradient-to-r from-[#1e40af]/10 to-[#3b82f6]/10'
                              : 'border-[#2a2d39] bg-[#1a1c23] hover:border-[#3b82f6]'
                          }`}
                        >
                          <div>
                            <div className="flex items-center gap-2 font-medium text-white">
                              <span>{m.name}</span>
                              {m.code === 'wallet' && (
                                <span
                                  className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                    walletBalance >= estimatedTotal
                                      ? 'bg-emerald-500/20 text-emerald-300'
                                      : 'bg-amber-500/20 text-amber-300'
                                  }`}
                                >
                                  Saldo: {formatRupiah(walletBalance)}
                                </span>
                              )}
                            </div>
                            <div className="mt-1 text-xs text-[#8a8f9e]">
                              {m.code === 'wallet' ? (
                                walletBalance >= estimatedTotal
                                  ? 'Potong saldo instan & langsung proses ke akun game tanpa menunggu'
                                  : 'Saldo belum mencukupi untuk nominal ini — silakan isi saldo atau gunakan QRIS / Transfer Manual'
                              ) : m.code === 'qris' ? (
                                'Mendukung ShopeePay, GoPay, DANA, OVO, & semua Mobile Banking (Verifikasi Otomatis)'
                              ) : m.code === 'manual_transfer' ? (
                                'Transfer BCA / BRI / Mandiri / BNI / OVO / DANA / GoPay a.n. Muhammad Pratomo + Verifikasi Bukti Transfer Admin'
                              ) : (
                                <>
                                  {m.type.toUpperCase()}
                                  {m.account_number && <span className="ml-2">• {m.account_number}</span>}
                                </>
                              )}
                            </div>
                          </div>
                          <div className={`h-4 w-4 rounded-full border ${form.data.payment_method === m.code ? 'border-blue-400 bg-[#3b82f6]' : 'border-[#8a8f9e]'}`} />
                        </button>
                      ))}
                    </div>
                    {walletInsufficient && (
                      <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-xs text-amber-200">
                        Saldo Wallet Anda ({formatRupiah(walletBalance)}) kurang dari total belanja ({formatRupiah(estimatedTotal)}).{' '}
                        <Link href="/wallet" className="font-semibold underline text-white">
                          Isi saldo di sini
                        </Link>{' '}
                        atau pilih metode QRIS / Transfer Manual.
                      </div>
                    )}
                    {form.errors.payment_method && <div className="text-sm text-red-400">{form.errors.payment_method}</div>}
                  </div>

                  {/* Pilihan Rekening Tujuan Transfer Manual (Flow Sama Seperti Isi Saldo Manual) */}
                  {form.data.payment_method === 'manual_transfer' && manualAccounts.length > 0 && (
                    <div className="space-y-4 rounded-2xl border border-blue-500/30 bg-[#1a1c23] p-5">
                      <div>
                        <Label className="text-white font-semibold">Pilih Bank / E-Wallet Tujuan Transfer</Label>
                        <p className="text-xs text-[#8a8f9e] mt-1">
                          Transfer sesuai nominal unik yang muncul di halaman invoice, lalu unggah bukti transfer untuk di-approve Admin.
                        </p>
                      </div>

                      <div className="grid gap-2.5 sm:grid-cols-2">
                        {manualAccounts.map((acc) => {
                          const active = form.data.manual_bank === acc.bank;
                          return (
                            <button
                              key={acc.bank}
                              type="button"
                              onClick={() => form.setData('manual_bank', acc.bank)}
                              className={`rounded-xl border p-3.5 text-left transition cursor-pointer ${
                                active
                                  ? 'border-blue-500 bg-blue-600/15 shadow-md shadow-blue-500/10'
                                  : 'border-[#2a2d39] bg-[#232631] hover:border-blue-500/50'
                              }`}
                            >
                              <div className="text-sm font-bold text-white">{acc.label ?? acc.bank}</div>
                              <div className="mt-1 font-mono text-xs text-blue-300">{acc.account_number}</div>
                              <div className="mt-0.5 text-[11px] text-slate-400">a.n. {acc.account_name}</div>
                            </button>
                          );
                        })}
                      </div>

                      {selectedManualAccount && (
                        <div className="rounded-xl border border-blue-500/30 bg-blue-500/10 px-4 py-3 text-xs text-blue-100 space-y-1">
                          <div>
                            Rekening Tujuan <strong>{selectedManualAccount.label ?? selectedManualAccount.bank}</strong>:{' '}
                            <strong className="font-mono text-white">{selectedManualAccount.account_number}</strong> a.n.{' '}
                            <strong>{selectedManualAccount.account_name}</strong>
                          </div>
                          <div className="text-[11px] text-blue-200/80">
                            Jika memakai M-Banking harap sertakan keterangan: <strong>Pembelian Skin/diamond ({product.name})</strong>
                          </div>
                        </div>
                      )}

                      <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                          <Label htmlFor="sender_name" className="text-xs text-slate-200">
                            Nama Pengirim Rekening (Opsional)
                          </Label>
                          <Input
                            id="sender_name"
                            placeholder="Nama pemilik rekening pengirim"
                            value={form.data.sender_name}
                            onChange={(e) => form.setData('sender_name', e.target.value)}
                            className="bg-[#232631] border-[#3a3d49] text-white placeholder:text-[#8a8f9e]"
                          />
                        </div>
                        <div className="space-y-1.5">
                          <Label htmlFor="payment_proof_url" className="text-xs text-slate-200">
                            Link Bukti / No. Ref (Bisa diisi setelah Buat Order)
                          </Label>
                          <Input
                            id="payment_proof_url"
                            placeholder="https://... atau unggah foto di halaman invoice"
                            value={form.data.payment_proof_url}
                            onChange={(e) => form.setData('payment_proof_url', e.target.value)}
                            className="bg-[#232631] border-[#3a3d49] text-white placeholder:text-[#8a8f9e]"
                          />
                        </div>
                      </div>
                    </div>
                  )}

                  {form.errors.discount_code && (
                    <div className="rounded-lg border border-red-500/40 bg-red-500/10 p-3 text-xs text-red-200">
                      {form.errors.discount_code}
                    </div>
                  )}

                  <div className="flex items-center justify-end">
                    <Button
                      disabled={form.processing || !product.in_stock || !form.data.payment_method || walletInsufficient}
                      className="bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-[#3b82f6] hover:to-[#60a5fa] text-white cursor-pointer"
                      onClick={(e) => {
                        e.preventDefault();
                        form.post('/orders');
                      }}
                    >
                      {form.processing
                        ? 'Memproses...'
                        : form.data.payment_method === 'wallet'
                          ? 'Bayar Sekarang dengan Saldo Wallet'
                          : form.data.payment_method === 'manual_transfer'
                            ? 'Buat Order & Lihat Instruksi Transfer'
                            : 'Buat Order'}
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>

          <div className="lg:col-span-2">
            <Card className="border-[#2a2d39] bg-[#232631]/80">
              <CardContent className="p-6">
                <div className="text-lg font-semibold text-white">Ringkasan</div>
                <div className="mt-4 space-y-3 text-sm">
                  {pricing.membership_unit_savings && pricing.membership_unit_savings > 0 ? (
                    <>
                      <div className="flex items-center justify-between text-[#8a8f9e]">
                        <span>Harga Reguler</span>
                        <span className="line-through">{formatRupiah((pricing.regular_unit_price ?? pricing.unit_price) * form.data.quantity)}</span>
                      </div>
                      <div className="flex items-center justify-between text-amber-300">
                        <span>Diskon {pricing.membership_tier_name} (-{pricing.membership_discount_percent}%)</span>
                        <span>-{formatRupiah(pricing.membership_unit_savings * form.data.quantity)}</span>
                      </div>
                    </>
                  ) : null}
                  <div className="flex items-center justify-between text-[#8a8f9e]">
                    <span>Harga Satuan</span>
                    <span className="text-white">{formatRupiah(pricing.unit_price)}</span>
                  </div>
                  <div className="flex items-center justify-between text-[#8a8f9e]">
                    <span>Quantity</span>
                    <span className="text-white">{form.data.quantity}</span>
                  </div>
                  {appliedPromo && (
                    <div className="flex items-center justify-between text-emerald-400">
                      <span>Kupon ({appliedPromo.code})</span>
                      <span>-{formatRupiah(couponDiscount)}</span>
                    </div>
                  )}
                  <div className="flex items-center justify-between border-t border-[#2a2d39] pt-3 text-[#8a8f9e]">
                    <span>Total Bayar</span>
                    <span className="text-white font-bold text-base">{formatRupiah(estimatedTotal)}</span>
                  </div>
                  {appliedPromo && (
                    <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs text-emerald-200">
                      ✓ Kupon <strong>{appliedPromo.code}</strong> ({appliedPromo.name}) aktif dan sudah tervalidasi.
                    </div>
                  )}
                  {promoError && (
                    <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
                      {promoError}
                    </div>
                  )}
                  {(!pricing.membership_tier || pricing.membership_tier === 'regular') && (
                    <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
                      Ingin harga otomatis lebih hemat hingga 3% di semua game?{' '}
                      <Link href="/membership" className="font-bold text-white underline">
                        Upgrade Membership
                      </Link>
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>
          </div>
        </div>
      </div>
    </AppLayout>
  );
}

