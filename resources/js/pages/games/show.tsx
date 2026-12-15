import { Head, usePage, Link, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import axios from 'axios';
import { useEffect, useRef, useState } from 'react';
import { AlertCircle, ArrowLeft, CheckCircle2, Crown, Gem, Layers, Loader2, Search, ShoppingCart, Tag, X } from 'lucide-react';

// Import banner images
import MobileLegendBanner from '../../../assets/mobile_legend.webp';
import FreeFireBanner from '../../../assets/free_fire.webp';
import PubgMobileBanner from '../../../assets/pubg_image.webp';
import GenshinImpactBanner from '../../../assets/genshin_impact.webp';
import ValorantBanner from '../../../assets/valorant.webp';
import HonorOfKingsBanner from '../../../assets/honor_of_kings.webp';
import CallOfDutyBanner from '../../../assets/call_of_duty_mobile.webp';
import LolBanner from '../../../assets/lol_image.webp';

// Map game slugs to banner images
const bannerMap: Record<string, string> = {
  'mobile-legends': MobileLegendBanner,
  'free-fire': FreeFireBanner,
  'pubg-mobile': PubgMobileBanner,
  'genshin-impact': GenshinImpactBanner,
  'valorant': ValorantBanner,
  'honor-of-kings': HonorOfKingsBanner,
  'call-of-duty': CallOfDutyBanner,
  'cod-mobile': CallOfDutyBanner,
  'league-of-legends': LolBanner,
  'lol-wild-rift': LolBanner,
};

interface Product {
  id: number;
  name: string;
  slug: string;
  description: string;
  price: number;
  base_price: number;
  original_price: number | null;
  flash_sale_price: number | null;
  is_flash_sale: boolean;
  is_flash_sale_active: boolean;
  flash_sale_ends_at: string | null;
  image_url: string | null;
  package_type: string;
  is_pass?: boolean;
  game_currency_amount: string;
  bonus_amount: string;
  is_featured: boolean;
  discount_percentage: number | null;
  stock: number;
  in_stock: boolean;
  regular_price?: number;
  membership_tier?: string;
  membership_tier_name?: string;
  membership_discount_percent?: number;
  membership_savings?: number;
}

const PASS_TYPE_KEYWORDS = [
  'pass',
  'diamond_pass',
  'weekly_pass',
  'monthly_pass',
  'bundle',
  'membership',
  'member',
  'subscription',
  'welkin',
  'starlight',
  'card',
  'royale_pass',
  'battle_pass',
  'booyah_pass',
  'wild_pass',
];

const PASS_NAME_REGEX =
  /\b(pass|bundle|membership|member|starlight|twilight|welkin|gnostic|booyah|weekly\s*card|monthly\s*card|weekly\s*elite|monthly\s*epic|weekly\s*deal|subscription|langganan|mingguan|bulanan)\b/i;

function isPassProduct(product: Product): boolean {
  if (typeof product.is_pass === 'boolean') {
    return product.is_pass;
  }

  const rawType = (product.package_type ?? '').toLowerCase().trim();
  if (
    rawType !== '' &&
    (PASS_TYPE_KEYWORDS.includes(rawType) ||
      rawType.includes('pass') ||
      rawType.includes('bundle') ||
      rawType.includes('member'))
  ) {
    return true;
  }

  return PASS_NAME_REGEX.test(product.name ?? '');
}

function formatPackageUnit(packageType: string | null | undefined): string {
  const raw = (packageType ?? '').toLowerCase().trim();
  const unitMap: Record<string, string> = {
    diamonds: 'Diamonds',
    diamond: 'Diamond',
    pass: 'Pass',
    bundle: 'Bundle',
    membership: 'Membership',
    uc: 'UC',
    genesis_crystal: 'Genesis Crystal',
    vp: 'VP',
    tokens: 'Tokens',
    cp: 'CP',
    rp: 'RP',
    wild_cores: 'Wild Cores',
  };

  if (unitMap[raw]) {
    return unitMap[raw];
  }

  return raw
    .split(/[_\s]+/)
    .filter(Boolean)
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join(' ');
}

function resolveCatalogLabels(gameSlug: string, regularItems: Product[]) {
  const slug = gameSlug.toLowerCase();
  const sampleType = (regularItems[0]?.package_type ?? '').toLowerCase().trim();

  if (slug.includes('mobile-legend') || sampleType === 'diamonds' || sampleType === 'diamond') {
    return {
      regularButton: 'Diamond Biasa',
      regularSection: 'Paket Diamond Biasa',
      passButton: 'Diamond Pass & Bundle',
      passSection: 'Diamond Pass & Bundle',
    };
  }

  if (slug.includes('free-fire')) {
    return {
      regularButton: sampleType === 'uc' ? 'Diamond / UC' : 'Diamond Biasa',
      regularSection: sampleType === 'uc' ? 'Paket Diamond / UC' : 'Paket Diamond Biasa',
      passButton: 'Diamond Pass & Member',
      passSection: 'Diamond Pass & Membership',
    };
  }

  if (slug.includes('genshin') || sampleType === 'genesis_crystal') {
    return {
      regularButton: 'Genesis Crystal',
      regularSection: 'Paket Genesis Crystal',
      passButton: 'Welkin & Pass',
      passSection: 'Welkin & Pass',
    };
  }

  if (slug.includes('pubg') || sampleType === 'uc') {
    return {
      regularButton: 'UC Biasa',
      regularSection: 'Paket UC Biasa',
      passButton: 'Royale Pass & Bundle',
      passSection: 'Royale Pass & Bundle',
    };
  }

  if (slug.includes('valorant') || sampleType === 'vp') {
    return {
      regularButton: 'Valorant Points (VP)',
      regularSection: 'Paket Valorant Points',
      passButton: 'Pass & Bundle',
      passSection: 'Pass & Bundle',
    };
  }

  if (slug.includes('honor') || slug.includes('kings') || sampleType === 'tokens') {
    return {
      regularButton: 'Tokens Biasa',
      regularSection: 'Paket Tokens Biasa',
      passButton: 'Pass & Weekly Card',
      passSection: 'Pass & Weekly Card',
    };
  }

  if (slug.includes('call') || slug.includes('cod') || sampleType === 'cp') {
    return {
      regularButton: 'COD Points (CP)',
      regularSection: 'Paket COD Points',
      passButton: 'Battle Pass & Bundle',
      passSection: 'Battle Pass & Bundle',
    };
  }

  if (slug.includes('lol') || slug.includes('league') || sampleType === 'rp' || sampleType === 'wild_cores') {
    return {
      regularButton: 'Wild Cores / RP',
      regularSection: 'Paket Wild Cores / RP',
      passButton: 'Wild Pass & Bundle',
      passSection: 'Wild Pass & Bundle',
    };
  }

  return {
    regularButton: 'Top Up Biasa',
    regularSection: 'Paket Top Up Biasa',
    passButton: 'Pass & Bundle',
    passSection: 'Pass & Bundle',
  };
}

type CatalogFilter = 'all' | 'regular' | 'pass';

interface Game {
  id: number;
  name: string;
  slug: string;
  description: string;
  image_url: string | null;
  banner_url: string | null;
  has_check_sku?: boolean;
  requires_account_check?: boolean;
  category: {
    name: string;
  };
}

type AccountCheckState = 'idle' | 'checking' | 'pending' | 'verified' | 'error';

interface AppliedPromoPreview {
  code: string;
  name: string;
  subtotal: number;
  discount_amount: number;
  final_amount: number;
  message: string;
}

export default function GameShow() {
  const { game, products } = usePage<PageProps<{ game: Game; products: Product[] }>>().props;
  const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
  const [catalogFilter, setCatalogFilter] = useState<CatalogFilter>('all');
  const [targetUserId, setTargetUserId] = useState('');
  const [targetZoneId, setTargetZoneId] = useState('');
  const [checkState, setCheckState] = useState<AccountCheckState>('idle');
  const [verifiedNickname, setVerifiedNickname] = useState<string | null>(null);
  const [verifiedTargetKey, setVerifiedTargetKey] = useState('');
  const [checkMessage, setCheckMessage] = useState<string | null>(null);
  const checkingLockRef = useRef(false);

  const [promoCodeInput, setPromoCodeInput] = useState('');
  const [checkingPromo, setCheckingPromo] = useState(false);
  const [appliedPromo, setAppliedPromo] = useState<AppliedPromoPreview | null>(null);
  const [promoError, setPromoError] = useState<string | null>(null);

  const isMobileLegends = game.slug === 'mobile-legends';
  const mustVerifyAccount = Boolean(game.requires_account_check);
  const resolvedTargetId = isMobileLegends
    ? targetUserId.trim() && targetZoneId.trim()
      ? `${targetUserId.trim()} (${targetZoneId.trim()})`
      : ''
    : targetUserId.trim();

  const isAccountVerified =
    checkState === 'verified' && verifiedTargetKey !== '' && verifiedTargetKey === resolvedTargetId;

  const resetVerification = () => {
    checkingLockRef.current = false;
    if (checkState !== 'idle' || verifiedNickname !== null || checkMessage !== null) {
      setCheckState('idle');
      setVerifiedNickname(null);
      setVerifiedTargetKey('');
      setCheckMessage(null);
    }
  };

  const selectProductAndResetPromo = (product: Product) => {
    if (selectedProduct?.id !== product.id) {
      setAppliedPromo(null);
      setPromoError(null);
    }
    setSelectedProduct(product);
  };

  const validatePromoCode = async () => {
    const cleanCode = promoCodeInput.trim().toUpperCase();
    if (!selectedProduct || !cleanCode || checkingPromo) return;

    setCheckingPromo(true);
    setPromoError(null);

    try {
      const { data } = await axios.post(
        '/games/validate-promo',
        {
          code: cleanCode,
          product_id: selectedProduct.id,
          quantity: 1,
        },
        {
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
        },
      );

      if (data.ok && data.valid) {
        setAppliedPromo({
          code: String(data.code),
          name: String(data.name ?? data.code),
          subtotal: Number(data.subtotal ?? selectedProduct.price),
          discount_amount: Number(data.discount_amount ?? 0),
          final_amount: Number(data.final_amount ?? selectedProduct.price),
          message: String(data.message ?? `Kupon ${data.code} berhasil dipasang.`),
        });
        setPromoCodeInput(String(data.code));
        setPromoError(null);
      } else {
        setAppliedPromo(null);
        setPromoError(String(data.message ?? 'Kode kupon tidak valid.'));
      }
    } catch (err: unknown) {
      setAppliedPromo(null);
      if (axios.isAxiosError(err)) {
        setPromoError(
          (err.response?.data as { message?: string } | undefined)?.message ??
            'Kode kupon tidak valid atau tidak dapat digunakan.',
        );
      } else {
        setPromoError('Gagal memeriksa kode kupon. Silakan coba lagi.');
      }
    } finally {
      setCheckingPromo(false);
    }
  };

  const clearPromoCode = () => {
    setAppliedPromo(null);
    setPromoError(null);
    setPromoCodeInput('');
  };

  const runAccountCheck = async (silent = false) => {
    if (!resolvedTargetId) return;
    if (!silent && (checkingLockRef.current || checkState === 'checking' || checkState === 'pending' || isAccountVerified)) {
      return;
    }
    if (checkingLockRef.current) {
      return;
    }

    checkingLockRef.current = true;
    if (!silent) {
      setCheckState('checking');
      setCheckMessage(null);
    }

    try {
      const { data } = await axios.post(
        `/games/${game.slug}/check-account`,
        {
          user_id: targetUserId.trim(),
          zone_id: isMobileLegends ? targetZoneId.trim() : null,
        },
        {
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
        },
      );

      if (data.status === 'verified' && data.nickname) {
        setCheckState('verified');
        setVerifiedNickname(String(data.nickname));
        setVerifiedTargetKey(resolvedTargetId);
        setCheckMessage(null);
      } else if (data.status === 'pending') {
        setCheckState('pending');
        setCheckMessage(data.message ?? 'Pengecekan ID sedang diproses oleh server game...');
      } else {
        setCheckState('error');
        setCheckMessage(data.message ?? 'Akun tidak ditemukan.');
      }
    } catch (err: unknown) {
      setCheckState('error');
      if (axios.isAxiosError(err)) {
        if (err.response?.status === 429) {
          setCheckMessage('Terlalu banyak percobaan Cek ID. Mohon tunggu 1 menit lalu coba lagi.');
        } else {
          setCheckMessage(
            (err.response?.data as { message?: string } | undefined)?.message ??
              'Gagal memvalidasi ID player. Periksa kembali User ID & Zone ID Anda.',
          );
        }
      } else {
        setCheckMessage('Terjadi kesalahan jaringan saat mengecek ID player.');
      }
    } finally {
      checkingLockRef.current = false;
    }
  };

  useEffect(() => {
    if (checkState !== 'pending' || !resolvedTargetId) return;

    let attempts = 0;
    const timer = window.setInterval(() => {
      attempts += 1;
      if (attempts > 8) {
        window.clearInterval(timer);
        setCheckState('error');
        setCheckMessage('Server game sedang sibuk memproses pengecekan ID. Silakan klik Cek ID Player sekali lagi.');
        return;
      }
      void runAccountCheck(true);
    }, 5000);

    return () => window.clearInterval(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [checkState, resolvedTargetId]);

  const regularCurrencyProducts = products.filter((p: Product) => !isPassProduct(p));
  const passBundleProducts = products.filter((p: Product) => isPassProduct(p));
  const featuredProducts = products.filter((p: Product) => p.is_featured);
  const regularNonFeaturedProducts = regularCurrencyProducts.filter((p: Product) => !p.is_featured);
  const passNonFeaturedProducts = passBundleProducts.filter((p: Product) => !p.is_featured);
  const catalogLabels = resolveCatalogLabels(game.slug, regularCurrencyProducts);

  const visibleRegularProducts =
    catalogFilter === 'regular' ? regularCurrencyProducts : regularNonFeaturedProducts;
  const visiblePassProducts =
    catalogFilter === 'pass' ? passBundleProducts : passNonFeaturedProducts;

  const renderProductCard = (product: Product) => {
    const isSelected = selectedProduct?.id === product.id;
    const isPass = isPassProduct(product);

    return (
      <button
        key={product.id}
        type="button"
        onClick={() => selectProductAndResetPromo(product)}
        className={`text-left p-5 rounded-2xl border-2 transition-all duration-300 cursor-pointer ${
          isSelected
            ? isPass
              ? 'bg-gradient-to-r from-amber-600/20 to-amber-500/15 border-amber-400 shadow-lg shadow-amber-500/20'
              : 'bg-gradient-to-r from-[#1e40af]/20 to-[#3b82f6]/20 border-blue-500 shadow-lg shadow-blue-500/20'
            : isPass
              ? 'bg-[#232631] border-amber-500/25 hover:border-amber-400/60 hover:bg-[#2a2d39]'
              : 'bg-[#232631] border-[#2a2d39] hover:border-blue-500/50 hover:bg-[#2a2d39]'
        }`}
      >
        <div className="flex items-center gap-4">
          <div
            className={`w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0 ${
              isPass
                ? 'bg-amber-500/15 border border-amber-500/30'
                : 'bg-blue-500/10 border border-blue-500/20'
            }`}
          >
            {isPass ? (
              <Crown className="h-5 w-5 text-amber-400" />
            ) : (
              <Gem className="h-5 w-5 text-blue-400" />
            )}
          </div>
          <div className="flex-1 min-w-0">
            <div className="flex flex-wrap items-center gap-1.5">
              <h3 className="text-white font-semibold">{product.name}</h3>
            </div>
            <div className="flex flex-wrap items-center gap-1.5 mt-1">
              <p className="text-xs text-slate-400">
                {product.game_currency_amount} {formatPackageUnit(product.package_type)}
                {Number(product.bonus_amount) > 0 && (
                  <span className="text-cyan-400 ml-1">+{product.bonus_amount} bonus</span>
                )}
              </p>
              {isPass && (
                <span className="inline-flex items-center rounded-md bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-300">
                  Pass / Bundle
                </span>
              )}
              {catalogFilter !== 'all' && product.is_featured && (
                <span className="inline-flex items-center rounded-md bg-blue-500/15 px-2 py-0.5 text-[10px] font-semibold text-blue-300">
                  Unggulan
                </span>
              )}
            </div>
          </div>
          <div className="text-right flex-shrink-0">
            <span className="text-white font-bold text-lg">
              Rp {product.price.toLocaleString('id-ID')}
            </span>
            {(product.is_flash_sale_active ? product.base_price : product.original_price) && (
              <div className="text-xs text-slate-500 line-through">
                Rp {(product.is_flash_sale_active ? product.base_price : product.original_price)?.toLocaleString('id-ID')}
              </div>
            )}
            <div className="flex items-center justify-end gap-2 mt-1">
              {product.membership_savings && product.membership_savings > 0 ? (
                <span className="rounded bg-amber-500/20 px-1.5 py-0.5 text-[10px] font-bold text-amber-300">
                  {product.membership_tier_name} -{product.membership_discount_percent}%
                </span>
              ) : null}
              {product.discount_percentage && (
                <span className="text-xs text-pink-400 font-semibold">-{product.discount_percentage}%</span>
              )}
              {product.is_flash_sale_active && (
                <span className="text-xs text-blue-300 font-semibold">Flash Sale</span>
              )}
              {!product.in_stock && (
                <span className="text-xs text-red-400 font-semibold">Habis</span>
              )}
            </div>
          </div>
        </div>
      </button>
    );
  };

  return (
    <AppLayout>
      <Head title={`${game.name} - TomSkyShop`} />

      <div className="min-h-screen bg-[#1a1c23]">
        <div className="relative h-64 md:h-96 overflow-hidden">
          {bannerMap[game.slug] || game.banner_url ? (
            <img
              src={bannerMap[game.slug] ?? game.banner_url ?? undefined}
              alt={game.name}
              className="w-full h-full object-cover"
            />
          ) : (
            <div className="w-full h-full bg-gradient-to-br from-[#1e40af]/50 to-[#3b82f6]/50" />
          )}
          <div className="absolute inset-0 bg-gradient-to-t from-[#1a1c23] via-[#1a1c23]/80 to-[#1a1c23]/40" />
          
          <div className="absolute bottom-0 left-0 right-0 p-8">
            <div className="max-w-7xl mx-auto">
              <Link href="/#katalog-game" className="text-[#8a8f9e] hover:text-white mb-4 inline-flex items-center gap-2 cursor-pointer transition-colors">
                <ArrowLeft className="h-5 w-5" />
                Kembali ke Daftar Game
              </Link>
              <h1 className="text-4xl md:text-5xl font-bold text-white font-orbitron mb-2">
                {game.name}
              </h1>
              <p className="text-lg text-[#8a8f9e]">{game.category?.name}</p>
            </div>
          </div>
        </div>

        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
          <div className="grid lg:grid-cols-3 gap-8">
            <div className="lg:col-span-2 space-y-8">
              {/* Filter Kategori Paket (Semua / Top Up Biasa / Pass & Bundle) */}
              <div className="bg-[#232631] border border-[#2a2d39] rounded-2xl p-2.5 flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  onClick={() => setCatalogFilter('all')}
                  className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 cursor-pointer ${
                    catalogFilter === 'all'
                      ? 'bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-white shadow-lg shadow-blue-500/25'
                      : 'text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                  }`}
                >
                  <Layers className="h-4 w-4" />
                  <span>Semua Paket</span>
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs ${
                      catalogFilter === 'all' ? 'bg-white/20 text-white' : 'bg-[#1a1c23] text-slate-400'
                    }`}
                  >
                    {products.length}
                  </span>
                </button>

                <button
                  type="button"
                  onClick={() => setCatalogFilter('regular')}
                  className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 cursor-pointer ${
                    catalogFilter === 'regular'
                      ? 'bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-white shadow-lg shadow-blue-500/25'
                      : 'text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                  }`}
                >
                  <Gem className="h-4 w-4" />
                  <span>{catalogLabels.regularButton}</span>
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs ${
                      catalogFilter === 'regular' ? 'bg-white/20 text-white' : 'bg-[#1a1c23] text-slate-400'
                    }`}
                  >
                    {regularCurrencyProducts.length}
                  </span>
                </button>

                <button
                  type="button"
                  onClick={() => setCatalogFilter('pass')}
                  className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 cursor-pointer ${
                    catalogFilter === 'pass'
                      ? 'bg-gradient-to-r from-amber-600 to-amber-500 text-white shadow-lg shadow-amber-500/25'
                      : 'text-[#8a8f9e] hover:text-amber-200 hover:bg-[#2a2d39]'
                  }`}
                >
                  <Crown className="h-4 w-4" />
                  <span>{catalogLabels.passButton}</span>
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs ${
                      catalogFilter === 'pass' ? 'bg-white/20 text-white' : 'bg-[#1a1c23] text-amber-300/80'
                    }`}
                  >
                    {passBundleProducts.length}
                  </span>
                </button>
              </div>

              {catalogFilter === 'all' && featuredProducts.length > 0 && (
                <section>
                  <h2 className="text-2xl font-bold text-white mb-6 font-orbitron flex items-center gap-2">
                    <Gem className="h-6 w-6 text-blue-400" />
                    Paket Unggulan
                  </h2>
                  <div className="grid md:grid-cols-2 gap-4">
                    {featuredProducts.map((product: Product) => {
                      const isPass = isPassProduct(product);
                      return (
                        <button
                          key={product.id}
                          type="button"
                          onClick={() => selectProductAndResetPromo(product)}
                          className={`text-left p-6 rounded-2xl border-2 transition-all duration-300 cursor-pointer ${
                            selectedProduct?.id === product.id
                              ? 'bg-gradient-to-r from-[#1e40af]/20 to-[#3b82f6]/20 border-blue-500 shadow-lg shadow-blue-500/20'
                              : 'bg-[#232631] border-[#2a2d39] hover:border-blue-500/50 hover:bg-[#2a2d39]'
                          }`}
                        >
                          <div className="flex items-start gap-4">
                            <div
                              className={`w-16 h-16 rounded-2xl flex items-center justify-center flex-shrink-0 ${
                                isPass
                                  ? 'bg-gradient-to-br from-amber-600/30 to-amber-400/20'
                                  : 'bg-gradient-to-br from-[#1e40af]/30 to-[#3b82f6]/30'
                              }`}
                            >
                              {isPass ? (
                                <Crown className="h-8 w-8 text-amber-400" />
                              ) : (
                                <Gem className="h-8 w-8 text-blue-400" />
                              )}
                            </div>
                            <div className="flex-1">
                              <h3 className="text-white font-bold text-lg mb-1">{product.name}</h3>
                              <p className="text-sm text-slate-400 mb-2">
                                {product.game_currency_amount} {formatPackageUnit(product.package_type)}
                                {Number(product.bonus_amount) > 0 && (
                                  <span className="text-cyan-400 ml-1 font-semibold">+{product.bonus_amount} bonus</span>
                                )}
                              </p>
                              <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-bold text-white">
                                  Rp {product.price.toLocaleString('id-ID')}
                                </span>
                                {(product.is_flash_sale_active ? product.base_price : product.original_price) && (
                                  <span className="text-sm text-slate-500 line-through">
                                    Rp {(product.is_flash_sale_active ? product.base_price : product.original_price)?.toLocaleString('id-ID')}
                                  </span>
                                )}
                              </div>
                              <div className="flex flex-wrap items-center gap-2 mt-2">
                                {isPass && (
                                  <span className="inline-flex px-2 py-1 bg-amber-500/20 text-amber-300 text-xs font-bold rounded-lg">
                                    Pass / Bundle
                                  </span>
                                )}
                                {product.discount_percentage && (
                                  <span className="inline-flex px-2 py-1 bg-pink-600/20 text-pink-400 text-xs font-bold rounded-lg">
                                    -{product.discount_percentage}%
                                  </span>
                                )}
                                {product.is_flash_sale_active && (
                                  <span className="inline-flex px-2 py-1 bg-gradient-to-r from-[#1e40af]/20 to-[#3b82f6]/20 text-blue-300 text-xs font-bold rounded-lg">
                                    Flash Sale
                                  </span>
                                )}
                              </div>
                              {!product.in_stock && (
                                <div className="mt-2 text-xs text-red-400 font-semibold">Stock habis</div>
                              )}
                            </div>
                          </div>
                        </button>
                      );
                    })}
                  </div>
                </section>
              )}

              {(catalogFilter === 'regular' || (catalogFilter === 'all' && visibleRegularProducts.length > 0)) && (
                <section>
                  <div className="flex items-center justify-between mb-6">
                    <h2 className="text-2xl font-bold text-white font-orbitron flex items-center gap-2">
                      <Gem className="h-6 w-6 text-blue-400" />
                      {catalogLabels.regularSection}
                    </h2>
                    <span className="text-xs font-semibold text-slate-400 bg-[#232631] border border-[#2a2d39] px-3 py-1 rounded-full">
                      {visibleRegularProducts.length} Paket
                    </span>
                  </div>

                  {visibleRegularProducts.length > 0 ? (
                    <div className="grid md:grid-cols-2 gap-4">
                      {visibleRegularProducts.map((product: Product) => renderProductCard(product))}
                    </div>
                  ) : (
                    <div className="bg-[#232631] border border-[#2a2d39] rounded-2xl p-8 text-center">
                      <Gem className="h-10 w-10 text-slate-500 mx-auto mb-3" />
                      <p className="text-white font-semibold">Belum ada {catalogLabels.regularSection}</p>
                      <p className="text-sm text-[#8a8f9e] mt-1">
                        Silakan cek kategori {catalogLabels.passButton} atau pilih game lainnya.
                      </p>
                    </div>
                  )}
                </section>
              )}

              {(catalogFilter === 'pass' || (catalogFilter === 'all' && visiblePassProducts.length > 0)) && (
                <section>
                  <div className="flex items-center justify-between mb-6">
                    <h2 className="text-2xl font-bold text-white font-orbitron flex items-center gap-2">
                      <Crown className="h-6 w-6 text-amber-400" />
                      {catalogLabels.passSection}
                    </h2>
                    <span className="text-xs font-semibold text-amber-300 bg-amber-500/10 border border-amber-500/30 px-3 py-1 rounded-full">
                      {visiblePassProducts.length} Paket
                    </span>
                  </div>

                  {visiblePassProducts.length > 0 ? (
                    <div className="grid md:grid-cols-2 gap-4">
                      {visiblePassProducts.map((product: Product) => renderProductCard(product))}
                    </div>
                  ) : (
                    <div className="bg-[#232631] border border-[#2a2d39] rounded-2xl p-8 text-center">
                      <Crown className="h-10 w-10 text-amber-500/60 mx-auto mb-3" />
                      <p className="text-white font-semibold">Belum ada {catalogLabels.passSection}</p>
                      <p className="text-sm text-[#8a8f9e] mt-1">
                        Paket pass atau membership untuk {game.name} belum tersedia saat ini.
                      </p>
                    </div>
                  )}
                </section>
              )}

              {catalogFilter === 'all' && products.length === 0 && (
                <section className="bg-[#232631] border border-[#2a2d39] rounded-2xl p-10 text-center">
                  <Gem className="h-10 w-10 text-slate-500 mx-auto mb-3" />
                  <p className="text-white font-semibold">Belum ada produk tersedia</p>
                  <p className="text-sm text-[#8a8f9e] mt-1">Katalog produk untuk {game.name} akan segera hadir.</p>
                </section>
              )}

              <section className="bg-[#232631] border border-[#2a2d39] rounded-3xl p-8">
                <h2 className="text-2xl font-bold text-white mb-6 font-orbitron">Deskripsi Game</h2>
                <p className="text-[#8a8f9e] leading-relaxed text-lg">{game.description}</p>
              </section>
            </div>

            <div className="lg:col-span-1">
              <div className="bg-[#232631] border border-[#2a2d39] rounded-3xl p-8 sticky top-4 shadow-2xl">
                <h2 className="text-2xl font-bold text-white mb-8 flex items-center gap-2">
                  <ShoppingCart className="h-7 w-7 text-blue-400" />
                  Pesan Sekarang
                </h2>
                
                {selectedProduct ? (
                  <div className="space-y-6">
                    <div className="p-6 bg-gradient-to-r from-[#1e40af]/10 to-[#3b82f6]/10 border border-blue-600/30 rounded-2xl">
                      <div className="flex items-center justify-between gap-2 mb-2">
                        <p className="text-sm text-slate-400">Paket Terpilih</p>
                        {isPassProduct(selectedProduct) && (
                          <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/20 px-2.5 py-0.5 text-xs font-semibold text-amber-300">
                            <Crown className="h-3 w-3" />
                            Pass / Bundle
                          </span>
                        )}
                      </div>
                      <p className="text-white font-bold text-lg">{selectedProduct.name}</p>
                      <p className="text-sm text-cyan-400 mt-1 font-semibold">
                        {selectedProduct.game_currency_amount} {formatPackageUnit(selectedProduct.package_type)}
                        {Number(selectedProduct.bonus_amount) > 0 && (
                          <span className="text-cyan-400 ml-1"> +{selectedProduct.bonus_amount} bonus</span>
                        )}
                      </p>
                      <p className="text-3xl font-bold text-white mt-4">
                        Rp {(appliedPromo ? appliedPromo.final_amount : selectedProduct.price).toLocaleString('id-ID')}
                      </p>
                      {appliedPromo ? (
                        <p className="text-sm text-emerald-400 mt-1 font-medium">
                          <span className="text-slate-500 line-through mr-2">
                            Rp {selectedProduct.price.toLocaleString('id-ID')}
                          </span>
                          Hemat Rp {appliedPromo.discount_amount.toLocaleString('id-ID')} ({appliedPromo.code})
                        </p>
                      ) : (selectedProduct.is_flash_sale_active ? selectedProduct.base_price : selectedProduct.original_price) ? (
                        <p className="text-sm text-slate-500 line-through mt-1">
                          Rp {(selectedProduct.is_flash_sale_active ? selectedProduct.base_price : selectedProduct.original_price)?.toLocaleString('id-ID')}
                        </p>
                      ) : null}
                      <div className="flex flex-wrap gap-2 mt-4">
                        {selectedProduct.is_flash_sale_active && (
                          <span className="inline-flex rounded-full bg-gradient-to-r from-[#1e40af]/20 to-[#3b82f6]/20 px-3 py-1 text-xs font-bold text-blue-300">
                            Flash Sale
                          </span>
                        )}
                        {selectedProduct.discount_percentage && (
                          <span className="inline-flex px-3 py-1 bg-pink-600/20 text-pink-400 text-xs font-bold rounded-full">
                            -{selectedProduct.discount_percentage}%
                          </span>
                        )}
                      </div>
                      {!selectedProduct.in_stock && (
                        <div className="mt-4 text-xs text-red-400 font-semibold">
                          Stock habis
                        </div>
                      )}
                    </div>

                    {isMobileLegends ? (
                      <div className="space-y-3">
                        <label className="block text-sm font-medium text-slate-300">
                          User ID &amp; Zone ID Mobile Legends
                        </label>
                        <div className="grid grid-cols-3 gap-3">
                          <input
                            type="text"
                            inputMode="numeric"
                            value={targetUserId}
                            onChange={(e) => {
                              setTargetUserId(e.target.value.replace(/\D+/g, ''));
                              resetVerification();
                            }}
                            placeholder="User ID"
                            className="col-span-2 h-14 px-5 bg-[#2a2d39] border border-[#3a3d49] text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:bg-[#232631] rounded-2xl transition-all cursor-text"
                          />
                          <input
                            type="text"
                            inputMode="numeric"
                            value={targetZoneId}
                            onChange={(e) => {
                              setTargetZoneId(e.target.value.replace(/\D+/g, ''));
                              resetVerification();
                            }}
                            placeholder="Zone ID"
                            className="col-span-1 h-14 px-4 bg-[#2a2d39] border border-[#3a3d49] text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:bg-[#232631] rounded-2xl transition-all cursor-text"
                          />
                        </div>
                        <p className="text-xs text-[#8a8f9e]">
                          Contoh: User ID <span className="text-slate-300">12345678</span> dan Zone ID <span className="text-slate-300">1234</span>
                        </p>
                      </div>
                    ) : (
                      <div>
                        <label className="block text-sm font-medium text-slate-300 mb-3">
                          {game.name} ID / User ID
                        </label>
                        <input
                          type="text"
                          value={targetUserId}
                          onChange={(e) => {
                            setTargetUserId(e.target.value);
                            resetVerification();
                          }}
                          placeholder={`Masukkan ${game.name} ID`}
                          className="w-full h-14 px-5 bg-[#2a2d39] border border-[#3a3d49] text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:bg-[#232631] rounded-2xl transition-all cursor-text"
                        />
                      </div>
                    )}

                    {mustVerifyAccount && (
                      <div className="space-y-3">
                        <Button
                          type="button"
                          variant="outline"
                          disabled={
                            !resolvedTargetId ||
                            checkState === 'checking' ||
                            checkState === 'pending' ||
                            isAccountVerified
                          }
                          onClick={() => void runAccountCheck(false)}
                          className="w-full h-12 rounded-2xl border-blue-500/50 bg-[#1a1c23] text-blue-300 hover:bg-blue-500/10 hover:text-white font-semibold cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
                        >
                          {checkState === 'checking' || checkState === 'pending' ? (
                            <>
                              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                              Sedang Mengecek ID...
                            </>
                          ) : isAccountVerified ? (
                            <>
                              <CheckCircle2 className="mr-2 h-4 w-4 text-emerald-400" />
                              ID Player Tervalidasi
                            </>
                          ) : (
                            <>
                              <Search className="mr-2 h-4 w-4" />
                              Cek ID Player
                            </>
                          )}
                        </Button>

                        {isAccountVerified && verifiedNickname && (
                          <div className="flex items-start gap-3 rounded-2xl border border-emerald-500/40 bg-emerald-500/10 p-4 text-sm text-emerald-200">
                            <CheckCircle2 className="mt-0.5 h-5 w-5 flex-shrink-0 text-emerald-400" />
                            <div>
                              <div className="text-xs text-emerald-300/80">Akun Tervalidasi</div>
                              <div className="font-bold text-white text-base">{verifiedNickname}</div>
                              <div className="text-xs text-emerald-300/80 mt-0.5">ID: {resolvedTargetId}</div>
                            </div>
                          </div>
                        )}

                        {checkState === 'pending' && (
                          <div className="flex items-start gap-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-xs text-amber-200">
                            <Loader2 className="mt-0.5 h-4 w-4 flex-shrink-0 animate-spin text-amber-400" />
                            <div>{checkMessage ?? 'Sedang memvalidasi akun ke server Digiflazz...'}</div>
                          </div>
                        )}

                        {checkState === 'error' && checkMessage && (
                          <div className="flex items-start gap-3 rounded-2xl border border-red-500/40 bg-red-500/10 p-4 text-xs text-red-200">
                            <AlertCircle className="mt-0.5 h-4 w-4 flex-shrink-0 text-red-400" />
                            <div>{checkMessage}</div>
                          </div>
                        )}

                        {checkState === 'idle' && resolvedTargetId && (
                          <p className="text-xs text-amber-300/90">
                            Wajib klik <strong>Cek ID Player</strong> terlebih dahulu sebelum lanjut pembayaran.
                          </p>
                        )}
                      </div>
                    )}

                    {/* Redeem Kode Kupon / Promo Sebelum Checkout */}
                    <div className="space-y-2.5 rounded-2xl border border-[#2a2d39] bg-[#1a1c23] p-4">
                      <label className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-slate-300">
                        <Tag className="h-3.5 w-3.5 text-blue-400" />
                        Kode Kupon / Promo (Opsional)
                      </label>
                      <div className="flex gap-2">
                        <input
                          type="text"
                          value={promoCodeInput}
                          disabled={checkingPromo || Boolean(appliedPromo)}
                          onChange={(e) => {
                            setPromoCodeInput(e.target.value.toUpperCase());
                            if (promoError) setPromoError(null);
                          }}
                          onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                              e.preventDefault();
                              void validatePromoCode();
                            }
                          }}
                          placeholder="Masukkan kode kupon"
                          className="flex-1 min-w-0 h-11 px-3.5 bg-[#232631] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 rounded-xl transition-all disabled:opacity-70"
                        />
                        {appliedPromo ? (
                          <Button
                            type="button"
                            variant="outline"
                            onClick={clearPromoCode}
                            className="h-11 px-3.5 rounded-xl border-red-500/40 bg-red-500/10 text-red-300 hover:bg-red-500/20 hover:text-white cursor-pointer"
                          >
                            <X className="h-4 w-4 mr-1" />
                            Hapus
                          </Button>
                        ) : (
                          <Button
                            type="button"
                            disabled={!promoCodeInput.trim() || checkingPromo}
                            onClick={() => void validatePromoCode()}
                            className="h-11 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                          >
                            {checkingPromo ? <Loader2 className="h-4 w-4 animate-spin" /> : 'Cek Kupon'}
                          </Button>
                        )}
                      </div>

                      {appliedPromo && (
                        <div className="flex items-start gap-2 rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-3 text-xs text-emerald-200">
                          <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-emerald-400" />
                          <div>
                            <div className="font-semibold text-emerald-300">{appliedPromo.message}</div>
                            <div className="text-[11px] text-emerald-200/80 mt-0.5">
                              Total setelah kupon: <strong className="text-white">Rp {appliedPromo.final_amount.toLocaleString('id-ID')}</strong>
                            </div>
                          </div>
                        </div>
                      )}

                      {promoError && (
                        <div className="flex items-start gap-2 rounded-xl border border-red-500/40 bg-red-500/10 p-3 text-xs text-red-200">
                          <AlertCircle className="mt-0.5 h-4 w-4 flex-shrink-0 text-red-400" />
                          <div>{promoError}</div>
                        </div>
                      )}
                    </div>

                    <Button
                      className="w-full h-14 bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-blue-700 hover:to-blue-500 text-white font-bold rounded-2xl text-lg shadow-lg shadow-blue-500/30 transition-all cursor-pointer"
                      disabled={!resolvedTargetId || !selectedProduct.in_stock || (mustVerifyAccount && !isAccountVerified)}
                      onClick={() => {
                        if (!selectedProduct || !resolvedTargetId || !selectedProduct.in_stock) return;
                        if (mustVerifyAccount && !isAccountVerified) return;
                        const promoQuery = appliedPromo ? `&discount_code=${encodeURIComponent(appliedPromo.code)}` : '';
                        const url = `/checkout?product_id=${selectedProduct.id}&target_user_id=${encodeURIComponent(resolvedTargetId)}${promoQuery}`;
                        router.visit(url);
                      }}
                    >
                      Pilih Metode Pembayaran
                    </Button>

                    <p className="text-xs text-[#8a8f9e] text-center">
                      Dengan memesan, Anda menyetujui Syarat & Ketentuan kami
                    </p>
                  </div>
                ) : (
                  <div className="text-center py-16">
                    <div className="text-6xl mb-6">📦</div>
                    <p className="text-[#8a8f9e] text-lg">Pilih paket untuk melanjutkan</p>
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>
      </div>
    </AppLayout>
  );
}
