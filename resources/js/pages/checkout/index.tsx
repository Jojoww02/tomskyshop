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
  buyerWallet?: BuyerWalletCheckout | null;
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

export default function CheckoutIndex() {
  const { product, game, target_user_id, target_nickname, account_verified, quantity, pricing, paymentMethods, buyerWallet } =
    usePage<CheckoutPageProps>().props;

  const walletBalance = Number(buyerWallet?.balance ?? 0);
  const defaultMethod =
    paymentMethods.find((m) => m.code === 'wallet' && walletBalance >= pricing.total_amount)?.code ??
    paymentMethods.find((m) => m.code !== 'wallet')?.code ??
    paymentMethods[0]?.code ??
    '';

  const form = useForm({
    product_id: product.id,
    target_user_id,
    quantity,
    payment_method: defaultMethod,
    discount_code: '',
    buyer_phone: buyerWallet?.phone ?? '',
  });

  const estimatedTotal = Math.round(pricing.unit_price) * form.data.quantity;
  const walletInsufficient = form.data.payment_method === 'wallet' && walletBalance < estimatedTotal;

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
                                  : 'Saldo belum mencukupi untuk nominal ini — silakan isi saldo atau gunakan QRIS'
                              ) : m.code === 'qris' ? (
                                'Mendukung ShopeePay, GoPay, DANA, OVO, & semua Mobile Banking (Verifikasi Otomatis)'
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
                    {walletInsufficient && !form.data.discount_code && (
                      <div className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-xs text-amber-200">
                        Saldo Wallet Anda ({formatRupiah(walletBalance)}) kurang dari total belanja ({formatRupiah(estimatedTotal)}).{' '}
                        <Link href="/wallet" className="font-semibold underline text-white">
                          Isi saldo di sini
                        </Link>{' '}
                        atau pilih metode QRIS.
                      </div>
                    )}
                    {form.errors.payment_method && <div className="text-sm text-red-400">{form.errors.payment_method}</div>}
                  </div>

                  <div className="space-y-2">
                    <Label htmlFor="discount_code" className="text-white">Kode Kupon / Promo (opsional)</Label>
                    <Input
                      id="discount_code"
                      placeholder="Masukkan kode kupon resmi (contoh: HEMAT5)"
                      value={form.data.discount_code}
                      onChange={(e) => form.setData('discount_code', e.target.value.toUpperCase())}
                      className="bg-[#1a1c23] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                    />
                    {form.errors.discount_code && <div className="text-sm text-red-400">{form.errors.discount_code}</div>}
                  </div>

                  <div className="flex items-center justify-end">
                    <Button
                      disabled={form.processing || !product.in_stock || !form.data.payment_method || (walletInsufficient && !form.data.discount_code)}
                      className="bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-[#3b82f6] hover:to-[#60a5fa] text-white"
                      onClick={(e) => {
                        e.preventDefault();
                        form.post('/orders');
                      }}
                    >
                      {form.processing
                        ? 'Memproses...'
                        : form.data.payment_method === 'wallet'
                          ? 'Bayar Sekarang dengan Saldo Wallet'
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
                  <div className="flex items-center justify-between border-t border-[#2a2d39] pt-3 text-[#8a8f9e]">
                    <span>Total</span>
                    <span className="text-white font-bold">{formatRupiah(pricing.unit_price * form.data.quantity)}</span>
                  </div>
                  {(!pricing.membership_tier || pricing.membership_tier === 'regular') && (
                    <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
                      Ingin harga otomatis lebih hemat hingga 3% di semua game?{' '}
                      <Link href="/membership" className="font-bold text-white underline">
                        Upgrade Membership
                      </Link>
                    </div>
                  )}
                  <div className="text-xs text-[#8a8f9e]">
                    Diskon kupon tambahan (bila ada) akan dihitung saat order dibuat.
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

