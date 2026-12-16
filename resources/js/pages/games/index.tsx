import { Head, usePage, Link } from '@inertiajs/react';
import { PageProps } from '@/types';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/components/ui/card';
import { matchesGameQuery, resolveGamePoster } from '@/lib/game-catalog';
import { Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Category {
  id: number;
  name: string;
  slug: string;
  icon: string | null;
}

interface Game {
  id: number;
  name: string;
  slug: string;
  description: string;
  image_url: string | null;
  category: {
    name: string;
    slug: string;
  } | null;
  products_count?: number;
}

type GamesIndexPageProps = PageProps<{
  games: Game[];
  categories: Category[];
}>;

function readInitialSearchFromUrl(url: string): string {
  const qIndex = url.indexOf('?');
  if (qIndex === -1) return '';
  const params = new URLSearchParams(url.slice(qIndex + 1));
  return params.get('search') ?? '';
}

export default function GamesIndex() {
  const page = usePage<GamesIndexPageProps>();
  const { games, categories } = page.props;
  const [selectedCategory, setSelectedCategory] = useState<string | null>(null);
  const [searchQuery, setSearchQuery] = useState<string>(() => readInitialSearchFromUrl(page.url));

  useEffect(() => {
    const urlSearch = readInitialSearchFromUrl(page.url);
    if (urlSearch !== '') {
      setSearchQuery(urlSearch);
    }
  }, [page.url]);

  const filteredGames = games.filter((game: Game) => {
    const matchesCategory = !selectedCategory || game.category?.slug === selectedCategory;
    const matchesSearch = matchesGameQuery(game, searchQuery);
    return matchesCategory && matchesSearch;
  });

  const isFiltering = Boolean(selectedCategory || searchQuery.trim());

  return (
    <AppLayout>
      <Head title="Semua Game - TomSkyShop" />

      <div className="min-h-screen bg-[#1a1c23]">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
          <div className="mb-12">
            <h1 className="text-4xl font-bold text-white font-orbitron mb-4">
              Daftar Game
            </h1>
            <p className="text-[#8a8f9e] text-lg">
              Pilih game favoritmu dan mulai top up sekarang
            </p>
          </div>

          <div className="flex flex-col lg:flex-row gap-8 mb-12">
            <div className="lg:w-64 flex-shrink-0">
              <div className="bg-[#232631] border border-[#2a2d39] rounded-2xl p-6 sticky top-20">
                <h3 className="text-lg font-bold text-white mb-4">Kategori</h3>

                <div className="space-y-2">
                  <button
                    type="button"
                    onClick={() => setSelectedCategory(null)}
                    className={`w-full text-left px-4 py-2 rounded-full transition-colors cursor-pointer ${
                      !selectedCategory
                        ? 'bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-white shadow-lg shadow-blue-500/30'
                        : 'text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                    }`}
                  >
                    Semua Game
                  </button>

                  {categories.map((category) => (
                    <button
                      type="button"
                      key={category.id}
                      onClick={() => setSelectedCategory(category.slug)}
                      className={`w-full text-left px-4 py-2 rounded-full transition-colors cursor-pointer ${
                        selectedCategory === category.slug
                          ? 'bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-white shadow-lg shadow-blue-500/30'
                          : 'text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39]'
                      }`}
                    >
                      {category.name}
                    </button>
                  ))}
                </div>
              </div>
            </div>

            <div className="flex-1">
              <div className="mb-6 space-y-3">
                <div className="relative">
                  <Search className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 h-5 w-5 text-[#8a8f9e]" />
                  <input
                    type="text"
                    placeholder="Cari game (contoh: Mobile Legends, FF, PUBG, Genshin)..."
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                    aria-label="Cari game"
                    className="w-full h-12 pl-12 pr-11 bg-[#232631] border border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 rounded-xl transition-all"
                  />
                  {searchQuery && (
                    <button
                      type="button"
                      onClick={() => setSearchQuery('')}
                      aria-label="Hapus kata kunci pencarian"
                      className="absolute right-3.5 top-1/2 -translate-y-1/2 p-1 rounded-full text-[#8a8f9e] hover:text-white hover:bg-[#2a2d39] transition-colors cursor-pointer"
                    >
                      <X className="h-4 w-4" />
                    </button>
                  )}
                </div>

                {isFiltering && (
                  <div className="flex items-center justify-between text-xs text-[#8a8f9e] px-1">
                    <span>
                      Menampilkan <strong className="text-white">{filteredGames.length}</strong> dari{' '}
                      <strong className="text-white">{games.length}</strong> game
                    </span>
                    <button
                      type="button"
                      onClick={() => {
                        setSearchQuery('');
                        setSelectedCategory(null);
                      }}
                      className="text-blue-400 hover:text-blue-300 font-medium cursor-pointer"
                    >
                      Reset Filter
                    </button>
                  </div>
                )}
              </div>

              <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                {filteredGames.map((game: Game) => {
                  const poster = resolveGamePoster(game.slug, game.name, game.image_url, game.category?.slug);

                  return (
                    <Link key={game.id} href={`/games/${game.slug}`}>
                      <Card className="group overflow-hidden bg-transparent border-0 hover:scale-105 transition-transform duration-300">
                        <div className="relative aspect-[3/4] rounded-2xl overflow-hidden bg-[#232631]">
                          {poster ? (
                            <img
                              src={poster}
                              alt={game.name}
                              className="w-full h-full object-cover"
                            />
                          ) : (
                            <div className="w-full h-full bg-gradient-to-br from-[#1e40af]/50 to-[#3b82f6]/50 flex items-center justify-center">
                              <span className="text-6xl">🎮</span>
                            </div>
                          )}
                          <div className="absolute inset-0 bg-gradient-to-t from-[#1a1c23] via-transparent to-transparent" />
                        </div>
                        <div className="text-center mt-2">
                          <h3 className="text-sm font-medium text-white">
                            {game.name}
                          </h3>
                        </div>
                      </Card>
                    </Link>
                  );
                })}
              </div>

              {filteredGames.length === 0 && (
                <div className="text-center py-16 bg-[#232631] border border-[#2a2d39] rounded-2xl px-6">
                  <div className="text-6xl mb-4">🔍</div>
                  <h3 className="text-xl font-bold text-white mb-2">Game Tidak Ditemukan</h3>
                  <p className="text-[#8a8f9e] mb-6">
                    Coba gunakan kata kunci lain atau reset filter kategori
                  </p>
                  {isFiltering && (
                    <button
                      type="button"
                      onClick={() => {
                        setSearchQuery('');
                        setSelectedCategory(null);
                      }}
                      className="inline-flex items-center px-5 py-2.5 rounded-full bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-sm font-semibold text-white hover:opacity-95 transition cursor-pointer"
                    >
                      Tampilkan Semua Game
                    </button>
                  )}
                </div>
              )}
            </div>
          </div>
        </div>
      </div>
    </AppLayout>
  );
}
