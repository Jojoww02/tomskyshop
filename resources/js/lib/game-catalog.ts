import CallOfDutyPoster from '../../assets/call_of_duty_poster.webp';
import FreeFirePoster from '../../assets/free_fire_poster.webp';
import GenshinImpactPoster from '../../assets/genshin_impact_poster.webp';
import HonorOfKingsPoster from '../../assets/honor_of_kings_poster.webp';
import LolPoster from '../../assets/lol_poster.webp';
import MobileLegendPoster from '../../assets/mobile_legend_poster.webp';
import PubgMobilePoster from '../../assets/pubg_mobile_poster.webp';
import ValorantPoster from '../../assets/valorant_poster.webp';

export interface SearchableGameItem {
    id?: number;
    name: string;
    slug: string;
    description?: string;
    image_url?: string | null;
    poster?: string | null;
    currency?: string;
    category?: {
        name: string;
        slug?: string;
    } | null;
    products_count?: number;
}

export interface CatalogGameEntry {
    id?: number;
    name: string;
    slug: string;
    poster: string | null;
    currency: string;
    categoryName?: string;
    categorySlug?: string;
    aliases: string[];
}

const DEFAULT_CATALOG_GAMES: CatalogGameEntry[] = [
    {
        name: 'Mobile Legends',
        slug: 'mobile-legends',
        poster: MobileLegendPoster,
        currency: 'Diamonds',
        categoryName: 'MOBA',
        categorySlug: 'moba',
        aliases: ['ml', 'mlbb', 'mobile legend', 'moonton', 'bang bang', 'wdp'],
    },
    {
        name: 'Free Fire',
        slug: 'free-fire',
        poster: FreeFirePoster,
        currency: 'Diamonds',
        categoryName: 'Battle Royale',
        categorySlug: 'battle-royale',
        aliases: ['ff', 'ff max', 'garena', 'booyah', 'epep'],
    },
    {
        name: 'Honor of Kings',
        slug: 'honor-of-kings',
        poster: HonorOfKingsPoster,
        currency: 'Tokens',
        categoryName: 'MOBA',
        categorySlug: 'moba',
        aliases: ['hok', 'honor', 'kings', 'token'],
    },
    {
        name: 'Genshin Impact',
        slug: 'genshin-impact',
        poster: GenshinImpactPoster,
        currency: 'Genesis Crystal',
        categoryName: 'RPG',
        categorySlug: 'rpg',
        aliases: ['gi', 'genshin', 'hoyoverse', 'mihoyo', 'welkin', 'genesis'],
    },
    {
        name: 'PUBG Mobile',
        slug: 'pubg-mobile',
        poster: PubgMobilePoster,
        currency: 'UC',
        categoryName: 'Battle Royale',
        categorySlug: 'battle-royale',
        aliases: ['pubg', 'pubgm', 'uc', 'royale pass', 'battlegrounds'],
    },
    {
        name: 'Valorant',
        slug: 'valorant',
        poster: ValorantPoster,
        currency: 'VP',
        categoryName: 'FPS',
        categorySlug: 'fps',
        aliases: ['valo', 'riot', 'vp', 'valorant points'],
    },
    {
        name: 'Call of Duty Mobile',
        slug: 'call-of-duty',
        poster: CallOfDutyPoster,
        currency: 'CP',
        categoryName: 'FPS',
        categorySlug: 'fps',
        aliases: ['cod', 'codm', 'cod mobile', 'call of duty', 'cp'],
    },
    {
        name: 'League of Legends',
        slug: 'league-of-legends',
        poster: LolPoster,
        currency: 'RP',
        categoryName: 'MOBA',
        categorySlug: 'moba',
        aliases: ['lol', 'wild rift', 'wr', 'lol wild rift', 'rp', 'wild cores'],
    },
];

export function resolveGamePoster(
    slug: string,
    name: string,
    imageUrl?: string | null,
): string | null {
    const s = slug.toLowerCase();
    const n = name.toLowerCase();

    if (s.includes('pubg') || n.includes('pubg')) return PubgMobilePoster;
    if (s.includes('call') || s.includes('duty') || s.includes('cod') || n.includes('call') || n.includes('duty')) {
        return CallOfDutyPoster;
    }
    if (s.includes('lol') || s.includes('league') || s.includes('wild-rift') || n.includes('lol') || n.includes('league')) {
        return LolPoster;
    }
    if (s.includes('free') || s.includes('fire') || n.includes('free') || n.includes('fire')) return FreeFirePoster;
    if (s.includes('genshin') || n.includes('genshin')) return GenshinImpactPoster;
    if (s.includes('valorant') || n.includes('valorant')) return ValorantPoster;
    if (s.includes('honor') || s.includes('kings') || n.includes('honor') || n.includes('kings')) {
        return HonorOfKingsPoster;
    }
    if (s.includes('mobile') || s.includes('legend') || n.includes('mobile') || n.includes('legend')) {
        return MobileLegendPoster;
    }

    return imageUrl ?? null;
}

export function resolveGameAliases(slug: string, name: string): string[] {
    const s = slug.toLowerCase();
    const n = name.toLowerCase();

    for (const preset of DEFAULT_CATALOG_GAMES) {
        const ps = preset.slug.toLowerCase();
        const pn = preset.name.toLowerCase();
        if (
            s === ps ||
            n === pn ||
            (ps.includes('call-of-duty') && (s.includes('cod') || n.includes('call of duty'))) ||
            (ps.includes('league-of-legends') && (s.includes('lol') || n.includes('league of legends')))
        ) {
            return preset.aliases;
        }
    }

    return [];
}

export function resolveGameCurrency(slug: string, name: string): string {
    const s = slug.toLowerCase();
    const n = name.toLowerCase();

    if (s.includes('pubg') || n.includes('pubg')) return 'UC';
    if (s.includes('genshin') || n.includes('genshin')) return 'Genesis Crystal';
    if (s.includes('valorant') || n.includes('valorant')) return 'VP';
    if (s.includes('honor') || n.includes('honor')) return 'Tokens';
    if (s.includes('call') || s.includes('cod') || n.includes('call of duty')) return 'CP';
    if (s.includes('lol') || s.includes('league') || n.includes('league of legends')) return 'Wild Cores / RP';
    if (s.includes('mobile') || s.includes('free') || n.includes('legend') || n.includes('free fire')) {
        return 'Diamonds';
    }

    return 'Top Up';
}

/**
 * Gabungkan daftar game dari database dengan fallback katalog bawaan agar poster, slug DB,
 * dan game baru yang ditambahkan Admin semuanya tampil dan dapat dicari tanpa link 404.
 */
export function buildCatalogGames(dbGames?: SearchableGameItem[] | null): CatalogGameEntry[] {
    if (!dbGames || dbGames.length === 0) {
        return DEFAULT_CATALOG_GAMES;
    }

    const matchedDefaultIndexes = new Set<number>();
    const fromDb: CatalogGameEntry[] = dbGames.map((g) => {
        const s = g.slug.toLowerCase();
        const n = g.name.toLowerCase();

        const presetIndex = DEFAULT_CATALOG_GAMES.findIndex((preset) => {
            const ps = preset.slug.toLowerCase();
            const pn = preset.name.toLowerCase();
            return (
                s === ps ||
                n === pn ||
                (ps === 'call-of-duty' && (s.includes('cod') || n.includes('call of duty'))) ||
                (ps === 'league-of-legends' && (s.includes('lol') || n.includes('league of legends')))
            );
        });

        if (presetIndex >= 0) {
            matchedDefaultIndexes.add(presetIndex);
        }

        const preset = presetIndex >= 0 ? DEFAULT_CATALOG_GAMES[presetIndex] : null;

        return {
            id: g.id,
            name: g.name,
            slug: g.slug,
            poster: resolveGamePoster(g.slug, g.name, g.image_url) ?? preset?.poster ?? null,
            currency: g.currency ?? preset?.currency ?? resolveGameCurrency(g.slug, g.name),
            categoryName: g.category?.name ?? preset?.categoryName,
            categorySlug: g.category?.slug ?? preset?.categorySlug,
            aliases: preset?.aliases ?? resolveGameAliases(g.slug, g.name),
        };
    });

    const remainingDefaults = DEFAULT_CATALOG_GAMES.filter((_, idx) => !matchedDefaultIndexes.has(idx));

    return [...fromDb, ...remainingDefaults];
}

export function matchesGameQuery(
    game: {
        name: string;
        slug: string;
        currency?: string;
        categoryName?: string;
        category?: { name: string; slug?: string } | null;
        aliases?: string[];
    },
    rawQuery: string,
): boolean {
    const query = rawQuery.toLowerCase().trim();
    if (!query) {
        return true;
    }

    const aliases = game.aliases ?? resolveGameAliases(game.slug, game.name);
    const haystacks = [
        game.name,
        game.slug.replace(/-/g, ' '),
        game.currency ?? '',
        game.categoryName ?? '',
        game.category?.name ?? '',
        ...aliases,
    ]
        .join(' ')
        .toLowerCase();

    const tokens = query.split(/\s+/).filter(Boolean);
    return tokens.every((token) => haystacks.includes(token));
}
