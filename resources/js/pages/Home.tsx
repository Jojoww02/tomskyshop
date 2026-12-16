import { Head, usePage } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/components/ui/card';
import { useState, useEffect } from 'react';
import { ChevronRight, Gamepad2, Lock, Mail, Phone, Search, Ticket, Tv, Wallet, X, Zap } from 'lucide-react';
import {
  buildCatalogGames,
  isVoucherCategorySlug,
  matchesGameQuery,
  resolveGamePoster,
  type CatalogGameEntry,
  type SearchableGameItem,
} from '@/lib/game-catalog';
import Slider from 'react-slick';
import 'slick-carousel/slick/slick.css';
import 'slick-carousel/slick/slick-theme.css';

import PromoImage1 from '../../assets/Promo_Image_1.webp';
import PromoImage2 from '../../assets/Promo_Image_2.webp';
import PromoImage3 from '../../assets/Promo_Image_3.webp';
import TomSkyShopLogo from '../../assets/Tomskyshop_logo.webp';

const tabs = [
  { id: 'all', name: 'Topup Game' },
  { id: 'voucher', name: 'Voucher & Streaming' },
] as const;

const banners = [
  { image: PromoImage1, title: 'TomSkyShop', desc: 'Top Up Game Favorit Kamu' },
  { image: PromoImage2, title: 'Promo Spesial', desc: 'Diskon Besar-besaran' },
  { image: PromoImage3, title: 'Harga Termurah', desc: 'Murahnya Ga Bohong!' },
];

interface FlashSaleProduct {
  id: number;
  name: string;
  slug: string;
  originalPrice: number;
  flashPrice: number;
  discount: number;
  game: string;
  game_slug: string;
  flash_sale_ends_at: string;
}

interface CategoryItem {
  id?: number;
  name: string;
  slug: string;
  icon?: string | null;
  catalog_group?: 'game' | 'voucher';
}

function readQueryParamFromUrl(url: string, key: string): string {
  const hashCleanUrl = url.split('#')[0] ?? url;
  const qIndex = hashCleanUrl.indexOf('?');
  if (qIndex === -1) return '';
  const params = new URLSearchParams(hashCleanUrl.slice(qIndex + 1));
  return params.get(key) ?? '';
}

export default function Home() {
  const page = usePage<{
    games?: SearchableGameItem[];
    categories?: CategoryItem[];
    flashSaleProducts: FlashSaleProduct[];
  }>();
  const { games = [], categories = [], flashSaleProducts = [] } = page.props;
  const [activeTab, setActiveTab] = useState<'all' | 'voucher'>(() => {
    const urlTab = readQueryParamFromUrl(page.url, 'tab').toLowerCase();
    const initialCat = readQueryParamFromUrl(page.url, 'category');
    if (urlTab === 'voucher' || isVoucherCategorySlug(initialCat)) {
      return 'voucher';
    }
    return 'all';
  });
  const [searchQuery, setSearchQuery] = useState<string>(() => readQueryParamFromUrl(page.url, 'search'));
  const [selectedCategory, setSelectedCategory] = useState<string | null>(() => {
    const initialCat = readQueryParamFromUrl(page.url, 'category');
    return initialCat || null;
  });
  const [, setCurrentSlide] = useState(0);
  const [timeLeft, setTimeLeft] = useState({ days: 0, hours: 0, minutes: 0, seconds: 0 });
  const [isFlashSaleActive, setIsFlashSaleActive] = useState(false);

  useEffect(() => {
    const nextSearch = readQueryParamFromUrl(page.url, 'search');
    const nextCategory = readQueryParamFromUrl(page.url, 'category');
    const nextTab = readQueryParamFromUrl(page.url, 'tab').toLowerCase();
    if (nextTab === 'voucher') {
      setActiveTab('voucher');
    } else if (nextTab === 'game' || nextTab === 'all') {
      setActiveTab('all');
    }
    if (nextSearch !== '') {
      setSearchQuery(nextSearch);
    }
    if (nextCategory !== '') {
      setSelectedCategory(nextCategory);
      setActiveTab(isVoucherCategorySlug(nextCategory) ? 'voucher' : 'all');
    }
  }, [page.url]);

  // Countdown Timer Logic
  useEffect(() => {
    if (flashSaleProducts.length === 0) {
      setIsFlashSaleActive(false);
      return;
    }

    // Get the earliest end time among all flash sale products
    const endTimes = flashSaleProducts.map(p => new Date(p.flash_sale_ends_at).getTime());
    const minEndTime = Math.min(...endTimes);

    const updateTimer = () => {
      const now = new Date().getTime();
      const diff = minEndTime - now;

      if (diff <= 0) {
        setTimeLeft({ days: 0, hours: 0, minutes: 0, seconds: 0 });
        setIsFlashSaleActive(false);
        return;
      }

      const days = Math.floor(diff / (1000 * 60 * 60 * 24));
      const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
      const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
      const seconds = Math.floor((diff % (1000 * 60)) / 1000);

      setTimeLeft({ days, hours, minutes, seconds });
      setIsFlashSaleActive(true);
    };

    updateTimer();
    const interval = setInterval(updateTimer, 1000);
    return () => clearInterval(interval);
  }, [flashSaleProducts]);

  // Flash Sale Carousel Settings
  const flashSaleSliderSettings = {
    dots: false,
    infinite: true,
    speed: 500,
    slidesToShow: 2.2,
    slidesToScroll: 1,
    autoplay: true,
    autoplaySpeed: 3000,
    responsive: [
      { breakpoint: 1280, settings: { slidesToShow: 2 } },
      { breakpoint: 1024, settings: { slidesToShow: 1.6 } },
      { breakpoint: 768, settings: { slidesToShow: 1.2 } },
      { breakpoint: 480, settings: { slidesToShow: 1 } },
    ],
  };

  const catalogGames = buildCatalogGames(games);
  const gameCatalogItems = catalogGames.filter((item) => item.catalogGroup === 'game');
  const voucherCatalogItems = catalogGames.filter((item) => item.catalogGroup === 'voucher');

  const buildGroupCategories = (group: 'game' | 'voucher', items: CatalogGameEntry[]): CategoryItem[] => {
    const map = new Map<string, CategoryItem>();
    for (const cat of categories) {
      const catGroup = cat.catalog_group ?? (isVoucherCategorySlug(cat.slug) ? 'voucher' : 'game');
      if (cat.slug && catGroup === group) {
        map.set(cat.slug, cat);
      }
    }
    for (const item of items) {
      if (item.categorySlug && item.categoryName && !map.has(item.categorySlug)) {
        map.set(item.categorySlug, {
          name: item.categoryName,
          slug: item.categorySlug,
          catalog_group: group,
        });
      }
    }
    return Array.from(map.values());
  };

  const gameCategoryOptions = buildGroupCategories('game', gameCatalogItems);
  const voucherCategoryOptions = buildGroupCategories('voucher', voucherCatalogItems);

  const filteredGames = gameCatalogItems.filter((game) => {
    const matchesCategory = !selectedCategory || game.categorySlug === selectedCategory;
    const matchesSearch = matchesGameQuery(game, searchQuery);
    return matchesCategory && matchesSearch;
  });

  const filteredVouchers = voucherCatalogItems.filter((voucher) => {
    const matchesCategory = !selectedCategory || voucher.categorySlug === selectedCategory;
    const matchesSearch = matchesGameQuery(voucher, searchQuery);
    return matchesCategory && matchesSearch;
  });

  const isSearching = searchQuery.trim().length > 0;
  const isFiltering = Boolean(isSearching || selectedCategory);

  // Pisahkan games populer dari layanan game aktif yang sinkron dengan Digiflazz
  const popularGameSlugs = ['mobile-legends', 'free-fire', 'pubg-mobile'];
  const preferredPopularGames = gameCatalogItems.filter(
    (game) =>
      popularGameSlugs.includes(game.slug) ||
      game.name.toLowerCase().includes('mobile legends') ||
      game.name.toLowerCase().includes('free fire') ||
      game.name.toLowerCase().includes('pubg'),
  );
  const popularGames = (preferredPopularGames.length > 0 ? preferredPopularGames : gameCatalogItems).slice(0, 3);

  // Slider settings
  const sliderSettings = {
    dots: true,
    infinite: true,
    speed: 500,
    slidesToShow: 1,
    slidesToScroll: 1,
    autoplay: true,
    autoplaySpeed: 5000,
    centerMode: true,
    centerPadding: '11%',
    arrows: true,
    beforeChange: (_: number, next: number) => setCurrentSlide(next),
    customPaging: () => (
      <div className="w-2 h-2 rounded-full bg-white/40 hover:bg-white/60 transition-all"></div>
    ),
    dotsClass: 'slick-dots absolute bottom-6 left-1/2 -translate-x-1/2 flex gap-2',
    responsive: [
      {
        breakpoint: 1536,
        settings: {
          centerPadding: '11%',
        },
      },
      {
        breakpoint: 1280,
        settings: {
          centerPadding: '8%',
        },
      },
      {
        breakpoint: 1024,
        settings: {
          centerPadding: '5%',
        },
      },
      {
        breakpoint: 768,
        settings: {
          centerPadding: '0%',
        },
      },
    ],
  };

  return (
    <AppLayout>
      <Head title="TomSkyShop - Top Up Game Tercepat & Termurah" />

      <div className="min-h-screen w-full max-w-full overflow-x-clip bg-[#1a1c23]">
        {/* Hero Banner Carousel */}
        <section className="relative w-full overflow-hidden bg-[#1a1c23] py-4">
          <style>{`
            .carousel-container {
              perspective: 1800px;
            }
            .carousel-container .slick-slide {
              transition: all 0.5s ease;
              opacity: 0.5;
              transform: scale(0.9);
            }
            .carousel-container .slick-center {
              opacity: 1;
              transform: scale(1);
            }
            .carousel-container .slick-dots li.slick-active div {
              background: linear-gradient(to right, #1e40af, #3b82f6);
              width: 24px;
            }
            .carousel-container .slick-prev, .carousel-container .slick-next {
              width: 36px !important;
              height: 36px !important;
              z-index: 10;
            }
            .carousel-container .slick-prev {
              left: 10px !important;
            }
            .carousel-container .slick-next {
              right: 10px !important;
            }
            .carousel-container .slick-prev:before, .carousel-container .slick-next:before {
              font-size: 30px !important;
              color: white !important;
              opacity: 0.9 !important;
            }
            @media (min-width: 768px) {
              .carousel-container .slick-prev, .carousel-container .slick-next {
                width: 48px !important;
                height: 48px !important;
              }
              .carousel-container .slick-prev {
                left: 20px !important;
              }
              .carousel-container .slick-next {
                right: 20px !important;
              }
              .carousel-container .slick-prev:before, .carousel-container .slick-next:before {
                font-size: 40px !important;
              }
            }
          `}</style>
          <div className="carousel-container relative w-full">
            <Slider {...sliderSettings}>
              {banners.map((banner, index) => (
                <div key={index} className="px-2">
                  <div className="w-full rounded-2xl overflow-hidden shadow-2xl">
                    <img
                      src={banner.image}
                      alt={banner.title}
                      className="w-full h-auto"
                    />
                  </div>
                </div>
              ))}
            </Slider>
          </div>
        </section>

        {/* Flash Sale Section */}
        {flashSaleProducts.length > 0 && isFlashSaleActive && (
          <section className="px-3 sm:px-4 lg:px-6 pb-8 overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 sm:gap-4 mb-6">
              <div className="flex items-center gap-2">
                <Zap className="h-7 w-7 text-yellow-400 fill-yellow-400" />
                <h2 className="text-2xl font-bold text-white">FLASH SALE</h2>
              </div>
              <div className="flex items-center gap-2 bg-[#232631] px-4 py-2 rounded-xl">
                {timeLeft.days > 0 && (
                  <div className="text-center">
                    <span className="block text-white font-bold text-lg">{String(timeLeft.days).padStart(2, '0')}</span>
                    <span className="text-xs text-slate-400">Hari</span>
                  </div>
                )}
                <div className="text-center">
                  <span className="block text-white font-bold text-lg">{String(timeLeft.hours).padStart(2, '0')}</span>
                  <span className="text-xs text-slate-400">Jam</span>
                </div>
                <span className="text-white font-bold">:</span>
                <div className="text-center">
                  <span className="block text-white font-bold text-lg">{String(timeLeft.minutes).padStart(2, '0')}</span>
                  <span className="text-xs text-slate-400">Menit</span>
                </div>
                <span className="text-white font-bold">:</span>
                <div className="text-center">
                  <span className="block text-white font-bold text-lg">{String(timeLeft.seconds).padStart(2, '0')}</span>
                  <span className="text-xs text-slate-400">Detik</span>
                </div>
              </div>
            </div>

            <Slider {...flashSaleSliderSettings}>
              {flashSaleProducts.map((item) => (
                <div key={item.id} className="px-1.5">
                  <Link href={`/games/${item.game_slug}`}>
                    <Card className="group bg-[#232631] border-0 rounded-xl overflow-hidden hover:scale-105 transition-transform duration-300">
                      <div className="flex items-center gap-4 p-3 sm:p-4 min-h-[140px]">
                        <div className="relative w-24 sm:w-28 md:w-32 aspect-square rounded-xl overflow-hidden flex-shrink-0">
                          <img
                            src={resolveGamePoster(item.game_slug, item.game)}
                            alt={item.name}
                            className="w-full h-full object-cover"
                          />
                          <div className="absolute top-2 left-2 bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-white text-[10px] font-bold px-2 py-1 rounded-full">
                            -{item.discount}%
                          </div>
                        </div>
                        <div className="flex-1 min-w-0">
                          <div className="text-xs text-slate-300 mb-1">{item.game}</div>
                          <div className="text-lg text-white font-semibold mb-2 line-clamp-2">{item.name}</div>
                          <div className="flex items-center gap-2 flex-wrap">
                            <span className="text-lg font-bold text-white">
                              Rp {item.flashPrice.toLocaleString('id-ID')}
                            </span>
                            <span className="text-sm text-slate-400 line-through">
                              Rp {item.originalPrice.toLocaleString('id-ID')}
                            </span>
                          </div>
                        </div>
                      </div>
                    </Card>
                  </Link>
                </div>
              ))}
            </Slider>
          </section>
        )}

        {/* Always Visible POPULER Section */}
        <section className="px-3 sm:px-4 lg:px-6 pb-8">
          {/* Populer Label */}
          <div className="flex items-center gap-2 mb-6">
            <span className="text-2xl">🔥</span>
            <h2 className="text-xl font-bold text-white">POPULER</h2>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {popularGames.map((game, index) => (
              <Link key={index} href={`/games/${game.slug}`}>
                <Card className="group bg-[#232631] border-0 rounded-xl overflow-hidden hover:scale-105 transition-transform duration-300">
                  <div className="flex items-center gap-4 p-4">
                    <div className="w-20 h-20 rounded-lg overflow-hidden flex-shrink-0 bg-[#1a1c23]">
                      {game.poster ? (
                        <img
                          src={game.poster}
                          alt={game.name}
                          className="w-full h-full object-cover"
                        />
                      ) : (
                        <div className="w-full h-full flex items-center justify-center text-2xl">🎮</div>
                      )}
                    </div>
                    <div className="flex-1 min-w-0">
                      <p className="text-sm font-medium text-white truncate">
                        {game.name}
                      </p>
                      <p className="text-xs text-slate-400 mt-1 truncate">
                        {game.currency}
                      </p>
                    </div>
                  </div>
                </Card>
              </Link>
            ))}
          </div>
        </section>

        {/* Tab Content & Game Search Section */}
        <section id="katalog-game" className="scroll-mt-20 px-3 sm:px-4 lg:px-6 pb-16">
          {/* Tabs + Search Bar */}
          <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pb-6">
            <div className="flex gap-2 overflow-x-auto">
              {tabs.map((tab) => {
                const count = tab.id === 'voucher' ? voucherCatalogItems.length : gameCatalogItems.length;
                const isActiveTab = activeTab === tab.id;
                return (
                  <button
                    key={tab.id}
                    type="button"
                    onClick={() => {
                      setActiveTab(tab.id);
                      setSelectedCategory(null);
                    }}
                    className={`inline-flex items-center gap-2 px-5 sm:px-6 py-2.5 rounded-full font-semibold whitespace-nowrap transition-all duration-300 cursor-pointer ${
                      isActiveTab
                        ? 'bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-white shadow-lg'
                        : 'bg-[#232631] text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                    }`}
                  >
                    {tab.id === 'voucher' ? <Ticket className="h-4 w-4" /> : <Gamepad2 className="h-4 w-4" />}
                    <span>{tab.name}</span>
                    <span
                      className={`rounded-full px-2 py-0.5 text-xs tabular-nums ${
                        isActiveTab ? 'bg-white/20 text-white' : 'bg-[#1a1c23] text-slate-400'
                      }`}
                    >
                      {count}
                    </span>
                  </button>
                );
              })}
            </div>

            <div className="relative w-full md:w-80 lg:w-96">
              <Search className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 h-4 w-4 text-[#8a8f9e]" />
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => {
                  const nextVal = e.target.value;
                  setSearchQuery(nextVal);
                  if (nextVal.trim() !== '') {
                    const gameMatches = gameCatalogItems.some((g) => matchesGameQuery(g, nextVal));
                    const voucherMatches = voucherCatalogItems.some((v) => matchesGameQuery(v, nextVal));
                    if (activeTab === 'all' && !gameMatches && voucherMatches) {
                      setActiveTab('voucher');
                      setSelectedCategory(null);
                    } else if (activeTab === 'voucher' && !voucherMatches && gameMatches) {
                      setActiveTab('all');
                      setSelectedCategory(null);
                    }
                  }
                }}
                placeholder={
                  activeTab === 'voucher'
                    ? 'Cari voucher atau TV (misal: Telkomsel, XL, K-Vision)...'
                    : 'Cari game atau voucher (misal: ML, FF, PUBG, Genshin)...'
                }
                aria-label="Cari daftar layanan game dan voucher"
                className="w-full h-11 pl-11 pr-10 rounded-full bg-[#232631] border border-[#2a2d39] text-sm text-white placeholder:text-[#8a8f9e] focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition-all"
              />
              {isSearching && (
                <button
                  type="button"
                  onClick={() => setSearchQuery('')}
                  aria-label="Hapus pencarian"
                  className="absolute right-3 top-1/2 -translate-y-1/2 p-1 rounded-full text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39] transition-colors cursor-pointer"
                >
                  <X className="h-4 w-4" />
                </button>
              )}
            </div>
          </div>

          {/* Tab: Topup Game */}
          {activeTab === 'all' && (
            <>
              {/* Semua Game Label + Category Filter Pills */}
              <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                <div className="flex items-center gap-2.5">
                  <span className="text-2xl">{isFiltering ? '🔍' : '🎮'}</span>
                  <h2 className="text-xl font-bold text-white">
                    {isSearching ? 'HASIL PENCARIAN GAME' : 'SEMUA GAME'}
                  </h2>
                  {isFiltering && (
                    <span className="text-xs font-semibold text-blue-300 bg-blue-500/15 border border-blue-500/30 px-3 py-1 rounded-full">
                      {filteredGames.length} game
                    </span>
                  )}
                </div>

                {gameCategoryOptions.length > 0 && (
                  <div className="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0">
                    <button
                      type="button"
                      onClick={() => setSelectedCategory(null)}
                      className={`px-3.5 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition-all cursor-pointer ${
                        !selectedCategory
                          ? 'bg-blue-600/25 border border-blue-500/50 text-blue-300'
                          : 'bg-[#232631] border border-[#2a2d39] text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                      }`}
                    >
                      Semua Genre
                    </button>
                    {gameCategoryOptions.map((cat) => (
                      <button
                        type="button"
                        key={cat.slug}
                        onClick={() =>
                          setSelectedCategory((prev) => (prev === cat.slug ? null : cat.slug))
                        }
                        className={`px-3.5 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition-all cursor-pointer ${
                          selectedCategory === cat.slug
                            ? 'bg-blue-600/25 border border-blue-500/50 text-blue-300'
                            : 'bg-[#232631] border border-[#2a2d39] text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                        }`}
                      >
                        {cat.name}
                      </button>
                    ))}
                  </div>
                )}
              </div>

              {filteredGames.length > 0 ? (
                <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4">
                  {filteredGames.map((game) => (
                    <Link key={game.slug} href={`/games/${game.slug}`}>
                      <Card className="group overflow-hidden bg-transparent border-0 rounded-2xl hover:scale-105 transition-transform duration-300">
                        <div className="relative aspect-[3/4] rounded-2xl overflow-hidden bg-[#232631]">
                          {game.poster ? (
                            <img
                              src={game.poster}
                              alt={game.name}
                              className="w-full h-full object-cover"
                            />
                          ) : (
                            <div className="w-full h-full bg-gradient-to-br from-[#1e40af]/50 to-[#3b82f6]/50 flex items-center justify-center">
                              <span className="text-5xl">🎮</span>
                            </div>
                          )}
                          {/* Gradient overlay */}
                          <div className="absolute inset-0 bg-gradient-to-t from-[#1a1c23] via-transparent to-transparent" />
                          {typeof game.productsCount === 'number' && game.productsCount > 0 && (
                            <div className="absolute top-2.5 right-2.5 rounded-full bg-[#1a1c23]/80 backdrop-blur-sm border border-white/10 px-2 py-0.5 text-[10px] font-semibold text-slate-200 tabular-nums">
                              {game.productsCount} paket
                            </div>
                          )}
                        </div>
                        <div className="text-center mt-2">
                          <p className="text-sm font-medium text-white line-clamp-1">
                            {game.name}
                          </p>
                          <p className="text-[11px] text-[#8a8f9e] mt-0.5 line-clamp-1">
                            {game.currency}
                          </p>
                        </div>
                      </Card>
                    </Link>
                  ))}
                </div>
              ) : (
                <div className="bg-[#232631] border border-[#2a2d39] rounded-2xl py-14 px-6 text-center">
                  <div className="text-5xl mb-3">🔍</div>
                  <h3 className="text-lg font-bold text-white mb-1">
                    {isSearching
                      ? `Game "${searchQuery}" tidak ditemukan`
                      : 'Belum ada game pada kategori ini'}
                  </h3>
                  <p className="text-sm text-[#8a8f9e] mb-5">
                    Coba kata kunci lain atau pilih genre lainnya.
                  </p>
                  <div className="flex flex-wrap items-center justify-center gap-3">
                    <button
                      type="button"
                      onClick={() => {
                        setSearchQuery('');
                        setSelectedCategory(null);
                      }}
                      className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-sm font-semibold text-white hover:opacity-95 transition cursor-pointer"
                    >
                      Tampilkan Semua Game
                    </button>
                    {filteredVouchers.length > 0 && (
                      <button
                        type="button"
                        onClick={() => {
                          setActiveTab('voucher');
                          setSelectedCategory(null);
                        }}
                        className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full border border-blue-500/40 bg-blue-500/10 text-sm font-semibold text-blue-300 hover:bg-blue-500/20 transition cursor-pointer"
                      >
                        Lihat {filteredVouchers.length} Voucher &amp; Streaming Cocok
                      </button>
                    )}
                  </div>
                </div>
              )}
            </>
          )}

          {/* Tab: Voucher & Streaming */}
          {activeTab === 'voucher' && (
            <>
              <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                <div className="flex items-center gap-2.5">
                  {selectedCategory === 'tv-streaming' ? (
                    <Tv className="h-6 w-6 text-cyan-400" />
                  ) : (
                    <Ticket className="h-6 w-6 text-blue-400" />
                  )}
                  <h2 className="text-xl font-bold text-white">
                    {isSearching ? 'HASIL PENCARIAN VOUCHER & STREAMING' : 'KATALOG VOUCHER & TV STREAMING'}
                  </h2>
                  <span className="text-xs font-semibold text-blue-300 bg-blue-500/15 border border-blue-500/30 px-3 py-1 rounded-full tabular-nums">
                    {filteredVouchers.length} layanan
                  </span>
                </div>

                {voucherCategoryOptions.length > 0 && (
                  <div className="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0">
                    <button
                      type="button"
                      onClick={() => setSelectedCategory(null)}
                      className={`px-3.5 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition-all cursor-pointer ${
                        !selectedCategory
                          ? 'bg-blue-600/25 border border-blue-500/50 text-blue-300'
                          : 'bg-[#232631] border border-[#2a2d39] text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                      }`}
                    >
                      Semua Kategori
                    </button>
                    {voucherCategoryOptions.map((cat) => (
                      <button
                        type="button"
                        key={cat.slug}
                        onClick={() =>
                          setSelectedCategory((prev) => (prev === cat.slug ? null : cat.slug))
                        }
                        className={`px-3.5 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition-all cursor-pointer ${
                          selectedCategory === cat.slug
                            ? 'bg-blue-600/25 border border-blue-500/50 text-blue-300'
                            : 'bg-[#232631] border border-[#2a2d39] text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                        }`}
                      >
                        {cat.name}
                      </button>
                    ))}
                  </div>
                )}
              </div>

              {filteredVouchers.length > 0 ? (
                <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4">
                  {filteredVouchers.map((voucher) => (
                    <Link key={voucher.slug} href={`/games/${voucher.slug}`}>
                      <Card className="group overflow-hidden bg-transparent border-0 rounded-2xl hover:scale-105 transition-transform duration-300">
                        <div className="relative aspect-[3/4] rounded-2xl overflow-hidden bg-[#232631]">
                          <img
                            src={voucher.poster}
                            alt={voucher.name}
                            className="w-full h-full object-cover"
                          />
                          <div className="absolute inset-0 bg-gradient-to-t from-[#1a1c23] via-transparent to-transparent" />
                          {typeof voucher.productsCount === 'number' && voucher.productsCount > 0 && (
                            <div className="absolute top-2.5 right-2.5 rounded-full bg-[#1a1c23]/80 backdrop-blur-sm border border-white/10 px-2 py-0.5 text-[10px] font-semibold text-slate-200 tabular-nums">
                              {voucher.productsCount} paket
                            </div>
                          )}
                        </div>
                        <div className="text-center mt-2">
                          <p className="text-sm font-medium text-white line-clamp-1">
                            {voucher.name}
                          </p>
                          <p className="text-[11px] text-[#8a8f9e] mt-0.5 line-clamp-1">
                            {voucher.categoryName ?? voucher.currency}
                          </p>
                        </div>
                      </Card>
                    </Link>
                  ))}
                </div>
              ) : (
                <div className="bg-[#232631] border border-[#2a2d39] rounded-2xl py-14 px-6 text-center">
                  <Ticket className="h-12 w-12 text-blue-400/70 mx-auto mb-3" />
                  <h3 className="text-lg font-bold text-white mb-1">
                    {isSearching
                      ? `Layanan voucher "${searchQuery}" tidak ditemukan`
                      : 'Belum ada layanan Voucher & Streaming aktif pada kategori ini'}
                  </h3>
                  <p className="text-sm text-[#8a8f9e] mb-5">
                    Katalog Voucher &amp; TV Streaming mengikuti daftar layanan aktif dari Digiflazz secara otomatis.
                  </p>
                  <div className="flex flex-wrap items-center justify-center gap-3">
                    {isFiltering && (
                      <button
                        type="button"
                        onClick={() => {
                          setSearchQuery('');
                          setSelectedCategory(null);
                        }}
                        className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-sm font-semibold text-white hover:opacity-95 transition cursor-pointer"
                      >
                        Reset Filter Voucher
                      </button>
                    )}
                    <button
                      type="button"
                      onClick={() => {
                        setActiveTab('all');
                        setSelectedCategory(null);
                      }}
                      className="inline-flex items-center gap-2 px-5 py-2.5 rounded-full border border-[#2a2d39] bg-[#1a1c23] text-sm font-semibold text-slate-200 hover:text-white hover:border-blue-500/40 transition cursor-pointer"
                    >
                      Lihat Katalog Topup Game
                    </button>
                  </div>
                </div>
              )}
            </>
          )}
        </section>
        {/* Footer with Wave Divider */}
        <div className="relative">
          {/* Wave divider */}
          <svg viewBox="0 0 1200 120" preserveAspectRatio="none" className="w-full h-16 sm:h-20 -mb-1">
            <path
              d="M0,0 Q200,40 400,0 T800,0 T1200,0 L1200,120 L0,120 Z"
              fill="#11131a"
            />
          </svg>

          <footer className="bg-[#11131a] pt-8 text-slate-300 border-t border-[#232631]/40">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-10">
              <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-8 lg:gap-10">
                {/* Brand & Layanan Aktif 24/7 */}
                <div className="lg:col-span-4">
                  <div className="flex items-center gap-3 mb-4">
                    <img
                      src={TomSkyShopLogo}
                      alt="TomSkyShop"
                      className="h-11 w-11 rounded-xl object-cover ring-1 ring-white/10"
                    />
                    <div>
                      <h3 className="font-orbitron font-black text-xl text-white tracking-wide">
                        TOMSKYSHOP
                      </h3>
                      <p className="text-xs text-slate-400">Fast • Easy • Cheaper</p>
                    </div>
                  </div>

                  <p className="text-slate-400 text-sm leading-relaxed mb-5">
                    Tomskyshop adalah penyedia layanan top-up game paling lengkap, aman, dan murah di Indonesia dengan proses otomatis serta layanan pelanggan 24 jam.
                  </p>

                  <div className="inline-flex items-center gap-2.5 rounded-full border border-emerald-500/35 bg-emerald-500/10 px-4 py-1.5 text-sm font-medium text-emerald-400 mb-5">
                    <span className="h-2.5 w-2.5 rounded-full bg-emerald-400 animate-pulse" />
                    <span>Layanan Aktif 24/7</span>
                  </div>

                  <div className="space-y-2 text-sm text-slate-400">
                    <p className="flex items-center gap-2">
                      <Mail className="w-4 h-4 text-blue-400" />
                      <span>admin@tomskyshop.id</span>
                    </p>
                    <div className="pt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs">
                      <Link href="/games/mobile-legends" className="text-slate-400 hover:text-blue-400 transition-colors inline-flex items-center gap-1">
                        <ChevronRight className="w-3 h-3" /> Mobile Legends
                      </Link>
                      <Link href="/games/free-fire" className="text-slate-400 hover:text-blue-400 transition-colors inline-flex items-center gap-1">
                        <ChevronRight className="w-3 h-3" /> Free Fire
                      </Link>
                      <Link href="/games/pubg-mobile" className="text-slate-400 hover:text-blue-400 transition-colors inline-flex items-center gap-1">
                        <ChevronRight className="w-3 h-3" /> PUBG Mobile
                      </Link>
                      <Link href="/login" className="text-slate-400 hover:text-blue-400 transition-colors inline-flex items-center gap-1">
                        <ChevronRight className="w-3 h-3" /> Masuk
                      </Link>
                      <Link href="/register" className="text-slate-400 hover:text-blue-400 transition-colors inline-flex items-center gap-1">
                        <ChevronRight className="w-3 h-3" /> Daftar
                      </Link>
                    </div>
                  </div>
                </div>

                {/* KONTAK BANTUAN (WhatsApp CS, Instagram, Facebook) */}
                <div className="lg:col-span-4">
                  <h4 className="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">
                    Kontak Bantuan
                  </h4>
                  <div className="space-y-3">
                    {/* WhatsApp CS */}
                    <a
                      href="https://wa.me/6281284290477"
                      target="_blank"
                      rel="noopener noreferrer"
                      className="flex items-center gap-3.5 rounded-2xl border border-[#242938] bg-[#181b24] p-3.5 hover:border-emerald-500/50 hover:bg-[#1e222d] transition-all group"
                    >
                      <div className="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-[#25D366] text-white shadow-md shadow-emerald-500/20 group-hover:scale-105 transition-transform">
                        <svg viewBox="0 0 24 24" className="h-6 w-6 fill-current" aria-hidden="true">
                          <path d="M20.52 3.48A11.82 11.82 0 0 0 12.07 0C5.53 0 .2 5.32.2 11.87c0 2.09.55 4.13 1.59 5.93L0 24l6.37-1.67a11.84 11.84 0 0 0 5.7 1.45h.01c6.54 0 11.87-5.32 11.87-11.87 0-3.17-1.24-6.15-3.43-8.43ZM12.08 21.78h-.01a9.86 9.86 0 0 1-5.03-1.38l-.36-.21-3.78.99 1.01-3.68-.24-.38a9.85 9.85 0 0 1-1.51-5.25c0-5.45 4.44-9.88 9.91-9.88 2.64 0 5.13 1.03 7 2.9a9.82 9.82 0 0 1 2.9 6.99c0 5.45-4.44 9.9-9.89 9.9Zm5.42-7.41c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.16-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.39-1.48-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.22 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35Z" />
                        </svg>
                      </div>
                      <div className="min-w-0">
                        <div className="text-xs text-slate-400">WhatsApp CS</div>
                        <div className="text-sm sm:text-base font-bold text-white truncate">
                          +62 812-8429-0477
                        </div>
                      </div>
                    </a>

                    {/* Instagram */}
                    <a
                      href="https://www.instagram.com/mlbbid_storee/"
                      target="_blank"
                      rel="noopener noreferrer"
                      className="flex items-center gap-3.5 rounded-2xl border border-[#242938] bg-[#181b24] p-3.5 hover:border-pink-500/50 hover:bg-[#1e222d] transition-all group"
                    >
                      <div className="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-gradient-to-tr from-amber-400 via-pink-500 to-purple-600 text-white shadow-md shadow-pink-500/20 group-hover:scale-105 transition-transform">
                        <svg viewBox="0 0 24 24" className="h-6 w-6 fill-none stroke-current" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                          <rect width="20" height="20" x="2" y="2" rx="5" ry="5" />
                          <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z" />
                          <line x1="17.5" x2="17.51" y1="6.5" y2="6.5" />
                        </svg>
                      </div>
                      <div className="min-w-0">
                        <div className="text-xs text-slate-400">Instagram</div>
                        <div className="text-sm sm:text-base font-bold text-white truncate">
                          @mlbbid_storee
                        </div>
                      </div>
                    </a>

                    {/* Facebook */}
                    <a
                      href="https://www.facebook.com/search/top?q=Tomsky%20Shop"
                      target="_blank"
                      rel="noopener noreferrer"
                      className="flex items-center gap-3.5 rounded-2xl border border-[#242938] bg-[#181b24] p-3.5 hover:border-blue-500/50 hover:bg-[#1e222d] transition-all group"
                    >
                      <div className="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-[#1877F2] text-white shadow-md shadow-blue-500/20 group-hover:scale-105 transition-transform">
                        <svg viewBox="0 0 24 24" className="h-6 w-6 fill-current" aria-hidden="true">
                          <path d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073c0 6.026 4.388 11.021 10.125 11.927v-8.437H7.078v-3.49h3.047V9.412c0-3.026 1.792-4.697 4.533-4.697 1.312 0 2.686.235 2.686.235v2.971H15.83c-1.491 0-1.956.931-1.956 1.886v2.266h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.099 24 12.073Z" />
                        </svg>
                      </div>
                      <div className="min-w-0">
                        <div className="text-xs text-slate-400">Facebook</div>
                        <div className="text-sm sm:text-base font-bold text-white truncate">
                          Tomsky Shop
                        </div>
                      </div>
                    </a>
                  </div>
                </div>

                {/* KEUNGGULAN KAMI */}
                <div className="lg:col-span-4">
                  <h4 className="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">
                    Keunggulan Kami
                  </h4>
                  <ul className="space-y-3.5">
                    <li className="flex items-start gap-3">
                      <Zap className="h-5 w-5 text-amber-400 fill-amber-400 flex-shrink-0 mt-0.5" />
                      <div>
                        <div className="text-sm font-bold text-white">Proses Instan</div>
                        <div className="text-xs text-slate-400">Top-up langsung masuk ke akun game kamu</div>
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <Lock className="h-5 w-5 text-amber-400 flex-shrink-0 mt-0.5" />
                      <div>
                        <div className="text-sm font-bold text-white">100% Aman &amp; Terpercaya</div>
                        <div className="text-xs text-slate-400">Transaksi terenkripsi dan terverifikasi</div>
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <Wallet className="h-5 w-5 text-amber-400 flex-shrink-0 mt-0.5" />
                      <div>
                        <div className="text-sm font-bold text-white">Harga Terjangkau</div>
                        <div className="text-xs text-slate-400">Harga kompetitif dengan diskon spesial</div>
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <Gamepad2 className="h-5 w-5 text-slate-300 flex-shrink-0 mt-0.5" />
                      <div>
                        <div className="text-sm font-bold text-white">Multi Platform</div>
                        <div className="text-xs text-slate-400">Tersedia untuk berbagai game populer</div>
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <Phone className="h-5 w-5 text-slate-300 flex-shrink-0 mt-0.5" />
                      <div>
                        <div className="text-sm font-bold text-white">CS 24 Jam / 7 Hari</div>
                        <div className="text-xs text-slate-400">Siap membantu kapan pun kamu butuh</div>
                      </div>
                    </li>
                  </ul>
                </div>
              </div>

              {/* Copyright */}
              <div className="border-t border-[#232631] mt-10 pt-6 text-center text-slate-500 text-sm">
                <p>© 2026 TomSkyShop. All rights Reserved.</p>
              </div>
            </div>
          </footer>
        </div>

        {/* Floating WhatsApp CS Button */}
        <div className="fixed bottom-6 right-6 z-50">
          <a
            href="https://wa.me/6281284290477"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Hubungi WhatsApp CS +62 812-8429-0477"
            title="Chat WhatsApp CS (+62 812-8429-0477)"
            className="flex items-center justify-center w-14 h-14 bg-gradient-to-r from-[#25D366] to-[#128C7E] rounded-full shadow-lg shadow-green-500/30 hover:scale-110 transition-transform duration-300"
          >
            <svg viewBox="0 0 24 24" className="w-7 h-7 text-white fill-current" aria-hidden="true">
              <path d="M20.52 3.48A11.82 11.82 0 0 0 12.07 0C5.53 0 .2 5.32.2 11.87c0 2.09.55 4.13 1.59 5.93L0 24l6.37-1.67a11.84 11.84 0 0 0 5.7 1.45h.01c6.54 0 11.87-5.32 11.87-11.87 0-3.17-1.24-6.15-3.43-8.43ZM12.08 21.78h-.01a9.86 9.86 0 0 1-5.03-1.38l-.36-.21-3.78.99 1.01-3.68-.24-.38a9.85 9.85 0 0 1-1.51-5.25c0-5.45 4.44-9.88 9.91-9.88 2.64 0 5.13 1.03 7 2.9a9.82 9.82 0 0 1 2.9 6.99c0 5.45-4.44 9.9-9.89 9.9Zm5.42-7.41c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.16-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.39-1.48-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.22 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35Z" />
            </svg>
          </a>
        </div>
      </div>
    </AppLayout>
  );
}
