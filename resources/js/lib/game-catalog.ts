import CallOfDutyPoster from '../../assets/call_of_duty_poster.webp';
import FreeFirePoster from '../../assets/free_fire_poster.webp';
import GenshinImpactPoster from '../../assets/genshin_impact_poster.webp';
import HonorOfKingsPoster from '../../assets/honor_of_kings_poster.webp';
import LolPoster from '../../assets/lol_poster.webp';
import MobileLegendPoster from '../../assets/mobile_legend_poster.webp';
import PubgMobilePoster from '../../assets/pubg_mobile_poster.webp';
import ValorantPoster from '../../assets/valorant_poster.webp';

import CallOfDutyBanner from '../../assets/call_of_duty_mobile.webp';
import FreeFireBanner from '../../assets/free_fire.webp';
import GenshinImpactBanner from '../../assets/genshin_impact.webp';
import HonorOfKingsBanner from '../../assets/honor_of_kings.webp';
import LolBanner from '../../assets/lol_image.webp';
import MobileLegendBanner from '../../assets/mobile_legend.webp';
import PubgMobileBanner from '../../assets/pubg_image.webp';
import ValorantBanner from '../../assets/valorant.webp';

export const VOUCHER_CATEGORY_SLUGS = ['voucher', 'aktivasi-voucher', 'tv-streaming'] as const;

export function isVoucherCategorySlug(categorySlug?: string | null): boolean {
    if (!categorySlug) return false;
    return (VOUCHER_CATEGORY_SLUGS as readonly string[]).includes(categorySlug.toLowerCase().trim());
}

export interface SearchableGameItem {
    id?: number;
    name: string;
    slug: string;
    description?: string;
    image_url?: string | null;
    poster?: string | null;
    currency?: string;
    catalog_group?: 'game' | 'voucher';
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
    poster: string;
    currency: string;
    catalogGroup: 'game' | 'voucher';
    categoryName?: string;
    categorySlug?: string;
    productsCount?: number;
    aliases: string[];
}

interface PresetMetadata {
    name: string;
    slug: string;
    poster: string | null;
    banner: string | null;
    currency: string;
    catalogGroup: 'game' | 'voucher';
    categoryName: string;
    categorySlug: string;
    aliases: string[];
}

const PRESET_SERVICES: PresetMetadata[] = [
    {
        name: 'Mobile Legends',
        slug: 'mobile-legends',
        poster: MobileLegendPoster,
        banner: MobileLegendBanner,
        currency: 'Diamonds',
        catalogGroup: 'game',
        categoryName: 'MOBA',
        categorySlug: 'moba',
        aliases: ['ml', 'mlbb', 'mobile legend', 'moonton', 'bang bang', 'wdp'],
    },
    {
        name: 'Free Fire',
        slug: 'free-fire',
        poster: FreeFirePoster,
        banner: FreeFireBanner,
        currency: 'Diamonds',
        catalogGroup: 'game',
        categoryName: 'Battle Royale',
        categorySlug: 'battle-royale',
        aliases: ['ff', 'ff max', 'garena', 'booyah', 'epep'],
    },
    {
        name: 'Honor of Kings',
        slug: 'honor-of-kings',
        poster: HonorOfKingsPoster,
        banner: HonorOfKingsBanner,
        currency: 'Tokens',
        catalogGroup: 'game',
        categoryName: 'MOBA',
        categorySlug: 'moba',
        aliases: ['hok', 'honor', 'kings', 'token'],
    },
    {
        name: 'Genshin Impact',
        slug: 'genshin-impact',
        poster: GenshinImpactPoster,
        banner: GenshinImpactBanner,
        currency: 'Genesis Crystal',
        catalogGroup: 'game',
        categoryName: 'RPG',
        categorySlug: 'rpg',
        aliases: ['gi', 'genshin', 'hoyoverse', 'mihoyo', 'welkin', 'genesis'],
    },
    {
        name: 'PUBG Mobile',
        slug: 'pubg-mobile',
        poster: PubgMobilePoster,
        banner: PubgMobileBanner,
        currency: 'UC',
        catalogGroup: 'game',
        categoryName: 'Battle Royale',
        categorySlug: 'battle-royale',
        aliases: ['pubg', 'pubgm', 'uc', 'royale pass', 'battlegrounds'],
    },
    {
        name: 'Call of Duty Mobile',
        slug: 'cod-mobile',
        poster: CallOfDutyPoster,
        banner: CallOfDutyBanner,
        currency: 'CP',
        catalogGroup: 'game',
        categoryName: 'FPS',
        categorySlug: 'fps',
        aliases: ['cod', 'codm', 'cod mobile', 'call of duty', 'cp'],
    },
    {
        name: 'Monster Hunter Outlanders',
        slug: 'monster-hunter-outlanders',
        poster: null,
        banner: null,
        currency: 'Crimson Crest Coin',
        catalogGroup: 'game',
        categoryName: 'RPG',
        categorySlug: 'rpg',
        aliases: ['mho', 'mh', 'monster hunter', 'outlanders', 'crimson', 'crest coin'],
    },
    {
        name: 'Valorant',
        slug: 'valorant',
        poster: ValorantPoster,
        banner: ValorantBanner,
        currency: 'VP',
        catalogGroup: 'game',
        categoryName: 'FPS',
        categorySlug: 'fps',
        aliases: ['valo', 'riot', 'vp', 'valorant points'],
    },
    {
        name: 'League of Legends Wild Rift',
        slug: 'lol-wild-rift',
        poster: LolPoster,
        banner: LolBanner,
        currency: 'Wild Cores / RP',
        catalogGroup: 'game',
        categoryName: 'MOBA',
        categorySlug: 'moba',
        aliases: ['lol', 'wild rift', 'wr', 'league of legends', 'rp', 'wild cores'],
    },
];

function escapeXml(raw: string): string {
    return raw
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&apos;');
}

function resolveBrandPalette(slug: string, name: string, categorySlug?: string | null) {
    const key = `${slug} ${name} ${categorySlug ?? ''}`.toLowerCase();

    if (key.includes('monster') || key.includes('hunter')) {
        return { bg1: '#1a0c10', bg2: '#7f1d1d', accent: '#f59e0b', sub: '#fde68a', badge: 'ACTION RPG' };
    }
    if (key.includes('telkomsel')) {
        return { bg1: '#1c0b10', bg2: '#b91c1c', accent: '#fb7185', sub: '#fecdd3', badge: 'VOUCHER DATA' };
    }
    if (key.includes('xl')) {
        return { bg1: '#0a152e', bg2: '#1d4ed8', accent: '#38bdf8', sub: '#bae6fd', badge: 'AKTIVASI VOUCHER' };
    }
    if (key.includes('k-vision') || key.includes('vision') || key.includes('tv')) {
        return { bg1: '#081c19', bg2: '#0f766e', accent: '#fbbf24', sub: '#99f6e4', badge: 'TV & STREAMING' };
    }
    if (key.includes('steam') || key.includes('playstation')) {
        return { bg1: '#0b132b', bg2: '#1e3a8a', accent: '#60a5fa', sub: '#bfdbfe', badge: 'GIFT VOUCHER' };
    }
    if (key.includes('google') || key.includes('garena')) {
        return { bg1: '#0d1f1a', bg2: '#047857', accent: '#34d399', sub: '#a7f3d0', badge: 'VOUCHER DIGITAL' };
    }
    if (key.includes('netflix') || key.includes('vidio') || key.includes('spotify')) {
        return { bg1: '#190b1e', bg2: '#7e22ce', accent: '#e879f9', sub: '#f5d0fe', badge: 'STREAMING' };
    }
    if (isVoucherCategorySlug(categorySlug)) {
        return { bg1: '#101829', bg2: '#1e40af', accent: '#38bdf8', sub: '#bae6fd', badge: 'VOUCHER' };
    }

    return { bg1: '#111827', bg2: '#1e3a8a', accent: '#60a5fa', sub: '#bfdbfe', badge: 'TOP UP GAME' };
}

function computeMonogram(name: string): string {
    const cleanWords = name
        .replace(/^(Aktivasi\s+Voucher|Voucher)\s+/i, '')
        .split(/[\s&/-]+/)
        .filter(Boolean);
    if (cleanWords.length === 0) return 'TS';
    if (cleanWords.length === 1) return cleanWords[0].slice(0, 3).toUpperCase();
    return cleanWords
        .slice(0, 3)
        .map((w) => w[0]?.toUpperCase() ?? '')
        .join('');
}

export function generateBrandPosterSvg(
    slug: string,
    name: string,
    categorySlug?: string | null,
): string {
    const pal = resolveBrandPalette(slug, name, categorySlug);
    const monogram = escapeXml(computeMonogram(name));
    const badge = escapeXml(pal.badge);

    // Pecah judul ke maksimal 2 baris agar proporsional di kartu 3:4
    const words = name.trim().split(/\s+/);
    let line1 = name.trim();
    let line2 = '';
    if (words.length >= 3 || name.length > 16) {
        const mid = Math.ceil(words.length / 2);
        line1 = words.slice(0, mid).join(' ');
        line2 = words.slice(mid).join(' ');
    }

    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 800" width="600" height="800">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="${pal.bg1}"/>
      <stop offset="55%" stop-color="${pal.bg2}"/>
      <stop offset="100%" stop-color="${pal.bg1}"/>
    </linearGradient>
    <linearGradient id="ring" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="${pal.accent}" stop-opacity="0.95"/>
      <stop offset="100%" stop-color="${pal.sub}" stop-opacity="0.25"/>
    </linearGradient>
  </defs>
  <rect width="600" height="800" fill="url(#bg)"/>
  <circle cx="490" cy="130" r="210" fill="${pal.accent}" fill-opacity="0.10"/>
  <circle cx="100" cy="650" r="240" fill="${pal.accent}" fill-opacity="0.08"/>
  <polygon points="300,155 435,233 435,389 300,467 165,389 165,233" fill="${pal.bg1}" fill-opacity="0.55" stroke="url(#ring)" stroke-width="5"/>
  <polygon points="300,183 410,247 410,375 300,439 190,375 190,247" fill="none" stroke="${pal.accent}" stroke-opacity="0.30" stroke-width="2"/>
  <text x="300" y="335" text-anchor="middle" fill="#ffffff" font-family="Orbitron, Inter, system-ui, sans-serif" font-size="84" font-weight="800" letter-spacing="4">${monogram}</text>
  <rect x="155" y="510" width="290" height="40" rx="20" fill="${pal.bg1}" fill-opacity="0.65" stroke="${pal.accent}" stroke-opacity="0.55" stroke-width="1.5"/>
  <text x="300" y="536" text-anchor="middle" fill="${pal.sub}" font-family="Inter, system-ui, sans-serif" font-size="18" font-weight="700" letter-spacing="2.5">${badge}</text>
  <text x="300" y="${line2 ? '615' : '635'}" text-anchor="middle" fill="#ffffff" font-family="Inter, system-ui, sans-serif" font-size="38" font-weight="800">${escapeXml(line1)}</text>
  ${line2 ? `<text x="300" y="663" text-anchor="middle" fill="#e2e8f0" font-family="Inter, system-ui, sans-serif" font-size="34" font-weight="700">${escapeXml(line2)}</text>` : ''}
</svg>`;

    return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
}

export function generateBrandBannerSvg(
    slug: string,
    name: string,
    categorySlug?: string | null,
): string {
    const pal = resolveBrandPalette(slug, name, categorySlug);
    const monogram = escapeXml(computeMonogram(name));
    const badge = escapeXml(pal.badge);

    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 520" width="1600" height="520">
  <defs>
    <linearGradient id="bbg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="${pal.bg1}"/>
      <stop offset="50%" stop-color="${pal.bg2}"/>
      <stop offset="100%" stop-color="#11131a"/>
    </linearGradient>
  </defs>
  <rect width="1600" height="520" fill="url(#bbg)"/>
  <circle cx="1320" cy="240" r="320" fill="${pal.accent}" fill-opacity="0.12"/>
  <circle cx="320" cy="90" r="240" fill="${pal.accent}" fill-opacity="0.07"/>
  <polygon points="1260,85 1390,160 1390,310 1260,385 1130,310 1130,160" fill="${pal.bg1}" fill-opacity="0.5" stroke="${pal.accent}" stroke-opacity="0.65" stroke-width="4"/>
  <text x="1260" y="256" text-anchor="middle" fill="#ffffff" fill-opacity="0.92" font-family="Orbitron, Inter, system-ui, sans-serif" font-size="72" font-weight="800" letter-spacing="4">${monogram}</text>
  <text x="1260" y="432" text-anchor="middle" fill="${pal.sub}" fill-opacity="0.8" font-family="Inter, system-ui, sans-serif" font-size="18" font-weight="700" letter-spacing="3">${badge}</text>
</svg>`;

    return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
}

function findPreset(slug: string, name: string): PresetMetadata | null {
    const s = slug.toLowerCase();
    const n = name.toLowerCase();

    for (const preset of PRESET_SERVICES) {
        const ps = preset.slug.toLowerCase();
        const pn = preset.name.toLowerCase();
        if (
            s === ps ||
            n === pn ||
            (ps === 'cod-mobile' && (s === 'call-of-duty' || s.includes('cod') || n.includes('call of duty'))) ||
            (ps === 'lol-wild-rift' && (s === 'league-of-legends' || s.includes('lol') || n.includes('league of legends')))
        ) {
            return preset;
        }
    }

    return null;
}

export function resolveGamePoster(
    slug: string,
    name: string,
    imageUrl?: string | null,
    categorySlug?: string | null,
): string {
    if (imageUrl) {
        return imageUrl;
    }

    const s = slug.toLowerCase();
    const n = name.toLowerCase();

    if (s.includes('pubg') || n.includes('pubg')) return PubgMobilePoster;
    if (s.includes('call') || s.includes('duty') || s.includes('cod') || n.includes('call') || n.includes('duty')) {
        return CallOfDutyPoster;
    }
    if (s.includes('lol') || s.includes('league') || s.includes('wild-rift') || n.includes('lol') || n.includes('league')) {
        return LolPoster;
    }
    if (s.includes('free-fire') || n.includes('free fire')) return FreeFirePoster;
    if (s.includes('genshin') || n.includes('genshin')) return GenshinImpactPoster;
    if (s.includes('valorant') || n.includes('valorant')) return ValorantPoster;
    if (s.includes('honor') || s.includes('kings') || n.includes('honor') || n.includes('kings')) {
        return HonorOfKingsPoster;
    }
    if (s.includes('mobile-legend') || n.includes('mobile legend')) {
        return MobileLegendPoster;
    }

    return generateBrandPosterSvg(slug, name, categorySlug);
}

export function resolveGameBanner(
    slug: string,
    name: string,
    bannerUrl?: string | null,
    categorySlug?: string | null,
): string {
    if (bannerUrl) {
        return bannerUrl;
    }

    const s = slug.toLowerCase();
    const n = name.toLowerCase();

    if (s.includes('pubg') || n.includes('pubg')) return PubgMobileBanner;
    if (s.includes('call') || s.includes('duty') || s.includes('cod') || n.includes('call') || n.includes('duty')) {
        return CallOfDutyBanner;
    }
    if (s.includes('lol') || s.includes('league') || s.includes('wild-rift') || n.includes('lol') || n.includes('league')) {
        return LolBanner;
    }
    if (s.includes('free-fire') || n.includes('free fire')) return FreeFireBanner;
    if (s.includes('genshin') || n.includes('genshin')) return GenshinImpactBanner;
    if (s.includes('valorant') || n.includes('valorant')) return ValorantBanner;
    if (s.includes('honor') || s.includes('kings') || n.includes('honor') || n.includes('kings')) {
        return HonorOfKingsBanner;
    }
    if (s.includes('mobile-legend') || n.includes('mobile legend')) {
        return MobileLegendBanner;
    }

    return generateBrandBannerSvg(slug, name, categorySlug);
}

export function resolveGameAliases(slug: string, name: string, categorySlug?: string | null): string[] {
    const preset = findPreset(slug, name);
    if (preset) {
        return preset.aliases;
    }

    const s = slug.toLowerCase();
    const n = name.toLowerCase();
    const extra: string[] = [];

    if (s.includes('telkomsel') || n.includes('telkomsel')) extra.push('tsel', 'simpati', 'voucher telkomsel', 'kuota');
    if (s.includes('xl') || n.includes('xl')) extra.push('xl axiata', 'hotrod', 'xtra combo', 'aktivasi');
    if (s.includes('k-vision') || n.includes('k-vision')) extra.push('kvision', 'gol', 'cling', 'tv', 'parabola');
    if (isVoucherCategorySlug(categorySlug)) extra.push('voucher', 'streaming');

    return extra;
}

export function resolveGameCurrency(slug: string, name: string, categorySlug?: string | null): string {
    const s = slug.toLowerCase();
    const n = name.toLowerCase();
    const cat = (categorySlug ?? '').toLowerCase();

    if (cat === 'aktivasi-voucher' || s.startsWith('aktivasi-voucher')) return 'Aktivasi Voucher';
    if (cat === 'tv-streaming' || s.includes('k-vision')) return 'Paket TV & Streaming';
    if (cat === 'voucher' || s.startsWith('voucher-')) return 'Kode Voucher';

    if (s.includes('monster-hunter') || n.includes('monster hunter')) return 'Crimson Crest Coin';
    if (s.includes('pubg') || n.includes('pubg')) return 'UC';
    if (s.includes('genshin') || n.includes('genshin')) return 'Genesis Crystal';
    if (s.includes('valorant') || n.includes('valorant')) return 'VP';
    if (s.includes('honor') || n.includes('honor')) return 'Tokens';
    if (s.includes('call') || s.includes('cod') || n.includes('call of duty')) return 'CP';
    if (s.includes('lol') || s.includes('league') || n.includes('league of legends')) return 'Wild Cores / RP';
    if (s.includes('mobile-legend') || s.includes('free-fire') || n.includes('legend') || n.includes('free fire')) {
        return 'Diamonds';
    }

    return 'Top Up Instan';
}

/**
 * Bangun daftar layanan katalog berdasarkan data aktif dari database (sinkron dengan Digiflazz).
 * Hanya menggunakan preset bawaan apabila prop dbGames tidak dikirim sama sekali (null/undefined).
 */
export function buildCatalogGames(dbGames?: SearchableGameItem[] | null): CatalogGameEntry[] {
    if (dbGames === undefined || dbGames === null) {
        return PRESET_SERVICES.map((p) => ({
            name: p.name,
            slug: p.slug,
            poster: p.poster ?? generateBrandPosterSvg(p.slug, p.name, p.categorySlug),
            currency: p.currency,
            catalogGroup: p.catalogGroup,
            categoryName: p.categoryName,
            categorySlug: p.categorySlug,
            aliases: p.aliases,
        }));
    }

    return dbGames.map((g) => {
        const preset = findPreset(g.slug, g.name);
        const catSlug = g.category?.slug ?? preset?.categorySlug;
        const catName = g.category?.name ?? preset?.categoryName;
        const catalogGroup: 'game' | 'voucher' =
            g.catalog_group ?? (isVoucherCategorySlug(catSlug) ? 'voucher' : preset?.catalogGroup ?? 'game');

        return {
            id: g.id,
            name: g.name,
            slug: g.slug,
            poster: g.poster ?? resolveGamePoster(g.slug, g.name, g.image_url, catSlug),
            currency: g.currency ?? preset?.currency ?? resolveGameCurrency(g.slug, g.name, catSlug),
            catalogGroup,
            categoryName: catName,
            categorySlug: catSlug,
            productsCount: g.products_count,
            aliases: resolveGameAliases(g.slug, g.name, catSlug),
        };
    });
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

    const aliases = game.aliases ?? resolveGameAliases(game.slug, game.name, game.category?.slug);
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
