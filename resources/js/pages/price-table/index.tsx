import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageProps } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Crown, Search, Sparkles, TableProperties } from 'lucide-react';
import { useMemo, useState } from 'react';

interface TierDef {
  name: string;
  discountPercent: number;
  price: number;
}

interface PriceTableRow {
  id: number;
  sku: string | null;
  name: string;
  game_name: string;
  game_slug: string;
  catalog_group?: 'game' | 'voucher';
  in_stock: boolean;
  is_flash_sale_active: boolean;
  prices: {
    regular: number;
    tom: number;
    tomtom: number;
    tomtomtom: number;
  };
}

type PriceTableProps = PageProps<{
  games: { id: number; name: string; slug: string; image_url: string | null; catalog_group?: 'game' | 'voucher' }[];
  selectedGame: string | null;
  membershipConfig: {
    tom: TierDef;
    tomtom: TierDef;
    tomtomtom: TierDef;
  };
  currentTier: string;
  items: PriceTableRow[];
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Math.round(value));
}

export default function PriceTablePage() {
  const { games, selectedGame, membershipConfig, currentTier, items } = usePage<PriceTableProps>().props;
  const [groupFilter, setGroupFilter] = useState<'all' | 'game' | 'voucher'>('all');
  const [gameFilter, setGameFilter] = useState<string>(selectedGame ?? 'all');
  const [search, setSearch] = useState<string>('');

  const visibleServiceOptions = useMemo(() => {
    if (groupFilter === 'all') return games;
    return games.filter((g) => (g.catalog_group ?? 'game') === groupFilter);
  }, [games, groupFilter]);

  const filteredItems = useMemo(() => {
    const q = search.trim().toLowerCase();
    return items.filter((item) => {
      const itemGroup = item.catalog_group ?? 'game';
      if (groupFilter !== 'all' && itemGroup !== groupFilter) return false;
      if (gameFilter !== 'all' && item.game_slug !== gameFilter) return false;
      if (!q) return true;
      return (
        item.name.toLowerCase().includes(q) ||
        item.game_name.toLowerCase().includes(q) ||
        (item.sku ?? '').toLowerCase().includes(q)
      );
    });
  }, [items, groupFilter, gameFilter, search]);

  return (
    <AppLayout breadcrumbs={[{ title: 'Beranda', href: '/' }, { title: 'Daftar Harga & Tier', href: '/price-table' }]}>
      <Head title="Daftar Harga & Perbandingan Tier Membership - TomSkyShop" />

      <div className="mx-auto w-full max-w-7xl min-w-0 overflow-x-clip px-3 sm:px-4 py-6 sm:py-8 space-y-6">
        <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between rounded-2xl border border-amber-500/30 bg-gradient-to-r from-[#1f2333] via-[#232631] to-[#292234] p-4 sm:p-6 min-w-0">
          <div className="min-w-0">
            <div className="inline-flex items-center gap-2 rounded-full bg-amber-500/15 px-3 py-1 text-xs font-semibold text-amber-300">
              <TableProperties className="h-3.5 w-3.5 flex-shrink-0" />
              <span>Perbandingan Harga Semua Tier</span>
            </div>
            <h1 className="mt-2 font-orbitron text-xl sm:text-3xl font-extrabold text-white break-words">
              Daftar Harga Produk &amp; Diskon Member
            </h1>
            <p className="mt-1 text-xs sm:text-sm text-slate-300">
              Bandingkan harga Reguler dengan {membershipConfig.tom.name} (-{membershipConfig.tom.discountPercent}%),{' '}
              {membershipConfig.tomtom.name} (-{membershipConfig.tomtom.discountPercent}%), hingga{' '}
              {membershipConfig.tomtomtom.name} (-{membershipConfig.tomtomtom.discountPercent}%).
            </p>
          </div>
          <Link href="/membership" className="w-full md:w-auto">
            <Button className="w-full md:w-auto bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-400 hover:to-orange-400 text-slate-950 font-extrabold cursor-pointer">
              <Crown className="mr-2 h-4 w-4" />
              Upgrade Membership Sekarang
            </Button>
          </Link>
        </div>

        <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-4 sm:p-5 space-y-4 min-w-0">
            <div className="flex flex-col sm:flex-row gap-3 min-w-0">
              <div className="relative flex-1 min-w-0">
                <Search className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#8a8f9e]" />
                <Input
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Cari nama produk, layanan game/voucher, atau kode SKU..."
                  className="pl-9 bg-[#1a1c23] border-[#2a2d39] text-white"
                />
              </div>
              <select
                value={groupFilter}
                onChange={(e) => {
                  setGroupFilter(e.target.value as 'all' | 'game' | 'voucher');
                  setGameFilter('all');
                }}
                className="h-10 w-full sm:w-auto max-w-full min-w-0 rounded-md border border-[#2a2d39] bg-[#1a1c23] px-3 text-sm text-white cursor-pointer"
              >
                <option value="all">Semua Katalog</option>
                <option value="game">Top Up Game</option>
                <option value="voucher">Voucher &amp; Streaming</option>
              </select>
              <select
                value={gameFilter}
                onChange={(e) => setGameFilter(e.target.value)}
                className="h-10 w-full sm:w-auto max-w-full min-w-0 rounded-md border border-[#2a2d39] bg-[#1a1c23] px-3 text-sm text-white cursor-pointer"
              >
                <option value="all">Semua Layanan ({filteredItems.length} Produk)</option>
                {visibleServiceOptions.map((g) => (
                  <option key={g.id} value={g.slug}>
                    {g.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="overflow-x-auto rounded-xl border border-[#2a2d39]">
              <table className="w-full text-left text-sm">
                <thead className="bg-[#1a1c23] text-xs uppercase text-[#8a8f9e]">
                  <tr>
                    <th className="px-4 py-3.5">Layanan &amp; Produk</th>
                    <th className={`px-4 py-3.5 ${currentTier === 'regular' ? 'bg-slate-800/80 text-white' : ''}`}>
                      Reguler
                    </th>
                    <th className={`px-4 py-3.5 ${currentTier === 'tom' ? 'bg-blue-500/15 text-blue-200' : 'text-blue-300'}`}>
                      {membershipConfig.tom.name} (-{membershipConfig.tom.discountPercent}%)
                    </th>
                    <th className={`px-4 py-3.5 ${currentTier === 'tomtom' ? 'bg-purple-500/15 text-purple-200' : 'text-purple-300'}`}>
                      {membershipConfig.tomtom.name} (-{membershipConfig.tomtom.discountPercent}%)
                    </th>
                    <th className={`px-4 py-3.5 ${currentTier === 'tomtomtom' ? 'bg-amber-500/15 text-amber-200' : 'text-amber-300'}`}>
                      <span className="inline-flex items-center gap-1">
                        <Sparkles className="h-3.5 w-3.5" />
                        {membershipConfig.tomtomtom.name} (-{membershipConfig.tomtomtom.discountPercent}%)
                      </span>
                    </th>
                    <th className="px-4 py-3.5 text-center">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#2a2d39] bg-[#232631]">
                  {filteredItems.length === 0 ? (
                    <tr>
                      <td colSpan={6} className="px-4 py-8 text-center text-slate-400">
                        Produk tidak ditemukan.
                      </td>
                    </tr>
                  ) : (
                    filteredItems.map((row) => (
                      <tr key={row.id} className="hover:bg-[#2a2d39]/60 transition">
                        <td className="px-4 py-3">
                          <div className="flex items-center gap-1.5 text-xs text-[#8a8f9e]">
                            <span>{row.game_name}</span>
                            {row.catalog_group === 'voucher' && (
                              <span className="rounded bg-blue-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-blue-300">
                                Voucher
                              </span>
                            )}
                          </div>
                          <Link href={`/games/${row.game_slug}`} className="font-semibold text-white hover:text-blue-300">
                            {row.name}
                          </Link>
                          {row.sku && <span className="ml-2 font-mono text-[11px] text-slate-500">({row.sku})</span>}
                        </td>
                        <td className={`px-4 py-3 font-medium text-slate-200 ${currentTier === 'regular' ? 'bg-slate-800/40 font-bold text-white' : ''}`}>
                          {formatRupiah(row.prices.regular)}
                        </td>
                        <td className={`px-4 py-3 font-semibold text-blue-300 ${currentTier === 'tom' ? 'bg-blue-500/10 font-extrabold' : ''}`}>
                          {formatRupiah(row.prices.tom)}
                        </td>
                        <td className={`px-4 py-3 font-semibold text-purple-300 ${currentTier === 'tomtom' ? 'bg-purple-500/10 font-extrabold' : ''}`}>
                          {formatRupiah(row.prices.tomtom)}
                        </td>
                        <td className={`px-4 py-3 font-bold text-amber-300 ${currentTier === 'tomtomtom' ? 'bg-amber-500/10 font-extrabold' : ''}`}>
                          {formatRupiah(row.prices.tomtomtom)}
                        </td>
                        <td className="px-4 py-3 text-center">
                          <span
                            className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${
                              row.in_stock ? 'bg-emerald-500/20 text-emerald-300' : 'bg-red-500/20 text-red-300'
                            }`}
                          >
                            {row.in_stock ? 'Aktif' : 'Habis'}
                          </span>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
