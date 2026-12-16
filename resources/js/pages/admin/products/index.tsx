import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { PageProps } from '@/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useState } from 'react';
import { Plus, Edit, Trash2, Gamepad2, Filter, RefreshCw } from 'lucide-react';

interface PaginationLink {
  url: string | null;
  label: string;
  active: boolean;
}

interface Paginated<T> {
  data: T[];
  links: PaginationLink[];
  current_page: number;
  last_page: number;
  total: number;
}

interface GameOption {
  id: number;
  name: string;
}

interface ProductRow {
  id: number;
  type: 'game_topup' | 'voucher_streaming';
  game_id: number | null;
  name: string;
  slug: string;
  buyer_sku_code?: string | null;
  digiflazz_base_price?: number | null;
  price: number;
  original_price: number | null;
  flash_sale_price: number | null;
  is_flash_sale: boolean;
  is_flash_sale_active: boolean;
  flash_sale_ends_at: string | null;
  effective_price: number;
  package_type: string | null;
  game_currency_amount: string | null;
  bonus_amount: string | null;
  voucher_category?: string | null;
  validity_period?: string | null;
  is_featured: boolean;
  is_active: boolean;
  stock: number;
  game: { id: number; name: string } | null;
}

interface SyncResult {
  ok: boolean;
  message: string;
  services_active?: number | null;
  services_deactivated?: number | null;
  created: number;
  updated: number;
  deactivated: number;
  check_sku_code?: string | null;
  check_skus?: Record<string, string> | null;
}

type AdminProductsIndexProps = PageProps<{
  products: Paginated<ProductRow>;
  games: GameOption[];
  filters: { game_id: number | null; source?: string | null; status?: string | null };
  syncResult?: SyncResult | null;
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

export default function AdminProductsIndex() {
  const { products, games, filters, syncResult } = usePage<AdminProductsIndexProps>().props;
  const [marginPercent, setMarginPercent] = useState('10');
  const [overwritePrices, setOverwritePrices] = useState(false);
  const [syncScope, setSyncScope] = useState<'all' | 'mobile-legends'>('all');
  const [syncing, setSyncing] = useState(false);

  const applyFilters = (next: Partial<typeof filters>) => {
    const merged = {
      game_id: next.game_id !== undefined ? next.game_id : filters.game_id,
      source: next.source !== undefined ? next.source : filters.source,
      status: next.status !== undefined ? next.status : filters.status,
    };
    router.get(
      '/admin/products',
      {
        game_id: merged.game_id ?? undefined,
        source: merged.source ?? undefined,
        status: merged.status ?? undefined,
      },
      { preserveState: true, preserveScroll: true },
    );
  };

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'Admin', href: '/admin' },
        { title: 'Produk', href: '/admin/products' },
      ]}
    >
      <Head title="Admin - Produk" />

      <div className="mx-auto w-full max-w-7xl min-w-0 overflow-x-clip px-4 py-8">
        <div className="mb-6 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
          <div>
            <h1 className="font-orbitron text-3xl font-bold text-white">Produk</h1>
            <p className="mt-1 text-slate-400">Update stock, harga, denom, flash sale, dan status produk.</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Link href="/admin">
              <Button variant="outline" className="border-slate-700 text-slate-200 hover:bg-slate-800">
                Dashboard
              </Button>
            </Link>
            <Link href="/admin/products/create">
              <Button className="bg-blue-600 hover:bg-blue-500">
                <Plus className="h-4 w-4" />
                Tambah Produk
              </Button>
            </Link>
          </div>
        </div>

        <Card className="mb-6 min-w-0 overflow-hidden border-slate-800 bg-slate-900/80">
          <CardContent className="p-5">
            <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
              <div>
                <div className="text-base font-semibold text-white">
                  Sinkronisasi Katalog Digiflazz (Semua Game &amp; Voucher)
                </div>
                <p className="text-xs text-slate-400 mt-0.5">
                  Tarik seluruh layanan Game Top Up, Voucher, &amp; TV/Streaming beserta harga modal dan SKU Cek ID terbaru dari akun Digiflazz Buyer Anda.
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-3">
                <select
                  value={syncScope}
                  onChange={(e) => setSyncScope(e.target.value as 'all' | 'mobile-legends')}
                  className="h-9 max-w-full min-w-0 rounded-lg border border-slate-700 bg-slate-950 px-2.5 text-xs text-white cursor-pointer"
                >
                  <option value="all">Semua Layanan Game &amp; Voucher</option>
                  <option value="mobile-legends">Hanya Mobile Legends</option>
                </select>
                <div className="flex items-center gap-2">
                  <label className="text-xs text-slate-300">Margin (%)</label>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    value={marginPercent}
                    onChange={(e) => setMarginPercent(e.target.value)}
                    className="h-9 w-20 rounded-lg border border-slate-700 bg-slate-950 px-2.5 text-sm text-white"
                  />
                </div>
                <label className="flex items-center gap-2 text-xs text-slate-300 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={overwritePrices}
                    onChange={(e) => setOverwritePrices(e.target.checked)}
                    className="rounded border-slate-700 bg-slate-950"
                  />
                  Timpa harga jual lama
                </label>
                <Button
                  type="button"
                  disabled={syncing}
                  onClick={() => {
                    setSyncing(true);
                    router.post(
                      '/admin/products/sync-digiflazz',
                      {
                        scope: syncScope,
                        margin_percent: Number(marginPercent || 0),
                        overwrite_prices: overwritePrices,
                      },
                      {
                        preserveScroll: true,
                        onFinish: () => setSyncing(false),
                      },
                    );
                  }}
                  className="bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer"
                >
                  <RefreshCw className={`h-4 w-4 mr-1.5 ${syncing ? 'animate-spin' : ''}`} />
                  {syncing ? 'Menyinkronkan...' : 'Sync Katalog Digiflazz'}
                </Button>
              </div>
            </div>

            {syncResult && (
              <div
                className={`mt-4 rounded-xl border p-3 text-xs ${
                  syncResult.ok
                    ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-200'
                    : 'border-red-500/40 bg-red-500/10 text-red-200'
                }`}
              >
                <div className="font-semibold">{syncResult.message}</div>
                {syncResult.ok && (
                  <div className="mt-1 text-slate-300">
                    {typeof syncResult.services_active === 'number' && (
                      <>
                        Layanan Aktif: <strong>{syncResult.services_active}</strong> •{' '}
                      </>
                    )}
                    Baru: <strong>{syncResult.created}</strong> • Diperbarui: <strong>{syncResult.updated}</strong> • Dinonaktifkan:{' '}
                    <strong>{syncResult.deactivated}</strong>
                    {syncResult.check_skus && Object.keys(syncResult.check_skus).length > 0 ? (
                      <>
                        {' '}
                        • SKU Cek ID:{' '}
                        <code className="text-emerald-300">
                          {Object.entries(syncResult.check_skus)
                            .map(([slug, sku]) => `${slug}:${sku}`)
                            .join(', ')}
                        </code>
                      </>
                    ) : syncResult.check_sku_code ? (
                      <>
                        {' '}
                        • SKU Cek ID: <code className="text-emerald-300">{syncResult.check_sku_code}</code>
                      </>
                    ) : null}
                  </div>
                )}
              </div>
            )}
          </CardContent>
        </Card>

        <Card className="min-w-0 overflow-hidden border-slate-800 bg-slate-900/80">
          <CardContent className="p-6">
            <div className="mb-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
              <div className="flex flex-wrap items-center gap-3">
                <Filter className="h-4 w-4 text-slate-400" />
                <label className="text-sm text-slate-300">Game</label>
                <select
                  value={filters.game_id ?? ''}
                  onChange={(e) => applyFilters({ game_id: e.target.value ? Number(e.target.value) : null })}
                  className="h-10 rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white cursor-pointer"
                >
                  <option value="">Semua</option>
                  {games.map((g) => (
                    <option key={g.id} value={g.id}>
                      {g.name}
                    </option>
                  ))}
                </select>

                <select
                  value={filters.source ?? ''}
                  onChange={(e) => applyFilters({ source: e.target.value || null })}
                  className="h-10 rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white cursor-pointer"
                >
                  <option value="">Semua Sumber</option>
                  <option value="digiflazz">Katalog Digiflazz (SKU)</option>
                </select>

                <select
                  value={filters.status ?? ''}
                  onChange={(e) => applyFilters({ status: e.target.value || null })}
                  className="h-10 rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white cursor-pointer"
                >
                  <option value="">Semua Status</option>
                  <option value="active">Hanya Aktif</option>
                </select>
              </div>
              <div className="text-sm text-slate-400">Total: {products.total}</div>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full min-w-[980px] border-collapse text-left text-sm">
                <thead>
                  <tr className="border-b border-slate-800 text-slate-300">
                    <th className="py-3 pr-4">Game</th>
                    <th className="py-3 pr-4">Produk &amp; SKU</th>
                    <th className="py-3 pr-4">Denom</th>
                    <th className="py-3 pr-4">Modal Digiflazz</th>
                    <th className="py-3 pr-4">Harga Jual</th>
                    <th className="py-3 pr-4">Flash Sale</th>
                    <th className="py-3 pr-4">Stock</th>
                    <th className="py-3 pr-4">Status</th>
                    <th className="py-3 pr-4 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  {products.data.map((p) => {
                    const baseModal = p.digiflazz_base_price ?? null;
                    const profit = baseModal !== null ? p.effective_price - baseModal : null;

                    return (
                    <tr key={p.id} className="border-b border-slate-900/60 text-slate-200">
                      <td className="py-3 pr-4">
                        <div className="flex items-center gap-2">
                          <Gamepad2 className="h-4 w-4 text-blue-400" />
                          {p.game?.name ?? '-'}
                        </div>
                      </td>
                      <td className="py-3 pr-4">
                        <div className="font-medium text-white">{p.name}</div>
                        <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                          {p.buyer_sku_code ? (
                            <span className="rounded bg-cyan-500/15 px-1.5 py-0.5 font-mono text-cyan-300">
                              SKU: {p.buyer_sku_code}
                            </span>
                          ) : (
                            <span className="rounded bg-slate-800 px-1.5 py-0.5 text-slate-400">Non-Digiflazz</span>
                          )}
                        </div>
                      </td>
                      <td className="py-3 pr-4">
                        <div className="flex items-center gap-1.5 text-white">
                          <span>{p.game_currency_amount ?? '-'}</span>
                          {p.package_type && (
                            <span
                              className={`rounded px-1.5 py-0.5 text-[11px] font-medium ${
                                p.package_type.toLowerCase().includes('pass') || p.package_type.toLowerCase().includes('bundle')
                                  ? 'bg-amber-500/15 text-amber-300'
                                  : 'bg-slate-800 text-slate-300'
                              }`}
                            >
                              {p.package_type}
                            </span>
                          )}
                        </div>
                        {p.bonus_amount && p.bonus_amount !== '0' && <div className="text-xs text-cyan-400">+{p.bonus_amount} bonus</div>}
                      </td>
                      <td className="py-3 pr-4">
                        {baseModal !== null ? (
                          <div className="font-mono text-slate-200">{formatRupiah(baseModal)}</div>
                        ) : (
                          <span className="text-slate-500">-</span>
                        )}
                      </td>
                      <td className="py-3 pr-4">
                        <div className="font-semibold text-white">{formatRupiah(p.effective_price)}</div>
                        {profit !== null && (
                          <div className={`text-xs ${profit >= 0 ? 'text-emerald-400' : 'text-red-400'}`}>
                            {profit >= 0 ? `+${formatRupiah(profit)}` : formatRupiah(profit)}
                          </div>
                        )}
                        {p.original_price && (
                          <div className="text-xs text-slate-500 line-through">{formatRupiah(p.original_price)}</div>
                        )}
                      </td>
                      <td className="py-3 pr-4">
                        {p.is_flash_sale ? (
                          <div className="space-y-1">
                            <div className={`inline-flex rounded-full px-2 py-0.5 text-xs ${p.is_flash_sale_active ? 'bg-pink-600/20 text-pink-300' : 'bg-slate-800 text-slate-300'}`}>
                              {p.is_flash_sale_active ? 'Aktif' : 'Nonaktif'}
                            </div>
                            {p.flash_sale_price !== null && (
                              <div className="text-xs text-slate-400">{formatRupiah(p.flash_sale_price)}</div>
                            )}
                          </div>
                        ) : (
                          <span className="text-slate-500">-</span>
                        )}
                      </td>
                      <td className="py-3 pr-4">
                        {p.stock === -1 ? (
                          <span className="text-emerald-400">∞</span>
                        ) : (
                          <span className={p.stock > 0 ? 'text-emerald-400' : 'text-red-400'}>{p.stock}</span>
                        )}
                      </td>
                      <td className="py-3 pr-4">
                    <div className="flex flex-wrap gap-1">
                      <span className={`rounded-full px-2 py-0.5 text-xs ${p.is_active ? 'bg-emerald-600/20 text-emerald-300' : 'bg-slate-800 text-slate-300'}`}>
                        {p.is_active ? 'Aktif' : 'Nonaktif'}
                      </span>
                      {p.is_featured && <span className="rounded-full bg-blue-600/20 px-2 py-0.5 text-xs text-blue-300">Unggulan</span>}
                      <span className={`rounded-full px-2 py-0.5 text-xs ${p.type === 'game_topup' ? 'bg-purple-600/20 text-purple-300' : 'bg-orange-600/20 text-orange-300'}`}>
                        {p.type === 'game_topup' ? 'Game Top Up' : 'Voucher'}
                      </span>
                    </div>
                  </td>
                      <td className="py-3 pr-4 text-right">
                        <div className="inline-flex gap-2">
                          <Link href={`/admin/products/${p.id}/edit`}>
                            <Button size="sm" variant="outline" className="border-slate-700 text-slate-200 hover:bg-slate-800">
                              <Edit className="h-3 w-3 mr-1" />
                              Edit
                            </Button>
                          </Link>
                          <Button
                            size="sm"
                            variant="destructive"
                            onClick={() => {
                              const ok = window.confirm(`Hapus produk "${p.name}"?`);
                              if (!ok) return;
                              router.delete(`/admin/products/${p.id}`, { preserveScroll: true });
                            }}
                          >
                            <Trash2 className="h-3 w-3 mr-1" />
                            Hapus
                          </Button>
                        </div>
                      </td>
                    </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>

            {products.links.length > 0 && (
              <div className="mt-6 flex flex-wrap gap-2">
                {products.links.map((l) => (
                  <Button
                    key={l.label}
                    variant="outline"
                    className={`border-slate-800 ${l.active ? 'bg-slate-800 text-white' : 'bg-transparent text-slate-300 hover:bg-slate-800'}`}
                    disabled={!l.url}
                    onClick={() => {
                      if (!l.url) return;
                      router.visit(l.url, { preserveScroll: true });
                    }}
                  >
                    <span dangerouslySetInnerHTML={{ __html: l.label }} />
                  </Button>
                ))}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}

