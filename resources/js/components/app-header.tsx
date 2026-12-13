import { Breadcrumbs } from '@/components/breadcrumbs';
import { Icon } from '@/components/icon';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { NavigationMenu, NavigationMenuItem, NavigationMenuList, navigationMenuTriggerStyle } from '@/components/ui/navigation-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { buildCatalogGames, matchesGameQuery, type SearchableGameItem } from '@/lib/game-catalog';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type NavItem, type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Gamepad2, History, LayoutGrid, Search, Wallet, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import AppLogo from './app-logo';

const adminNavItems: NavItem[] = [
  {
    title: 'Admin',
    url: '/admin',
    icon: LayoutGrid,
  },
  {
    title: 'Produk',
    url: '/admin/products',
  },
  {
    title: 'Orders',
    url: '/admin/orders',
  },
  {
    title: 'Kupon & Promo',
    url: '/admin/promos',
  },
  {
    title: 'Wallet & Deposit',
    url: '/admin/wallet',
  },
  {
    title: 'QRIS ShopeePay',
    url: '/admin/qris',
  },
];

const userNavItems: NavItem[] = [
  {
    title: 'Beranda',
    url: '/',
    icon: Gamepad2,
  },
  {
    title: 'Wallet & Gift Card',
    url: '/wallet',
    icon: Wallet,
  },
  {
    title: 'Riwayat',
    url: '/orders',
    icon: History,
  },
];

const activeItemStyles = 'text-white bg-slate-800';

interface AppHeaderProps {
  breadcrumbs?: BreadcrumbItem[];
}

export function AppHeader({ breadcrumbs = [] }: AppHeaderProps) {
  const page = usePage<SharedData & { searchableGames?: SearchableGameItem[] }>();
  const { auth, searchableGames } = page.props;
  const getInitials = useInitials();
  const user = auth?.user ?? null;
  const isAdmin = Boolean(user?.is_admin || user?.role === 'admin');

  const [query, setQuery] = useState('');
  const [isDropdownOpen, setIsDropdownOpen] = useState(false);
  const [isMobileSearchOpen, setIsMobileSearchOpen] = useState(false);
  const desktopSearchRef = useRef<HTMLDivElement>(null);
  const mobileSearchRef = useRef<HTMLDivElement>(null);

  const catalogGames = buildCatalogGames(searchableGames);
  const matchingGames = catalogGames.filter((game) => matchesGameQuery(game, query));

  useEffect(() => {
    const handleClickOutside = (event: MouseEvent) => {
      const target = event.target as Node;
      const insideDesktop = desktopSearchRef.current?.contains(target);
      const insideMobile = mobileSearchRef.current?.contains(target);
      if (!insideDesktop && !insideMobile) {
        setIsDropdownOpen(false);
      }
    };

    document.addEventListener('mousedown', handleClickOutside);
    return () => document.removeEventListener('mousedown', handleClickOutside);
  }, []);

  const handleSubmitSearch = (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = query.trim();
    setIsDropdownOpen(false);
    setIsMobileSearchOpen(false);

    if (trimmed && matchingGames.length === 1) {
      router.visit(`/games/${matchingGames[0].slug}`);
      return;
    }

    router.visit(trimmed ? `/?search=${encodeURIComponent(trimmed)}#katalog-game` : '/#katalog-game');
  };

  const renderDropdownResults = () => (
    <div className="absolute left-0 right-0 top-full mt-2 rounded-2xl border border-[#2a2d39] bg-[#232631] shadow-2xl shadow-black/60 overflow-hidden z-50">
      <div className="px-3.5 py-2 border-b border-[#2a2d39] flex items-center justify-between">
        <span className="text-[11px] font-semibold uppercase tracking-wider text-[#8a8f9e]">
          {query.trim() ? `Hasil Pencarian (${matchingGames.length})` : 'Daftar Game Populer'}
        </span>
        <Link
          href={query.trim() ? `/?search=${encodeURIComponent(query.trim())}#katalog-game` : '/#katalog-game'}
          onClick={() => {
            setIsDropdownOpen(false);
            setIsMobileSearchOpen(false);
          }}
          className="text-xs text-blue-400 hover:text-blue-300 font-medium inline-flex items-center gap-1"
        >
          Katalog Game
          <ArrowRight className="h-3 w-3" />
        </Link>
      </div>

      {matchingGames.length > 0 ? (
        <div className="max-h-80 overflow-y-auto py-1.5">
          {matchingGames.slice(0, 8).map((game) => (
            <Link
              key={game.slug}
              href={`/games/${game.slug}`}
              onClick={() => {
                setIsDropdownOpen(false);
                setIsMobileSearchOpen(false);
                setQuery('');
              }}
              className="flex items-center gap-3 px-3.5 py-2.5 hover:bg-[#2a2d39] transition-colors"
            >
              <div className="h-10 w-10 rounded-lg overflow-hidden bg-[#1a1c23] flex-shrink-0">
                {game.poster ? (
                  <img src={game.poster} alt={game.name} className="h-full w-full object-cover" />
                ) : (
                  <div className="h-full w-full flex items-center justify-center text-base">🎮</div>
                )}
              </div>
              <div className="min-w-0 flex-1">
                <div className="text-sm font-semibold text-white truncate">{game.name}</div>
                <div className="text-xs text-[#8a8f9e] truncate">
                  {game.currency}
                  {game.categoryName ? ` • ${game.categoryName}` : ''}
                </div>
              </div>
              <ArrowRight className="h-4 w-4 text-slate-500 flex-shrink-0" />
            </Link>
          ))}
        </div>
      ) : (
        <div className="px-4 py-6 text-center">
          <p className="text-sm font-medium text-white">Game tidak ditemukan</p>
          <p className="text-xs text-[#8a8f9e] mt-1">
            Tidak ada game dengan kata kunci &ldquo;{query}&rdquo;
          </p>
        </div>
      )}
    </div>
  );

  const visibleMainNavItems = user ? (isAdmin ? adminNavItems : userNavItems) : [];

  return (
    <>
      <div className="border-slate-800 border-b bg-[#1a1c23]/95 backdrop-blur-md sticky top-0 z-50">
        <div className="mx-auto flex h-16 items-center gap-3 px-4 md:max-w-7xl">
          <Link href={user && isAdmin ? '/admin' : '/'} prefetch className="flex items-center space-x-3 flex-shrink-0">
            <AppLogo />
          </Link>

          {/* Desktop Navigation */}
          {user && (
            <div className="ml-4 hidden h-full items-center space-x-2 lg:flex">
              <NavigationMenu className="flex h-full items-stretch">
                <NavigationMenuList className="flex h-full items-stretch space-x-1">
                  {visibleMainNavItems.map((item, index) => {
                    const isActive =
                      item.url === '/'
                        ? page.url === '/' || page.url.startsWith('/?') || page.url.startsWith('/#')
                        : page.url.startsWith(item.url);

                    return (
                      <NavigationMenuItem key={index} className="relative flex h-full items-center">
                        <Link
                          href={item.url}
                          className={cn(
                            navigationMenuTriggerStyle(),
                            isActive && activeItemStyles,
                            'h-9 cursor-pointer px-3.5 text-slate-200 hover:text-white hover:bg-slate-800',
                          )}
                        >
                          {item.icon && <Icon iconNode={item.icon} className="mr-2 h-4 w-4" />}
                          {item.title}
                        </Link>
                        {isActive && (
                          <div className="absolute bottom-0 left-0 h-0.5 w-full translate-y-px bg-gradient-to-r from-[#1e40af] to-[#3b82f6]"></div>
                        )}
                      </NavigationMenuItem>
                    );
                  })}
                </NavigationMenuList>
              </NavigationMenu>
            </div>
          )}

          <div className="ml-auto flex items-center gap-2.5 sm:gap-3">
            {/* Desktop / Tablet Game Quick Search */}
            {!isAdmin && (
              <div ref={desktopSearchRef} className="relative hidden sm:block w-52 md:w-72 lg:w-80">
                <form onSubmit={handleSubmitSearch}>
                  <Search className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-[#8a8f9e]" />
                  <input
                    type="text"
                    value={query}
                    onFocus={() => setIsDropdownOpen(true)}
                    onChange={(e) => {
                      setQuery(e.target.value);
                      setIsDropdownOpen(true);
                    }}
                    onKeyDown={(e) => {
                      if (e.key === 'Escape') {
                        setIsDropdownOpen(false);
                      }
                    }}
                    placeholder="Cari game..."
                    aria-label="Cari game"
                    className="h-9 w-full rounded-full bg-[#232631] border border-[#2a2d39] pl-10 pr-8 text-sm text-white placeholder:text-[#8a8f9e] focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition-all"
                  />
                  {query && (
                    <button
                      type="button"
                      onClick={() => {
                        setQuery('');
                        setIsDropdownOpen(true);
                      }}
                      aria-label="Bersihkan pencarian"
                      className="absolute right-2.5 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-[#8a8f9e] hover:text-white cursor-pointer"
                    >
                      <X className="h-3.5 w-3.5" />
                    </button>
                  )}
                </form>

                {isDropdownOpen && renderDropdownResults()}
              </div>
            )}

            {/* Mobile Search Toggle Button */}
            {!isAdmin && (
              <Button
                type="button"
                variant="ghost"
                onClick={() => {
                  setIsMobileSearchOpen((prev) => !prev);
                  setIsDropdownOpen(true);
                }}
                aria-label="Buka pencarian game"
                className="sm:hidden h-9 w-9 rounded-full p-0 text-slate-300 hover:text-white hover:bg-[#232631] cursor-pointer"
              >
                {isMobileSearchOpen ? <X className="h-4 w-4" /> : <Search className="h-4 w-4" />}
              </Button>
            )}

            {user && !isAdmin && (
              <Link
                href="/wallet"
                className="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-300 hover:bg-emerald-500/20 transition"
                title="Saldo Wallet Anda"
              >
                <Wallet className="h-3.5 w-3.5 text-emerald-400" />
                <span>
                  {new Intl.NumberFormat('id-ID', {
                    style: 'currency',
                    currency: 'IDR',
                    maximumFractionDigits: 0,
                  }).format(Number(auth?.buyer?.balance ?? 0))}
                </span>
              </Link>
            )}

            {user ? (
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button variant="ghost" className="h-10 w-10 rounded-full p-0">
                    <Avatar className="h-8 w-8 overflow-hidden rounded-full border-2 border-slate-700">
                      <AvatarImage src={user.avatar} alt={user.name} />
                      <AvatarFallback className="rounded-lg bg-gradient-to-br from-[#1e40af] to-[#3b82f6] text-white">
                        {getInitials(user.name)}
                      </AvatarFallback>
                    </Avatar>
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent className="w-56 border-slate-700 bg-slate-900" align="end">
                  <UserMenuContent user={user} />
                </DropdownMenuContent>
              </DropdownMenu>
            ) : (
              <div className="flex items-center gap-2 sm:gap-3">
                <Link href="/login">
                  <Button variant="ghost" className="h-9 px-3.5 sm:px-4 cursor-pointer text-slate-200 hover:text-white hover:bg-slate-800">
                    Masuk
                  </Button>
                </Link>
                <Link href="/register">
                  <Button className="h-9 px-4 sm:px-5 cursor-pointer bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-[#3b82f6] hover:to-[#60a5fa] text-white">
                    Daftar
                  </Button>
                </Link>
              </div>
            )}
          </div>
        </div>

        {/* Mobile Expandable Search Bar */}
        {!isAdmin && isMobileSearchOpen && (
          <div ref={mobileSearchRef} className="sm:hidden border-t border-slate-800 px-4 py-3 bg-[#1a1c23]">
            <div className="relative">
              <form onSubmit={handleSubmitSearch}>
                <Search className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-[#8a8f9e]" />
                <input
                  type="text"
                  autoFocus
                  value={query}
                  onFocus={() => setIsDropdownOpen(true)}
                  onChange={(e) => {
                    setQuery(e.target.value);
                    setIsDropdownOpen(true);
                  }}
                  placeholder="Cari game favoritmu..."
                  className="h-10 w-full rounded-full bg-[#232631] border border-[#2a2d39] pl-10 pr-9 text-sm text-white placeholder:text-[#8a8f9e] focus:outline-none focus:border-blue-500"
                />
                {query && (
                  <button
                    type="button"
                    onClick={() => setQuery('')}
                    className="absolute right-3 top-1/2 -translate-y-1/2 text-[#8a8f9e] hover:text-white"
                  >
                    <X className="h-4 w-4" />
                  </button>
                )}
              </form>
              {isDropdownOpen && renderDropdownResults()}
            </div>
          </div>
        )}
      </div>

      {breadcrumbs.length > 1 && (
        <div className="border-slate-800 border-b bg-[#1a1c23]/50">
          <div className="mx-auto flex h-12 w-full items-center justify-start px-4 text-slate-400 md:max-w-7xl">
            <Breadcrumbs breadcrumbs={breadcrumbs} />
          </div>
        </div>
      )}
    </>
  );
}
