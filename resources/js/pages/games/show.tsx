import { Head, usePage, Link, router } from '@inertiajs/react';
import { PageProps } from '@/types';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import axios from 'axios';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
  AlertCircle,
  ArrowDown,
  ArrowLeft,
  Building2,
  CheckCircle2,
  CreditCard,
  Crown,
  Gem,
  Layers,
  Loader2,
  LogIn,
  Minus,
  Phone,
  Plus,
  QrCode,
  Search,
  ShoppingBag,
  ShoppingCart,
  Tag,
  Ticket,
  Tv,
  Wallet,
  X,
} from 'lucide-react';
import { isVoucherCategorySlug, resolveGameBanner } from '@/lib/game-catalog';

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
  image_url?: string | null;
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

interface ManualAccountOption {
  bank: string;
  label?: string;
  account_number: string;
  account_name: string;
}

interface BuyerWalletInfo {
  id: number;
  balance: number;
  phone?: string | null;
  status: string;
  membership_tier?: string;
}

interface InitialOrderPrefill {
  product_id?: number | null;
  target_user_id?: string | null;
  verified_nickname?: string | null;
  quantity?: number;
  discount_code?: string | null;
}

interface SavedOrderDraft {
  productId: number | null;
  targetUserId: string;
  targetZoneId: string;
  verifiedNickname: string | null;
  verifiedTargetKey: string;
  quantity: number;
  paymentMethod: string;
  manualBank: string;
  senderName: string;
  buyerPhone: string;
  promoCode: string;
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
  if (rawType === 'voucher' || rawType === 'aktivasi_voucher' || rawType === 'paket_tv') {
    return false;
  }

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
    crimson_crest_coin: 'Crimson Crest Coin',
    vp: 'VP',
    tokens: 'Tokens',
    cp: 'CP',
    rp: 'RP',
    wild_cores: 'Wild Cores',
    shells: 'Shells',
    robux: 'Robux',
    coins: 'Coins',
    cash: 'Cash',
    voucher: 'Voucher',
    aktivasi_voucher: 'Aktivasi Voucher',
    paket_tv: 'Paket TV',
    topup: 'Paket',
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

function formatRupiah(value: number): string {
  return `Rp ${Math.round(value).toLocaleString('id-ID')}`;
}

function parseMobileLegendsTarget(raw: string): { userId: string; zoneId: string } {
  const trimmed = raw.trim();
  const match = trimmed.match(/^(\d+)\s*\((\d+)\)$/);
  if (match) {
    return { userId: match[1], zoneId: match[2] };
  }
  const parts = trimmed.split(/\s+/);
  if (parts.length >= 2) {
    return {
      userId: parts[0].replace(/\D+/g, ''),
      zoneId: parts[1].replace(/\D+/g, ''),
    };
  }
  return { userId: trimmed.replace(/\D+/g, ''), zoneId: '' };
}

const GENSHIN_SERVERS = [
  { code: 'os_asia', label: 'Asia (os_asia)' },
  { code: 'os_usa', label: 'America (os_usa)' },
  { code: 'os_euro', label: 'Europe (os_euro)' },
  { code: 'os_cht', label: 'TW, HK, MO (os_cht)' },
] as const;

function parseGenshinTarget(raw: string): { userId: string; server: string } {
  const trimmed = raw.trim();
  if (trimmed.includes('|')) {
    const [uid, srv] = trimmed.split('|', 2);
    const normSrv = (srv ?? '').trim().toLowerCase();
    const matched = GENSHIN_SERVERS.find((s) => s.code === normSrv)?.code ?? 'os_asia';
    return { userId: (uid ?? '').replace(/\D+/g, ''), server: matched };
  }
  const paren = trimmed.match(/^(\d+)\s*\(([^)]+)\)$/);
  if (paren) {
    const normSrv = paren[2].trim().toLowerCase();
    const matched = GENSHIN_SERVERS.find((s) => s.code === normSrv)?.code ?? 'os_asia';
    return { userId: paren[1], server: matched };
  }
  return { userId: trimmed.replace(/\D+/g, ''), server: 'os_asia' };
}

function resolveCatalogLabels(
  gameSlug: string,
  regularItems: Product[],
  categorySlug?: string | null,
  catalogGroup?: 'game' | 'voucher',
) {
  const slug = gameSlug.toLowerCase();
  const cat = (categorySlug ?? '').toLowerCase();
  const sampleType = (regularItems[0]?.package_type ?? '').toLowerCase().trim();

  if (catalogGroup === 'voucher' || isVoucherCategorySlug(cat)) {
    if (cat === 'aktivasi-voucher' || slug.startsWith('aktivasi-voucher')) {
      return {
        regularButton: 'Paket Aktivasi',
        regularSection: 'Pilihan Paket Aktivasi Voucher',
        passButton: 'Paket Lainnya',
        passSection: 'Paket Lainnya',
      };
    }
    if (cat === 'tv-streaming' || sampleType === 'paket_tv') {
      return {
        regularButton: 'Paket TV & Streaming',
        regularSection: 'Pilihan Paket TV & Streaming',
        passButton: 'Paket Langganan',
        passSection: 'Paket Langganan',
      };
    }
    return {
      regularButton: 'Nominal Voucher',
      regularSection: 'Pilihan Nominal Voucher',
      passButton: 'Paket Lainnya',
      passSection: 'Paket Lainnya',
    };
  }

  if (slug.includes('monster-hunter') || sampleType === 'crimson_crest_coin') {
    return {
      regularButton: 'Crimson Crest Coin',
      regularSection: 'Paket Crimson Crest Coin',
      passButton: 'Pass & Bundle',
      passSection: 'Pass & Bundle',
    };
  }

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

type TargetInputMode = 'mlbb' | 'genshin' | 'voucher' | 'aktivasi_voucher' | 'tv' | 'default';

interface Game {
  id: number;
  name: string;
  slug: string;
  description: string;
  image_url: string | null;
  banner_url: string | null;
  has_check_sku?: boolean;
  requires_account_check?: boolean;
  catalog_group?: 'game' | 'voucher';
  target_input_mode?: TargetInputMode;
  category: {
    name: string;
    slug?: string;
  } | null;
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

type GameShowPageProps = PageProps<{
  game: Game;
  products: Product[];
  paymentMethods?: PaymentMethodOption[];
  manualAccounts?: ManualAccountOption[];
  buyerWallet?: BuyerWalletInfo | null;
  initialOrder?: InitialOrderPrefill | null;
}>;

export default function GameShow() {
  const {
    game,
    products,
    paymentMethods = [],
    manualAccounts = [],
    buyerWallet = null,
    initialOrder = null,
    auth,
  } = usePage<GameShowPageProps>().props;

  const isAuthenticated = Boolean(auth?.user);
  const isVoucherCatalog =
    game.catalog_group === 'voucher' || isVoucherCategorySlug(game.category?.slug);
  const targetInputMode: TargetInputMode =
    game.target_input_mode ??
    (game.slug === 'mobile-legends'
      ? 'mlbb'
      : game.slug === 'genshin-impact'
        ? 'genshin'
        : isVoucherCatalog
          ? 'voucher'
          : 'default');
  const isMobileLegends = targetInputMode === 'mlbb';
  const isGenshinImpact = targetInputMode === 'genshin';
  const mustVerifyAccount = Boolean(game.requires_account_check);
  const draftStorageKey = `tomskyshop:order_draft:${game.slug}`;
  const defaultVoucherPhone =
    buyerWallet?.phone ?? ((auth?.user?.phone as string | undefined) ?? '');

  const prefilledTarget = useMemo(() => {
    const raw = initialOrder?.target_user_id ?? '';
    if (!raw) {
      if (targetInputMode === 'genshin') {
        return { userId: '', zoneId: 'os_asia' };
      }
      if (targetInputMode === 'voucher' && defaultVoucherPhone) {
        return { userId: defaultVoucherPhone, zoneId: '' };
      }
      return { userId: '', zoneId: '' };
    }
    if (targetInputMode === 'mlbb') return parseMobileLegendsTarget(raw);
    if (targetInputMode === 'genshin') {
      const parsed = parseGenshinTarget(raw);
      return { userId: parsed.userId, zoneId: parsed.server };
    }
    return { userId: raw, zoneId: '' };
  }, [initialOrder?.target_user_id, targetInputMode, defaultVoucherPhone]);

  const [selectedProduct, setSelectedProduct] = useState<Product | null>(() => {
    if (initialOrder?.product_id) {
      return products.find((p) => p.id === initialOrder.product_id) ?? null;
    }
    return null;
  });
  const [quantity, setQuantity] = useState<number>(() =>
    Math.max(1, Math.min(10, Number(initialOrder?.quantity ?? 1) || 1)),
  );
  const [catalogFilter, setCatalogFilter] = useState<CatalogFilter>('all');

  const [targetUserId, setTargetUserId] = useState<string>(prefilledTarget.userId);
  const [targetZoneId, setTargetZoneId] = useState<string>(prefilledTarget.zoneId);
  const [checkState, setCheckState] = useState<AccountCheckState>(() =>
    initialOrder?.verified_nickname && initialOrder?.target_user_id ? 'verified' : 'idle',
  );
  const [verifiedNickname, setVerifiedNickname] = useState<string | null>(
    () => initialOrder?.verified_nickname ?? null,
  );
  const [verifiedTargetKey, setVerifiedTargetKey] = useState<string>(() =>
    initialOrder?.verified_nickname && initialOrder?.target_user_id ? initialOrder.target_user_id : '',
  );
  const [checkMessage, setCheckMessage] = useState<string | null>(null);
  const checkingLockRef = useRef(false);

  const [promoCodeInput, setPromoCodeInput] = useState<string>(() => initialOrder?.discount_code ?? '');
  const [checkingPromo, setCheckingPromo] = useState(false);
  const [appliedPromo, setAppliedPromo] = useState<AppliedPromoPreview | null>(null);
  const [promoError, setPromoError] = useState<string | null>(null);

  const walletBalance = Number(buyerWallet?.balance ?? 0);
  const pickRecommendedPayment = (payableAmount: number): string => {
    if (isAuthenticated) {
      const walletMethod = paymentMethods.find((m) => m.code === 'wallet');
      if (walletMethod && walletBalance >= payableAmount && payableAmount > 0) {
        return walletMethod.code;
      }
    }
    return (
      paymentMethods.find((m) => m.code === 'qris')?.code ??
      paymentMethods.find((m) => m.code !== 'wallet')?.code ??
      paymentMethods[0]?.code ??
      ''
    );
  };

  const [paymentMethod, setPaymentMethod] = useState<string>(() =>
    pickRecommendedPayment(selectedProduct ? selectedProduct.price : 0),
  );
  const userPickedPaymentRef = useRef(false);
  const [manualBank, setManualBank] = useState<string>(() => manualAccounts[0]?.bank ?? 'BCA');
  const [senderName, setSenderName] = useState<string>('');
  const [buyerPhone, setBuyerPhone] = useState<string>(
    () => buyerWallet?.phone ?? (auth?.user?.phone as string | undefined) ?? '',
  );

  const [submittingOrder, setSubmittingOrder] = useState(false);
  const [orderErrors, setOrderErrors] = useState<Record<string, string>>({});
  const [orderPanelVisible, setOrderPanelVisible] = useState(false);
  const orderPanelRef = useRef<HTMLDivElement | null>(null);

  const resolvedTargetId = isMobileLegends
    ? targetUserId.trim() && targetZoneId.trim()
      ? `${targetUserId.trim()} (${targetZoneId.trim()})`
      : ''
    : isGenshinImpact
      ? targetUserId.trim()
        ? `${targetUserId.trim()}|${targetZoneId.trim() || 'os_asia'}`
        : ''
      : targetUserId.trim();

  const isAccountVerified =
    checkState === 'verified' && verifiedTargetKey !== '' && verifiedTargetKey === resolvedTargetId;

  const maxAllowedQty = useMemo(() => {
    if (!selectedProduct) return 10;
    if (selectedProduct.stock === -1) return 10;
    return Math.max(1, Math.min(10, selectedProduct.stock));
  }, [selectedProduct]);

  const unitPrice = selectedProduct ? Math.round(selectedProduct.price) : 0;
  const regularUnitPrice = selectedProduct
    ? Math.round(selectedProduct.regular_price ?? selectedProduct.price)
    : 0;
  const subtotalBeforeCoupon = unitPrice * quantity;
  const membershipSavingsTotal = selectedProduct
    ? Math.max(0, Math.round(selectedProduct.membership_savings ?? regularUnitPrice - unitPrice) * quantity)
    : 0;
  const couponDiscount = appliedPromo ? Math.min(subtotalBeforeCoupon, appliedPromo.discount_amount) : 0;
  const estimatedTotal = Math.max(0, subtotalBeforeCoupon - couponDiscount);

  const walletInsufficient =
    paymentMethod === 'wallet' && (!isAuthenticated || (selectedProduct !== null && walletBalance < estimatedTotal));
  const hasEnoughStock = selectedProduct
    ? selectedProduct.in_stock && (selectedProduct.stock === -1 || selectedProduct.stock >= quantity)
    : false;

  const selectedManualAccount =
    manualAccounts.find((a) => a.bank === manualBank) ?? manualAccounts[0] ?? null;

  const revalidatePromoSilently = async (code: string, product: Product, nextQty: number) => {
    const cleanCode = code.trim().toUpperCase();
    if (!cleanCode) return;

    setCheckingPromo(true);
    setPromoError(null);

    try {
      const { data } = await axios.post(
        '/games/validate-promo',
        {
          code: cleanCode,
          product_id: product.id,
          quantity: nextQty,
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
          subtotal: Number(data.subtotal ?? product.price * nextQty),
          discount_amount: Number(data.discount_amount ?? 0),
          final_amount: Number(data.final_amount ?? product.price * nextQty),
          message: String(data.message ?? `Kupon ${data.code} berhasil dipasang.`),
        });
        setPromoCodeInput(String(data.code));
        setPromoError(null);
      } else {
        setAppliedPromo(null);
        setPromoError(String(data.message ?? 'Kode kupon tidak berlaku untuk nominal ini.'));
      }
    } catch (err: unknown) {
      setAppliedPromo(null);
      if (axios.isAxiosError(err)) {
        setPromoError(
          (err.response?.data as { message?: string } | undefined)?.message ??
            'Kode kupon tidak dapat digunakan pada paket ini.',
        );
      }
    } finally {
      setCheckingPromo(false);
    }
  };

  // Pulihkan draft pesanan bila user baru selesai login, atau validasi promo dari query string
  useEffect(() => {
    try {
      const rawDraft = window.sessionStorage.getItem(draftStorageKey);
      if (rawDraft) {
        window.sessionStorage.removeItem(draftStorageKey);
        const draft = JSON.parse(rawDraft) as Partial<SavedOrderDraft>;
        const restoredProduct = draft.productId
          ? products.find((p) => p.id === draft.productId) ?? selectedProduct
          : selectedProduct;
        const restoredQty = Math.max(1, Math.min(10, Number(draft.quantity ?? 1) || 1));

        if (restoredProduct) {
          setSelectedProduct(restoredProduct);
        }
        setQuantity(restoredQty);
        if (typeof draft.targetUserId === 'string') setTargetUserId(draft.targetUserId);
        if (typeof draft.targetZoneId === 'string') setTargetZoneId(draft.targetZoneId);
        if (draft.verifiedNickname && draft.verifiedTargetKey) {
          setVerifiedNickname(draft.verifiedNickname);
          setVerifiedTargetKey(draft.verifiedTargetKey);
          setCheckState('verified');
        }
        if (draft.paymentMethod && paymentMethods.some((m) => m.code === draft.paymentMethod)) {
          setPaymentMethod(draft.paymentMethod);
          userPickedPaymentRef.current = true;
        }
        if (draft.manualBank) setManualBank(draft.manualBank);
        if (draft.senderName) setSenderName(draft.senderName);
        if (draft.buyerPhone) setBuyerPhone(draft.buyerPhone);
        if (draft.promoCode) {
          setPromoCodeInput(draft.promoCode);
          if (restoredProduct) {
            void revalidatePromoSilently(draft.promoCode, restoredProduct, restoredQty);
          }
        }
        return;
      }
    } catch {
      // Abaikan bila sessionStorage tidak tersedia
    }

    if (initialOrder?.discount_code && selectedProduct) {
      void revalidatePromoSilently(initialOrder.discount_code, selectedProduct, quantity);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Sesuaikan rekomendasi metode pembayaran otomatis bila user belum memilih secara manual
  useEffect(() => {
    if (userPickedPaymentRef.current || paymentMethods.length === 0) return;
    const recommended = pickRecommendedPayment(estimatedTotal);
    if (recommended && recommended !== paymentMethod) {
      setPaymentMethod(recommended);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [estimatedTotal, isAuthenticated, walletBalance]);

  // Pantau visibilitas panel pembayaran untuk tombol pintas mobile
  useEffect(() => {
    const node = orderPanelRef.current;
    if (!node || typeof IntersectionObserver === 'undefined') return;

    const observer = new IntersectionObserver(
      (entries) => {
        const entry = entries[0];
        if (entry) {
          setOrderPanelVisible(entry.isIntersecting);
        }
      },
      { threshold: 0.15 },
    );

    observer.observe(node);
    return () => observer.disconnect();
  }, []);

  const resetVerification = () => {
    checkingLockRef.current = false;
    if (checkState !== 'idle' || verifiedNickname !== null || checkMessage !== null) {
      setCheckState('idle');
      setVerifiedNickname(null);
      setVerifiedTargetKey('');
      setCheckMessage(null);
    }
  };

  const handleSelectProduct = (product: Product) => {
    const nextMaxQty = product.stock === -1 ? 10 : Math.max(1, Math.min(10, product.stock));
    const nextQty = Math.min(quantity, nextMaxQty);
    setSelectedProduct(product);
    setQuantity(nextQty);
    setOrderErrors({});

    if (appliedPromo && selectedProduct?.id !== product.id) {
      void revalidatePromoSilently(appliedPromo.code, product, nextQty);
    }
  };

  const handleChangeQuantity = (nextQty: number) => {
    const clamped = Math.max(1, Math.min(maxAllowedQty, nextQty));
    if (clamped === quantity) return;
    setQuantity(clamped);

    if (appliedPromo && selectedProduct) {
      void revalidatePromoSilently(appliedPromo.code, selectedProduct, clamped);
    }
  };

  const validatePromoCode = async () => {
    const cleanCode = promoCodeInput.trim().toUpperCase();
    if (!cleanCode || checkingPromo) return;

    if (!selectedProduct) {
      setPromoError('Pilih nominal paket terlebih dahulu untuk menghitung potongan promo.');
      return;
    }

    await revalidatePromoSilently(cleanCode, selectedProduct, quantity);
  };

  const clearPromoCode = () => {
    setAppliedPromo(null);
    setPromoError(null);
    setPromoCodeInput('');
  };

  const runAccountCheck = async (silent = false) => {
    if (!resolvedTargetId) return;
    if (
      !silent &&
      (checkingLockRef.current || checkState === 'checking' || checkState === 'pending' || isAccountVerified)
    ) {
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
          zone_id: isMobileLegends || isGenshinImpact ? targetZoneId.trim() : null,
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

  const handleSubmitOrder = () => {
    if (!selectedProduct || !resolvedTargetId || !hasEnoughStock) return;
    if (mustVerifyAccount && !isAccountVerified) return;

    if (!isAuthenticated) {
      try {
        const draft: SavedOrderDraft = {
          productId: selectedProduct.id,
          targetUserId,
          targetZoneId,
          verifiedNickname: isAccountVerified ? verifiedNickname : null,
          verifiedTargetKey: isAccountVerified ? verifiedTargetKey : '',
          quantity,
          paymentMethod,
          manualBank,
          senderName,
          buyerPhone,
          promoCode: appliedPromo?.code ?? promoCodeInput.trim().toUpperCase(),
        };
        window.sessionStorage.setItem(draftStorageKey, JSON.stringify(draft));
      } catch {
        // ignore storage error
      }
      router.visit(`/login?redirect=${encodeURIComponent(`/games/${game.slug}`)}`);
      return;
    }

    if (!paymentMethod || walletInsufficient || submittingOrder) return;

    setSubmittingOrder(true);
    setOrderErrors({});

    router.post(
      '/orders',
      {
        product_id: selectedProduct.id,
        target_user_id: resolvedTargetId,
        quantity,
        payment_method: paymentMethod,
        discount_code: appliedPromo?.code ?? '',
        buyer_phone: buyerPhone.trim(),
        manual_bank: paymentMethod === 'manual_transfer' ? manualBank : undefined,
        sender_name: paymentMethod === 'manual_transfer' ? senderName.trim() : undefined,
      },
      {
        preserveScroll: true,
        onError: (errors) => {
          setOrderErrors(errors as Record<string, string>);
        },
        onFinish: () => {
          setSubmittingOrder(false);
        },
      },
    );
  };

  const readinessHint: string | null = (() => {
    if (!selectedProduct) return 'Pilih nominal paket di daftar produk terlebih dahulu.';
    if (!hasEnoughStock) return 'Stok paket ini tidak mencukupi untuk jumlah yang dipilih.';
    if (!resolvedTargetId) {
      if (isMobileLegends) return 'Masukkan User ID & Zone ID akun Mobile Legends Anda.';
      if (isGenshinImpact) return 'Masukkan UID & pilih Server Genshin Impact Anda.';
      if (targetInputMode === 'voucher') return 'Masukkan Nomor HP aktif penerima kode voucher.';
      if (targetInputMode === 'aktivasi_voucher') return 'Masukkan Nomor Seri / Barcode voucher fisik kosong.';
      if (targetInputMode === 'tv') return 'Masukkan Nomor Pelanggan / ID STB Decoder TV Anda.';
      return `Masukkan ${game.name} ID tujuan terlebih dahulu.`;
    }
    if (mustVerifyAccount && !isAccountVerified) {
      return 'Klik tombol Cek ID Player terlebih dahulu untuk memvalidasi akun.';
    }
    if (isAuthenticated && !paymentMethod) {
      return 'Pilih metode pembayaran yang ingin digunakan.';
    }
    if (isAuthenticated && walletInsufficient) {
      return 'Saldo Wallet belum mencukupi. Pilih QRIS / Transfer Manual atau isi saldo.';
    }
    return null;
  })();

  const canSubmitOrder = !submittingOrder && readinessHint === null;

  const regularCurrencyProducts = products.filter((p: Product) => !isPassProduct(p));
  const passBundleProducts = products.filter((p: Product) => isPassProduct(p));
  const featuredProducts = products.filter((p: Product) => p.is_featured);
  const regularNonFeaturedProducts = regularCurrencyProducts.filter((p: Product) => !p.is_featured);
  const passNonFeaturedProducts = passBundleProducts.filter((p: Product) => !p.is_featured);
  const catalogLabels = resolveCatalogLabels(
    game.slug,
    regularCurrencyProducts,
    game.category?.slug,
    game.catalog_group,
  );
  const heroBannerSrc = resolveGameBanner(
    game.slug,
    game.name,
    game.banner_url,
    game.category?.slug,
  );
  const ServicePrimaryIcon =
    targetInputMode === 'tv' ? Tv : isVoucherCatalog ? Ticket : Gem;

  const visibleRegularProducts =
    catalogFilter === 'regular' ? regularCurrencyProducts : regularNonFeaturedProducts;
  const visiblePassProducts =
    catalogFilter === 'pass' ? passBundleProducts : passNonFeaturedProducts;

  const renderPaymentIcon = (code: string) => {
    if (code === 'wallet') return <Wallet className="h-4 w-4 text-emerald-400 flex-shrink-0" />;
    if (code === 'qris' || code === 'shopeepay') return <QrCode className="h-4 w-4 text-blue-400 flex-shrink-0" />;
    if (code === 'manual_transfer') return <Building2 className="h-4 w-4 text-cyan-400 flex-shrink-0" />;
    return <CreditCard className="h-4 w-4 text-blue-400 flex-shrink-0" />;
  };

  const renderProductCard = (product: Product) => {
    const isSelected = selectedProduct?.id === product.id;
    const isPass = isPassProduct(product);

    return (
      <button
        key={product.id}
        type="button"
        onClick={() => handleSelectProduct(product)}
        className={`w-full min-w-0 overflow-hidden text-left p-3.5 sm:p-5 rounded-2xl border-2 transition-all duration-200 cursor-pointer ${
          isSelected
            ? isPass
              ? 'bg-amber-600/15 border-amber-400 shadow-lg shadow-amber-500/15'
              : 'bg-[#1e40af]/20 border-blue-500 shadow-lg shadow-blue-500/15'
            : isPass
              ? 'bg-[#232631] border-amber-500/25 hover:border-amber-400/60 hover:bg-[#2a2d39]'
              : 'bg-[#232631] border-[#2a2d39] hover:border-blue-500/50 hover:bg-[#2a2d39]'
        }`}
      >
        <div className="flex items-center gap-3 min-w-0">
          <div
            className={`w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0 ${
              isPass
                ? 'bg-amber-500/15 border border-amber-500/30'
                : 'bg-blue-500/10 border border-blue-500/20'
            }`}
          >
            {isPass ? (
              <Crown className="h-5 w-5 text-amber-400" />
            ) : (
              <ServicePrimaryIcon className="h-5 w-5 text-blue-400" />
            )}
          </div>
          <div className="flex-1 min-w-0">
            <h3 className="text-white font-semibold text-sm sm:text-base truncate">{product.name}</h3>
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
          <div className="text-right flex-shrink-0 tabular-nums">
            <span className="text-white font-bold text-base sm:text-lg">
              {formatRupiah(product.price)}
            </span>
            {(product.is_flash_sale_active ? product.base_price : product.original_price) && (
              <div className="text-xs text-slate-500 line-through">
                {formatRupiah((product.is_flash_sale_active ? product.base_price : product.original_price) ?? 0)}
              </div>
            )}
            <div className="flex items-center justify-end gap-1.5 mt-1">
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

      <div className="min-h-screen w-full max-w-full overflow-x-clip bg-[#1a1c23] pb-24 lg:pb-12">
        <div className="relative h-56 md:h-80 w-full overflow-hidden">
          <img
            src={heroBannerSrc}
            alt={game.name}
            className="w-full h-full object-cover"
          />
          <div className="absolute inset-0 bg-gradient-to-t from-[#1a1c23] via-[#1a1c23]/80 to-[#1a1c23]/40" />

          <div className="absolute bottom-0 left-0 right-0 p-4 sm:p-8">
            <div className="max-w-7xl mx-auto min-w-0">
              <Link
                href={isVoucherCatalog ? '/?tab=voucher#katalog-game' : '/#katalog-game'}
                className="text-[#8a8f9e] hover:text-white mb-2.5 inline-flex items-center gap-2 cursor-pointer transition-colors text-xs sm:text-sm"
              >
                <ArrowLeft className="h-4 w-4 flex-shrink-0" />
                <span>{isVoucherCatalog ? 'Kembali ke Katalog Voucher' : 'Kembali ke Daftar Game'}</span>
              </Link>
              <h1 className="text-2xl sm:text-3xl md:text-5xl font-bold text-white font-orbitron mb-1 break-words">
                {game.name}
              </h1>
              {game.category?.name && (
                <p className="text-sm sm:text-base md:text-lg text-[#8a8f9e]">{game.category.name}</p>
              )}
            </div>
          </div>
        </div>

        <div className="max-w-7xl w-full mx-auto px-3 sm:px-6 lg:px-8 py-6 sm:py-8 min-w-0">
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start min-w-0">
            {/* Kiri: Daftar Paket Game */}
            <div className="min-w-0 w-full lg:col-span-7 space-y-6 sm:space-y-8">
              {(!isVoucherCatalog || passBundleProducts.length > 0) && (
                <div className="bg-[#232631] border border-[#2a2d39] rounded-2xl p-2 sm:p-2.5 flex flex-wrap items-center gap-1.5 sm:gap-2 min-w-0">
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
                      className={`rounded-full px-2 py-0.5 text-xs tabular-nums ${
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
                    <ServicePrimaryIcon className="h-4 w-4" />
                    <span>{catalogLabels.regularButton}</span>
                    <span
                      className={`rounded-full px-2 py-0.5 text-xs tabular-nums ${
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
                      className={`rounded-full px-2 py-0.5 text-xs tabular-nums ${
                        catalogFilter === 'pass' ? 'bg-white/20 text-white' : 'bg-[#1a1c23] text-amber-300/80'
                      }`}
                    >
                      {passBundleProducts.length}
                    </span>
                  </button>
                </div>
              )}

              {catalogFilter === 'all' && featuredProducts.length > 0 && (
                <section>
                  <h2 className="text-xl sm:text-2xl font-bold text-white mb-5 font-orbitron flex items-center gap-2">
                    <ServicePrimaryIcon className="h-6 w-6 text-blue-400" />
                    Paket Unggulan
                  </h2>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 min-w-0">
                    {featuredProducts.map((product: Product) => {
                      const isPass = isPassProduct(product);
                      const isSelected = selectedProduct?.id === product.id;
                      return (
                        <button
                          key={product.id}
                          type="button"
                          onClick={() => handleSelectProduct(product)}
                          className={`w-full min-w-0 overflow-hidden text-left p-4 sm:p-5 rounded-2xl border-2 transition-all duration-200 cursor-pointer ${
                            isSelected
                              ? 'bg-[#1e40af]/20 border-blue-500 shadow-lg shadow-blue-500/15'
                              : 'bg-[#232631] border-[#2a2d39] hover:border-blue-500/50 hover:bg-[#2a2d39]'
                          }`}
                        >
                          <div className="flex items-start gap-3.5">
                            <div
                              className={`w-12 h-12 rounded-2xl flex items-center justify-center flex-shrink-0 ${
                                isPass
                                  ? 'bg-amber-500/20 border border-amber-500/30'
                                  : 'bg-blue-500/15 border border-blue-500/25'
                              }`}
                            >
                              {isPass ? (
                                <Crown className="h-6 w-6 text-amber-400" />
                              ) : (
                                <ServicePrimaryIcon className="h-6 w-6 text-blue-400" />
                              )}
                            </div>
                            <div className="flex-1 min-w-0">
                              <h3 className="text-white font-bold text-base sm:text-lg mb-0.5 truncate">{product.name}</h3>
                              <p className="text-xs sm:text-sm text-slate-400 mb-2">
                                {product.game_currency_amount} {formatPackageUnit(product.package_type)}
                                {Number(product.bonus_amount) > 0 && (
                                  <span className="text-cyan-400 ml-1 font-semibold">+{product.bonus_amount} bonus</span>
                                )}
                              </p>
                              <div className="flex items-baseline gap-2 tabular-nums">
                                <span className="text-xl font-bold text-white">
                                  {formatRupiah(product.price)}
                                </span>
                                {(product.is_flash_sale_active ? product.base_price : product.original_price) && (
                                  <span className="text-xs text-slate-500 line-through">
                                    {formatRupiah(
                                      (product.is_flash_sale_active ? product.base_price : product.original_price) ?? 0,
                                    )}
                                  </span>
                                )}
                              </div>
                              <div className="flex flex-wrap items-center gap-1.5 mt-2">
                                {isPass && (
                                  <span className="inline-flex px-2 py-0.5 bg-amber-500/20 text-amber-300 text-xs font-bold rounded-lg">
                                    Pass / Bundle
                                  </span>
                                )}
                                {product.discount_percentage && (
                                  <span className="inline-flex px-2 py-0.5 bg-pink-600/20 text-pink-400 text-xs font-bold rounded-lg">
                                    -{product.discount_percentage}%
                                  </span>
                                )}
                                {product.is_flash_sale_active && (
                                  <span className="inline-flex px-2 py-0.5 bg-blue-500/20 text-blue-300 text-xs font-bold rounded-lg">
                                    Flash Sale
                                  </span>
                                )}
                              </div>
                              {!product.in_stock && (
                                <div className="mt-2 text-xs text-red-400 font-semibold">Stok habis</div>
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
                  <div className="flex flex-wrap items-center justify-between gap-2 mb-5">
                    <h2 className="text-lg sm:text-2xl font-bold text-white font-orbitron flex items-center gap-2 min-w-0">
                      <ServicePrimaryIcon className="h-5 w-5 sm:h-6 sm:w-6 text-blue-400 flex-shrink-0" />
                      <span className="break-words">{catalogLabels.regularSection}</span>
                    </h2>
                    <span className="text-xs font-semibold text-slate-400 bg-[#232631] border border-[#2a2d39] px-3 py-1 rounded-full tabular-nums flex-shrink-0">
                      {visibleRegularProducts.length} Paket
                    </span>
                  </div>

                  {visibleRegularProducts.length > 0 ? (
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5 min-w-0">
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
                  <div className="flex flex-wrap items-center justify-between gap-2 mb-5">
                    <h2 className="text-lg sm:text-2xl font-bold text-white font-orbitron flex items-center gap-2 min-w-0">
                      <Crown className="h-5 w-5 sm:h-6 sm:w-6 text-amber-400 flex-shrink-0" />
                      <span className="break-words">{catalogLabels.passSection}</span>
                    </h2>
                    <span className="text-xs font-semibold text-amber-300 bg-amber-500/10 border border-amber-500/30 px-3 py-1 rounded-full tabular-nums flex-shrink-0">
                      {visiblePassProducts.length} Paket
                    </span>
                  </div>

                  {visiblePassProducts.length > 0 ? (
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5 min-w-0">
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

              {game.description && (
                <section className="bg-[#232631] border border-[#2a2d39] rounded-3xl p-6 sm:p-8">
                  <h2 className="text-xl font-bold text-white mb-3 font-orbitron">
                    {isVoucherCatalog ? 'Deskripsi Layanan' : 'Deskripsi Game'}
                  </h2>
                  <p className="text-[#8a8f9e] leading-relaxed text-sm sm:text-base">{game.description}</p>
                </section>
              )}
            </div>

            {/* Kanan: Panel Checkout Satu Halaman (Cek ID + Promo + Metode Pembayaran + Bayar Langsung) */}
            <div ref={orderPanelRef} id="panel-pembelian" className="min-w-0 w-full lg:col-span-5 lg:sticky lg:top-6">
              <div className="min-w-0 overflow-hidden bg-[#232631] border border-[#2a2d39] rounded-3xl p-4 sm:p-6 shadow-2xl space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#2a2d39] pb-4">
                  <h2 className="text-lg sm:text-xl font-bold text-white flex items-center gap-2.5 min-w-0">
                    <ShoppingCart className="h-5 w-5 sm:h-6 sm:w-6 text-blue-400 flex-shrink-0" />
                    <span>Pesan &amp; Bayar Langsung</span>
                  </h2>
                  {isAuthenticated && buyerWallet && (
                    <Link
                      href="/wallet"
                      className="text-xs font-semibold text-emerald-400 hover:text-emerald-300 transition-colors tabular-nums"
                    >
                      Saldo: {formatRupiah(walletBalance)}
                    </Link>
                  )}
                </div>

                {/* 1. Data Akun / Tujuan Layanan & Cek ID Server */}
                <div className="space-y-3">
                  {isMobileLegends ? (
                    <>
                      <label className="block text-sm font-semibold text-white">
                        User ID &amp; Zone ID Mobile Legends
                      </label>
                      <div className="grid grid-cols-3 gap-2.5">
                        <input
                          type="text"
                          inputMode="numeric"
                          value={targetUserId}
                          onChange={(e) => {
                            setTargetUserId(e.target.value.replace(/\D+/g, ''));
                            resetVerification();
                          }}
                          onKeyDown={(e) => {
                            if (e.key === 'Enter' && mustVerifyAccount && resolvedTargetId) {
                              e.preventDefault();
                              void runAccountCheck(false);
                            }
                          }}
                          placeholder="User ID"
                          className="col-span-2 h-11 px-4 bg-[#1a1c23] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors tabular-nums"
                        />
                        <input
                          type="text"
                          inputMode="numeric"
                          value={targetZoneId}
                          onChange={(e) => {
                            setTargetZoneId(e.target.value.replace(/\D+/g, ''));
                            resetVerification();
                          }}
                          onKeyDown={(e) => {
                            if (e.key === 'Enter' && mustVerifyAccount && resolvedTargetId) {
                              e.preventDefault();
                              void runAccountCheck(false);
                            }
                          }}
                          placeholder="Zone ID"
                          className="col-span-1 h-11 px-3.5 bg-[#1a1c23] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors tabular-nums"
                        />
                      </div>
                      <p className="text-xs text-[#8a8f9e]">
                        Contoh: User ID <span className="text-slate-300 tabular-nums">12345678</span> &amp; Zone ID{' '}
                        <span className="text-slate-300 tabular-nums">1234</span>
                      </p>
                    </>
                  ) : isGenshinImpact ? (
                    <>
                      <label className="block text-sm font-semibold text-white">
                        UID &amp; Server Genshin Impact
                      </label>
                      <div className="grid grid-cols-1 sm:grid-cols-5 gap-2.5">
                        <input
                          type="text"
                          inputMode="numeric"
                          value={targetUserId}
                          onChange={(e) => {
                            setTargetUserId(e.target.value.replace(/\D+/g, ''));
                            resetVerification();
                          }}
                          placeholder="Masukkan UID (contoh: 812345678)"
                          className="sm:col-span-3 h-11 px-4 bg-[#1a1c23] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors tabular-nums"
                        />
                        <select
                          value={targetZoneId || 'os_asia'}
                          onChange={(e) => {
                            setTargetZoneId(e.target.value);
                            resetVerification();
                          }}
                          aria-label="Pilih Server Genshin Impact"
                          className="sm:col-span-2 h-11 px-3 bg-[#1a1c23] border border-[#3a3d49] text-sm text-white focus:border-blue-500 focus:outline-none rounded-xl transition-colors cursor-pointer"
                        >
                          {GENSHIN_SERVERS.map((srv) => (
                            <option key={srv.code} value={srv.code}>
                              {srv.label}
                            </option>
                          ))}
                        </select>
                      </div>
                      <p className="text-xs text-[#8a8f9e]">
                        Pastikan UID &amp; Server sesuai akun HoYoverse Anda (default:{' '}
                        <span className="text-slate-300">Asia</span>).
                      </p>
                    </>
                  ) : targetInputMode === 'voucher' ? (
                    <>
                      <label className="block text-sm font-semibold text-white">
                        Nomor HP Tujuan / Penerima Kode Voucher
                      </label>
                      <input
                        type="tel"
                        inputMode="tel"
                        value={targetUserId}
                        onChange={(e) => {
                          setTargetUserId(e.target.value);
                          resetVerification();
                        }}
                        placeholder="Contoh: 081234567890"
                        className="w-full h-11 px-4 bg-[#1a1c23] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors tabular-nums"
                      />
                      <p className="text-xs text-[#8a8f9e]">
                        Kode voucher / Serial Number (SN) resmi akan tampil otomatis di detail pesanan setelah pembayaran berhasil.
                      </p>
                    </>
                  ) : targetInputMode === 'aktivasi_voucher' ? (
                    <>
                      <label className="block text-sm font-semibold text-white">
                        Nomor Seri / Barcode Voucher Fisik Kosong
                      </label>
                      <input
                        type="text"
                        value={targetUserId}
                        onChange={(e) => {
                          setTargetUserId(e.target.value);
                          resetVerification();
                        }}
                        placeholder="Masukkan nomor seri / barcode voucher fisik"
                        className="w-full h-11 px-4 bg-[#1a1c23] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors tabular-nums"
                      />
                      <p className="text-xs text-[#8a8f9e]">
                        Masukkan nomor seri (SN/Barcode) yang tertera pada voucher fisik kosong yang akan diinjeksi paket.
                      </p>
                    </>
                  ) : targetInputMode === 'tv' ? (
                    <>
                      <label className="block text-sm font-semibold text-white">
                        Nomor Pelanggan / ID STB Decoder ({game.name})
                      </label>
                      <input
                        type="text"
                        value={targetUserId}
                        onChange={(e) => {
                          setTargetUserId(e.target.value);
                          resetVerification();
                        }}
                        placeholder="Masukkan Nomor Pelanggan / SMC ID Decoder"
                        className="w-full h-11 px-4 bg-[#1a1c23] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors tabular-nums"
                      />
                      <p className="text-xs text-[#8a8f9e]">
                        Masukkan Nomor Pelanggan atau ID STB/SMC Decoder TV Anda dengan benar.
                      </p>
                    </>
                  ) : (
                    <>
                      <label className="block text-sm font-semibold text-white">
                        Player ID / User ID {game.name}
                      </label>
                      <input
                        type="text"
                        value={targetUserId}
                        onChange={(e) => {
                          setTargetUserId(e.target.value);
                          resetVerification();
                        }}
                        onKeyDown={(e) => {
                          if (e.key === 'Enter' && mustVerifyAccount && resolvedTargetId) {
                            e.preventDefault();
                            void runAccountCheck(false);
                          }
                        }}
                        placeholder={`Masukkan Player ID ${game.name}`}
                        className="w-full h-11 px-4 bg-[#1a1c23] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors"
                      />
                    </>
                  )}

                  {mustVerifyAccount && (
                    <div className="space-y-2.5">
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
                        className="w-full h-10 rounded-xl border-blue-500/50 bg-[#1a1c23] text-blue-300 hover:bg-blue-500/10 hover:text-white text-sm font-semibold cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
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
                        <div className="flex items-center gap-3 rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-3.5 py-2.5 text-sm text-emerald-200">
                          <CheckCircle2 className="h-4 w-4 flex-shrink-0 text-emerald-400" />
                          <div className="min-w-0 flex-1">
                            <div className="font-bold text-white truncate">{verifiedNickname}</div>
                            <div className="text-xs text-emerald-300/80 tabular-nums">ID: {resolvedTargetId}</div>
                          </div>
                        </div>
                      )}

                      {checkState === 'pending' && (
                        <div className="flex items-start gap-2.5 rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-xs text-amber-200">
                          <Loader2 className="mt-0.5 h-4 w-4 flex-shrink-0 animate-spin text-amber-400" />
                          <div>{checkMessage ?? 'Sedang memvalidasi akun ke server game...'}</div>
                        </div>
                      )}

                      {checkState === 'error' && checkMessage && (
                        <div className="flex items-start gap-2.5 rounded-xl border border-red-500/40 bg-red-500/10 p-3 text-xs text-red-200">
                          <AlertCircle className="mt-0.5 h-4 w-4 flex-shrink-0 text-red-400" />
                          <div>{checkMessage}</div>
                        </div>
                      )}
                    </div>
                  )}
                </div>

                {/* 2. Paket Terpilih & Jumlah */}
                {selectedProduct ? (
                  <div className="rounded-2xl border border-blue-500/35 bg-[#1a1c23] p-4 space-y-3">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-1.5">
                          <h3 className="text-white font-bold text-base">{selectedProduct.name}</h3>
                          {isPassProduct(selectedProduct) && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/20 px-2 py-0.5 text-[11px] font-semibold text-amber-300">
                              <Crown className="h-3 w-3" />
                              Pass
                            </span>
                          )}
                        </div>
                        <p className="text-xs text-cyan-400 mt-0.5 font-medium">
                          {selectedProduct.game_currency_amount} {formatPackageUnit(selectedProduct.package_type)}
                          {Number(selectedProduct.bonus_amount) > 0 && (
                            <span> +{selectedProduct.bonus_amount} bonus</span>
                          )}
                        </p>
                      </div>
                      <div className="text-right tabular-nums flex-shrink-0">
                        <div className="text-white font-bold text-base">{formatRupiah(selectedProduct.price)}</div>
                        {(selectedProduct.is_flash_sale_active
                          ? selectedProduct.base_price
                          : selectedProduct.original_price) && (
                          <div className="text-xs text-slate-500 line-through">
                            {formatRupiah(
                              (selectedProduct.is_flash_sale_active
                                ? selectedProduct.base_price
                                : selectedProduct.original_price) ?? 0,
                            )}
                          </div>
                        )}
                      </div>
                    </div>

                    <div className="flex items-center justify-between border-t border-[#2a2d39] pt-3">
                      <span className="text-xs font-medium text-slate-300">Jumlah Pembelian</span>
                      <div className="inline-flex items-center gap-1.5 rounded-xl border border-[#3a3d49] bg-[#232631] p-1">
                        <button
                          type="button"
                          disabled={quantity <= 1}
                          onClick={() => handleChangeQuantity(quantity - 1)}
                          aria-label="Kurangi jumlah"
                          className="h-7 w-7 rounded-lg flex items-center justify-center text-slate-200 hover:bg-[#2a2d39] disabled:opacity-40 cursor-pointer disabled:cursor-not-allowed"
                        >
                          <Minus className="h-3.5 w-3.5" />
                        </button>
                        <span className="w-7 text-center text-sm font-bold text-white tabular-nums">{quantity}</span>
                        <button
                          type="button"
                          disabled={quantity >= maxAllowedQty}
                          onClick={() => handleChangeQuantity(quantity + 1)}
                          aria-label="Tambah jumlah"
                          className="h-7 w-7 rounded-lg flex items-center justify-center text-slate-200 hover:bg-[#2a2d39] disabled:opacity-40 cursor-pointer disabled:cursor-not-allowed"
                        >
                          <Plus className="h-3.5 w-3.5" />
                        </button>
                      </div>
                    </div>

                    {!hasEnoughStock && (
                      <div className="text-xs text-red-400 font-semibold">
                        Stok paket tidak mencukupi untuk jumlah yang dipilih.
                      </div>
                    )}
                  </div>
                ) : (
                  <div className="flex items-center gap-3 rounded-2xl border border-dashed border-[#3a3d49] bg-[#1a1c23]/70 p-4 text-sm text-[#8a8f9e]">
                    <ShoppingBag className="h-5 w-5 text-blue-400 flex-shrink-0" />
                    <span>Pilih salah satu nominal paket di daftar produk untuk melihat total harga.</span>
                  </div>
                )}

                {/* 3. Pilih Metode Pembayaran */}
                <div className="space-y-2.5">
                  <div className="flex items-center justify-between">
                    <span className="text-sm font-semibold text-white">Metode Pembayaran</span>
                    <Link
                      href="/wallet"
                      className="text-xs font-medium text-emerald-400 hover:text-emerald-300 transition-colors"
                    >
                      + Isi Saldo Wallet
                    </Link>
                  </div>

                  {paymentMethods.length > 0 ? (
                    <div className="grid grid-cols-1 gap-2 min-w-0">
                      {paymentMethods.map((method) => {
                        const isChosen = paymentMethod === method.code;
                        const isWallet = method.code === 'wallet';
                        const walletCovers = isAuthenticated && walletBalance >= estimatedTotal;

                        return (
                          <button
                            key={method.code}
                            type="button"
                            onClick={() => {
                              userPickedPaymentRef.current = true;
                              setPaymentMethod(method.code);
                            }}
                            className={`w-full min-w-0 overflow-hidden flex items-center justify-between gap-3 rounded-xl border px-3.5 py-3 text-left transition-colors cursor-pointer ${
                              isChosen
                                ? 'border-blue-500 bg-blue-600/15'
                                : 'border-[#2a2d39] bg-[#1a1c23] hover:border-blue-500/50'
                            }`}
                          >
                            <div className="flex items-start gap-3 min-w-0 flex-1">
                              <div className="mt-0.5">{renderPaymentIcon(method.code)}</div>
                              <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2 text-sm font-semibold text-white">
                                  <span className="break-words">{method.name}</span>
                                  {isWallet && isAuthenticated && (
                                    <span
                                      className={`rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums ${
                                        walletCovers
                                          ? 'bg-emerald-500/20 text-emerald-300'
                                          : 'bg-amber-500/20 text-amber-300'
                                      }`}
                                    >
                                      {formatRupiah(walletBalance)}
                                    </span>
                                  )}
                                </div>
                                <p className="mt-0.5 text-xs text-[#8a8f9e]">
                                  {isWallet
                                    ? !isAuthenticated
                                      ? 'Masuk akun untuk membayar instan dengan Saldo Wallet'
                                      : walletCovers
                                        ? 'Potong saldo instan & langsung proses otomatis'
                                        : 'Saldo belum mencukupi untuk nominal ini'
                                    : method.code === 'qris'
                                      ? 'ShopeePay, GoPay, DANA, OVO & Mobile Banking (Otomatis)'
                                      : method.code === 'manual_transfer'
                                        ? 'BCA, BRI, Mandiri, BNI & E-Wallet (Verifikasi Admin)'
                                        : method.account_number
                                          ? `${method.type.toUpperCase()} • ${method.account_number}`
                                          : method.type.toUpperCase()}
                                </p>
                              </div>
                            </div>
                            <div
                              className={`h-4 w-4 rounded-full border flex-shrink-0 ${
                                isChosen ? 'border-blue-400 bg-[#3b82f6]' : 'border-[#8a8f9e]'
                              }`}
                            />
                          </button>
                        );
                      })}
                    </div>
                  ) : (
                    <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
                      Belum ada metode pembayaran aktif saat ini.
                    </div>
                  )}

                  {isAuthenticated && walletInsufficient && selectedProduct && (
                    <div className="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-xs text-amber-200">
                      Saldo Wallet Anda ({formatRupiah(walletBalance)}) kurang dari total belanja (
                      {formatRupiah(estimatedTotal)}).{' '}
                      <Link href="/wallet" className="font-semibold underline text-white">
                        Isi saldo di sini
                      </Link>{' '}
                      atau pilih metode QRIS / Transfer Manual.
                    </div>
                  )}

                  {/* Opsi Rekening Tujuan jika memilih Transfer Manual */}
                  {paymentMethod === 'manual_transfer' && manualAccounts.length > 0 && (
                    <div className="space-y-3 rounded-2xl border border-blue-500/30 bg-[#1a1c23] p-4">
                      <div>
                        <div className="text-xs font-semibold text-white">Pilih Bank / E-Wallet Tujuan Transfer</div>
                        <p className="text-[11px] text-[#8a8f9e] mt-0.5">
                          Nominal unik &amp; unggah bukti transfer tampil setelah klik Buat Pesanan.
                        </p>
                      </div>

                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 min-w-0">
                        {manualAccounts.map((acc) => {
                          const active = manualBank === acc.bank;
                          return (
                            <button
                              key={acc.bank}
                              type="button"
                              onClick={() => setManualBank(acc.bank)}
                              className={`w-full min-w-0 overflow-hidden rounded-xl border p-2.5 text-left transition-colors cursor-pointer ${
                                active
                                  ? 'border-blue-500 bg-blue-600/15'
                                  : 'border-[#2a2d39] bg-[#232631] hover:border-blue-500/50'
                              }`}
                            >
                              <div className="text-xs font-bold text-white">{acc.label ?? acc.bank}</div>
                              <div className="mt-0.5 font-mono text-[11px] text-blue-300 truncate">
                                {acc.account_number}
                              </div>
                            </button>
                          );
                        })}
                      </div>

                      {selectedManualAccount && (
                        <div className="rounded-xl border border-blue-500/25 bg-blue-500/10 px-3 py-2.5 text-xs text-blue-100">
                          Tujuan <strong>{selectedManualAccount.label ?? selectedManualAccount.bank}</strong>:{' '}
                          <strong className="font-mono text-white">{selectedManualAccount.account_number}</strong> a.n.{' '}
                          <strong>{selectedManualAccount.account_name}</strong>
                        </div>
                      )}

                      <div>
                        <label htmlFor="manual_sender_name" className="block text-xs text-slate-300 mb-1">
                          Nama Pengirim Rekening (Opsional)
                        </label>
                        <input
                          id="manual_sender_name"
                          type="text"
                          value={senderName}
                          onChange={(e) => setSenderName(e.target.value)}
                          placeholder="Nama pemilik rekening pengirim"
                          className="w-full h-10 px-3.5 bg-[#232631] border border-[#3a3d49] text-xs text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl"
                        />
                      </div>
                    </div>
                  )}
                </div>

                {/* 4. Kode Promo & Nomor WhatsApp */}
                <div className="space-y-3 rounded-2xl border border-[#2a2d39] bg-[#1a1c23] p-4">
                  <div className="space-y-2">
                    <label
                      htmlFor="promo_code_input"
                      className="flex items-center gap-1.5 text-xs font-semibold text-slate-200"
                    >
                      <Tag className="h-3.5 w-3.5 text-blue-400" />
                      Kode Promo / Kupon (Opsional)
                    </label>
                    <div className="flex gap-2">
                      <input
                        id="promo_code_input"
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
                        placeholder="Masukkan kode promo"
                        className="flex-1 min-w-0 h-10 px-3.5 bg-[#232631] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors disabled:opacity-70"
                      />
                      {appliedPromo ? (
                        <Button
                          type="button"
                          variant="outline"
                          onClick={clearPromoCode}
                          className="h-10 px-3 rounded-xl border-red-500/40 bg-red-500/10 text-red-300 hover:bg-red-500/20 hover:text-white text-xs cursor-pointer"
                        >
                          <X className="h-3.5 w-3.5 mr-1" />
                          Hapus
                        </Button>
                      ) : (
                        <Button
                          type="button"
                          disabled={!promoCodeInput.trim() || checkingPromo}
                          onClick={() => void validatePromoCode()}
                          className="h-10 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                          {checkingPromo ? <Loader2 className="h-4 w-4 animate-spin" /> : 'Pakai'}
                        </Button>
                      )}
                    </div>

                    {appliedPromo && (
                      <div className="flex items-start gap-2 rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-2.5 text-xs text-emerald-200">
                        <CheckCircle2 className="mt-0.5 h-4 w-4 flex-shrink-0 text-emerald-400" />
                        <div className="tabular-nums">
                          <span className="font-semibold text-emerald-300">{appliedPromo.code}</span> dipasang • Hemat{' '}
                          <strong className="text-white">{formatRupiah(couponDiscount)}</strong>
                        </div>
                      </div>
                    )}

                    {promoError && (
                      <div className="flex items-start gap-2 rounded-xl border border-red-500/40 bg-red-500/10 p-2.5 text-xs text-red-200">
                        <AlertCircle className="mt-0.5 h-4 w-4 flex-shrink-0 text-red-400" />
                        <div>{promoError}</div>
                      </div>
                    )}
                  </div>

                  <div className="space-y-1.5 border-t border-[#2a2d39] pt-3">
                    <label
                      htmlFor="buyer_phone_input"
                      className="flex items-center gap-1.5 text-xs font-semibold text-slate-200"
                    >
                      <Phone className="h-3.5 w-3.5 text-blue-400" />
                      Nomor WhatsApp (Notifikasi Invoice)
                    </label>
                    <input
                      id="buyer_phone_input"
                      type="tel"
                      value={buyerPhone}
                      onChange={(e) => setBuyerPhone(e.target.value)}
                      placeholder="Contoh: 081234567890"
                      className="w-full h-10 px-3.5 bg-[#232631] border border-[#3a3d49] text-sm text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none rounded-xl transition-colors tabular-nums"
                    />
                  </div>
                </div>

                {/* 5. Ringkasan Harga & Tombol Bayar Langsung */}
                {selectedProduct && (
                  <div className="rounded-2xl border border-[#2a2d39] bg-[#1a1c23] p-4 space-y-2 text-sm tabular-nums">
                    {membershipSavingsTotal > 0 && (
                      <>
                        <div className="flex items-center justify-between text-xs text-[#8a8f9e]">
                          <span>Harga Reguler</span>
                          <span className="line-through">{formatRupiah(regularUnitPrice * quantity)}</span>
                        </div>
                        <div className="flex items-center justify-between text-xs text-amber-300">
                          <span>
                            Diskon {selectedProduct.membership_tier_name} (-
                            {selectedProduct.membership_discount_percent}%)
                          </span>
                          <span>-{formatRupiah(membershipSavingsTotal)}</span>
                        </div>
                      </>
                    )}
                    <div className="flex items-center justify-between gap-3 text-xs text-[#8a8f9e]">
                      <span className="min-w-0 break-words">
                        Subtotal ({quantity}x {selectedProduct.name})
                      </span>
                      <span className="text-slate-200 flex-shrink-0">{formatRupiah(subtotalBeforeCoupon)}</span>
                    </div>
                    {appliedPromo && couponDiscount > 0 && (
                      <div className="flex items-center justify-between text-xs text-emerald-400">
                        <span>Kupon ({appliedPromo.code})</span>
                        <span>-{formatRupiah(couponDiscount)}</span>
                      </div>
                    )}
                    <div className="flex items-center justify-between border-t border-[#2a2d39] pt-2.5">
                      <span className="font-semibold text-slate-200">Total Bayar</span>
                      <span className="text-xl font-bold text-white">{formatRupiah(estimatedTotal)}</span>
                    </div>
                  </div>
                )}

                {Object.keys(orderErrors).length > 0 && (
                  <div className="rounded-xl border border-red-500/40 bg-red-500/10 p-3 text-xs text-red-200 space-y-1">
                    {Object.values(orderErrors).map((msg, idx) => (
                      <div key={idx} className="flex items-start gap-2">
                        <AlertCircle className="mt-0.5 h-3.5 w-3.5 flex-shrink-0 text-red-400" />
                        <span>{msg}</span>
                      </div>
                    ))}
                  </div>
                )}

                <div className="space-y-2">
                  {readinessHint && (
                    <p className="text-xs text-amber-300/90 text-center">{readinessHint}</p>
                  )}

                  <Button
                    type="button"
                    disabled={!canSubmitOrder}
                    onClick={handleSubmitOrder}
                    className="w-full min-h-13 h-auto py-3 px-4 bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-blue-700 hover:to-blue-500 text-white font-bold rounded-2xl text-sm sm:text-base leading-snug shadow-lg shadow-blue-500/25 transition-all cursor-pointer disabled:opacity-55 disabled:cursor-not-allowed tabular-nums"
                  >
                    {submittingOrder ? (
                      <>
                        <Loader2 className="mr-2 h-5 w-5 animate-spin" />
                        Memproses Pesanan...
                      </>
                    ) : !isAuthenticated ? (
                      <>
                        <LogIn className="mr-2 h-5 w-5" />
                        {selectedProduct
                          ? `Masuk & Bayar • ${formatRupiah(estimatedTotal)}`
                          : 'Masuk untuk Memesan'}
                      </>
                    ) : paymentMethod === 'wallet' ? (
                      `Bayar Instan Wallet • ${formatRupiah(estimatedTotal)}`
                    ) : paymentMethod === 'manual_transfer' ? (
                      `Buat Pesanan Transfer • ${formatRupiah(estimatedTotal)}`
                    ) : selectedProduct ? (
                      `Bayar Sekarang • ${formatRupiah(estimatedTotal)}`
                    ) : (
                      'Pilih Paket Terlebih Dahulu'
                    )}
                  </Button>

                  <p className="text-[11px] text-[#8a8f9e] text-center">
                    Pesanan langsung dibuat tanpa halaman konfirmasi tambahan.
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Bar Pintas Mobile ketika paket sudah dipilih namun form pembayaran masih di bawah layar */}
        {selectedProduct && !orderPanelVisible && (
          <div className="fixed inset-x-0 bottom-0 z-40 border-t border-blue-500/30 bg-[#1a1c23]/95 backdrop-blur-md px-4 py-3 lg:hidden">
            <div className="mx-auto flex max-w-lg items-center justify-between gap-3">
              <div className="min-w-0">
                <div className="truncate text-xs font-semibold text-white">{selectedProduct.name}</div>
                <div className="text-sm font-bold text-blue-300 tabular-nums">{formatRupiah(estimatedTotal)}</div>
              </div>
              <Button
                type="button"
                onClick={() => orderPanelRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })}
                className="bg-gradient-to-r from-[#1e40af] to-[#3b82f6] text-white font-bold rounded-xl px-4 h-10 text-xs cursor-pointer flex-shrink-0"
              >
                Isi ID &amp; Bayar
                <ArrowDown className="ml-1.5 h-3.5 w-3.5" />
              </Button>
            </div>
          </div>
        )}
      </div>
    </AppLayout>
  );
}
