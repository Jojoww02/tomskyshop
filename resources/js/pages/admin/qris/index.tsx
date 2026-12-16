import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageProps } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import jsQR from 'jsqr';
import { CheckCircle2, ImageUp, Loader2, QrCode, RefreshCw, ShieldAlert, Sparkles } from 'lucide-react';
import QRCode from 'qrcode';
import { ChangeEvent, useState } from 'react';

interface QrisSettingsData {
  has_token: boolean;
  masked_token: string;
  merchant_id: number;
  store_id: number;
  qris_static: string;
  qris_valid: boolean;
  qris_merchant_name: string | null;
  qris_merchant_city: string | null;
  detector_url: string;
  has_detector_api_key: boolean;
  expires_minutes: number;
}

interface SessionHealth {
  valid: boolean;
  error?: string;
  checked_at?: string;
}

interface TokenCheckResult {
  ok: boolean;
  message?: string;
  transactions_count?: number;
  stores?: Array<{
    merchant_id: number;
    store_id: number;
    merchant_name: string;
    store_name: string;
    transactions_count: number;
  }>;
  recent_transactions?: Array<{
    transaction_id: string;
    amount: number;
    status: number;
    store_name: string;
    payment_method_name: string;
    created_at: string | null;
  }>;
}

type AdminQrisProps = PageProps<{
  settings: QrisSettingsData;
  sessionHealth?: SessionHealth | null;
  flash?: { success?: string; error?: string };
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

export default function AdminQrisIndex() {
  const { settings, sessionHealth, flash } = usePage<AdminQrisProps>().props;

  const form = useForm({
    qris_static: settings.qris_static ?? '',
    token: '',
    merchant_id: settings.merchant_id || 21859000,
    store_id: settings.store_id || 23393542,
    detector_url: settings.detector_url ?? '',
    detector_api_key: '',
    expires_minutes: settings.expires_minutes || 15,
  });

  const [decodeMessage, setDecodeMessage] = useState<{ ok: boolean; text: string } | null>(null);
  const [testingToken, setTestingToken] = useState(false);
  const [tokenResult, setTokenResult] = useState<TokenCheckResult | null>(null);

  const [previewAmount, setPreviewAmount] = useState(10123);
  const [previewLoading, setPreviewLoading] = useState(false);
  const [previewQrDataUrl, setPreviewQrDataUrl] = useState<string | null>(null);
  const [previewInfo, setPreviewInfo] = useState<{ payload: string; merchant_name: string | null; amount: number } | null>(null);
  const [previewError, setPreviewError] = useState<string | null>(null);

  const handleDecodeQrisImage = (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    setDecodeMessage(null);
    const reader = new FileReader();
    reader.onload = () => {
      const img = new Image();
      img.onload = () => {
        const scales = [1, 0.75, 0.5, 1.5];
        for (const scale of scales) {
          const width = Math.max(100, Math.round(img.width * scale));
          const height = Math.max(100, Math.round(img.height * scale));
          const canvas = document.createElement('canvas');
          canvas.width = width;
          canvas.height = height;
          const ctx = canvas.getContext('2d');
          if (!ctx) continue;

          ctx.drawImage(img, 0, 0, width, height);
          const imageData = ctx.getImageData(0, 0, width, height);
          const code = jsQR(imageData.data, imageData.width, imageData.height, {
            inversionAttempts: 'attemptBoth',
          });

          if (code?.data && code.data.trim().startsWith('000201')) {
            const extracted = code.data.trim();
            form.setData('qris_static', extracted);
            setDecodeMessage({
              ok: true,
              text: `Berhasil membaca QRIS dari gambar (${extracted.length} karakter). Klik "Simpan Konfigurasi" untuk mengaktifkan!`,
            });
            return;
          }
        }

        setDecodeMessage({
          ok: false,
          text: 'Kode QRIS tidak terbaca dari gambar tersebut. Pastikan gambar QR terlihat jelas dan tidak terpotong.',
        });
      };
      img.onerror = () => {
        setDecodeMessage({ ok: false, text: 'Gagal memuat file gambar.' });
      };
      img.src = String(reader.result);
    };
    reader.readAsDataURL(file);
  };

  const handleTestToken = async () => {
    setTestingToken(true);
    setTokenResult(null);
    try {
      const { data } = await axios.post('/admin/qris/test-token', {
        token: form.data.token.trim() || undefined,
      });
      setTokenResult(data);
      if (data.stores?.length === 1) {
        if (!form.data.merchant_id) form.setData('merchant_id', data.stores[0].merchant_id);
        if (!form.data.store_id) form.setData('store_id', data.stores[0].store_id);
      }
    } catch (err: unknown) {
      if (axios.isAxiosError(err) && err.response?.data) {
        setTokenResult({
          ok: false,
          message: err.response.data.message ?? 'Token ditolak oleh ShopeePay Partner.',
        });
      } else {
        setTokenResult({ ok: false, message: 'Gagal menghubungi server untuk uji token.' });
      }
    } finally {
      setTestingToken(false);
    }
  };

  const handleGeneratePreview = async () => {
    setPreviewLoading(true);
    setPreviewError(null);
    setPreviewQrDataUrl(null);
    setPreviewInfo(null);

    try {
      const { data } = await axios.post('/admin/qris/preview-dynamic', {
        qris_static: form.data.qris_static.trim(),
        amount: previewAmount,
      });
      const url = await QRCode.toDataURL(data.payload, {
        width: 280,
        margin: 2,
        color: { dark: '#0f172a', light: '#ffffff' },
      });
      setPreviewQrDataUrl(url);
      setPreviewInfo({
        payload: data.payload,
        merchant_name: data.merchant_name,
        amount: data.amount,
      });
    } catch (err: unknown) {
      if (axios.isAxiosError(err) && err.response?.data?.message) {
        setPreviewError(err.response.data.message);
      } else {
        setPreviewError('Gagal membuat preview QRIS Dinamis.');
      }
    } finally {
      setPreviewLoading(false);
    }
  };

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'Admin', href: '/admin' },
        { title: 'QRIS ShopeePay', href: '/admin/qris' },
      ]}
    >
      <Head title="Konfigurasi QRIS ShopeePay - Admin" />

      <div className="mx-auto w-full max-w-5xl min-w-0 overflow-x-clip px-4 py-8 space-y-6">
        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h1 className="font-orbitron text-2xl font-bold text-white flex items-center gap-2.5">
              <QrCode className="h-6 w-6 text-orange-400" />
              QRIS Dinamis ShopeePay Partner
            </h1>
            <p className="mt-1 text-sm text-slate-400">
              Generate QRIS dinamis bernominal unik &amp; deteksi pelunasan otomatis langsung dari riwayat ShopeePay Partner (tanpa biaya aggregator).
            </p>
          </div>
        </div>

        {flash?.success && (
          <div className="rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200 flex items-center gap-2">
            <CheckCircle2 className="h-4 w-4 text-emerald-400 flex-shrink-0" />
            {flash.success}
          </div>
        )}

        {/* Status Overview Cards */}
        <div className="grid gap-4 sm:grid-cols-2">
          <Card className="border-[#2a2d39] bg-[#232631]/80">
            <CardContent className="p-5 text-white">
              <div className="text-xs uppercase tracking-wider text-slate-400">Status QRIS Statis Toko</div>
              {settings.qris_valid ? (
                <div className="mt-2">
                  <div className="flex items-center gap-2 text-emerald-400 font-semibold">
                    <CheckCircle2 className="h-4 w-4" />
                    Aktif — {settings.qris_merchant_name ?? 'Merchant Terverifikasi'}
                  </div>
                  {settings.qris_merchant_city && (
                    <div className="mt-1 text-xs text-slate-400">Kota: {settings.qris_merchant_city}</div>
                  )}
                </div>
              ) : (
                <div className="mt-2">
                  <div className="flex items-center gap-2 text-amber-400 font-semibold">
                    <ShieldAlert className="h-4 w-4" />
                    Belum Diisi (Wajib Upload Gambar QRIS Toko)
                  </div>
                  <div className="mt-1 text-xs text-slate-400">
                    Upload gambar QRIS dari aplikasi ShopeePay Partner di bawah agar sistem bisa membuat QR dinamis.
                  </div>
                </div>
              )}
            </CardContent>
          </Card>

          <Card className="border-[#2a2d39] bg-[#232631]/80">
            <CardContent className="p-5 text-white">
              <div className="text-xs uppercase tracking-wider text-slate-400">Status Token Sesi ShopeePay Partner</div>
              {settings.has_token ? (
                <div className="mt-2">
                  <div className="flex items-center gap-2 font-semibold text-emerald-400">
                    <CheckCircle2 className="h-4 w-4" />
                    Token Tersimpan ({settings.masked_token})
                  </div>
                  <div className="mt-1 text-xs text-slate-400">
                    Merchant ID: <span className="text-slate-200 font-mono">{settings.merchant_id}</span> • Store ID:{' '}
                    <span className="text-slate-200 font-mono">{settings.store_id}</span>
                    {sessionHealth && (
                      <span className={sessionHealth.valid ? ' text-emerald-400' : ' text-red-400'}>
                        {' '}
                        • {sessionHealth.valid ? 'Sesi Valid' : 'Sesi Expired'}
                      </span>
                    )}
                  </div>
                </div>
              ) : (
                <div className="mt-2 text-amber-400 font-semibold flex items-center gap-2">
                  <ShieldAlert className="h-4 w-4" />
                  Token Belum Diisi
                </div>
              )}
            </CardContent>
          </Card>
        </div>

        <div className="grid gap-6 lg:grid-cols-3">
          {/* Main Configuration Form */}
          <div className="lg:col-span-2 min-w-0">
            <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/80">
              <CardContent className="p-6 text-white">
                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/admin/qris', { preserveScroll: true });
                  }}
                  className="space-y-6"
                >
                  {/* 1. Static QRIS Upload / String */}
                  <div className="space-y-3">
                    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                      <Label htmlFor="qris_static" className="text-white font-semibold">
                        1. Payload QRIS Statis Toko (Diawali <code>000201...</code>)
                      </Label>
                      <label className="inline-flex items-center gap-2 rounded-lg border border-orange-500/40 bg-orange-500/10 hover:bg-orange-500/20 px-3 py-1.5 text-xs font-semibold text-orange-300 cursor-pointer transition">
                        <ImageUp className="h-4 w-4" />
                        Upload Gambar QRIS Toko (Otomatis Baca)
                        <input type="file" accept="image/*" onChange={handleDecodeQrisImage} className="hidden" />
                      </label>
                    </div>

                    {decodeMessage && (
                      <div
                        className={`rounded-lg border px-3 py-2 text-xs ${
                          decodeMessage.ok
                            ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-200'
                            : 'border-red-500/40 bg-red-500/10 text-red-200'
                        }`}
                      >
                        {decodeMessage.text}
                      </div>
                    )}

                    <textarea
                      id="qris_static"
                      rows={4}
                      value={form.data.qris_static}
                      onChange={(e) => form.setData('qris_static', e.target.value)}
                      placeholder="00020101021126...6304XXXX (atau klik tombol Upload Gambar QRIS Toko di kanan atas)"
                      className="w-full rounded-xl bg-[#1a1c23] border border-[#2a2d39] p-3 font-mono text-xs text-white placeholder:text-[#8a8f9e] focus:border-blue-500 focus:outline-none"
                    />
                    {form.errors.qris_static && <div className="text-xs text-red-400">{form.errors.qris_static}</div>}
                    <p className="text-xs text-slate-400">
                      Unduh gambar kode QRIS dari aplikasi ShopeePay Partner Anda, lalu klik <strong>Upload Gambar QRIS Toko</strong> di atas — sistem akan mengekstrak teks <code>000201...</code> secara otomatis di browser Anda tanpa aplikasi tambahan.
                    </p>
                  </div>

                  {/* 2. ShopeePay Partner Token & Store IDs */}
                  <div className="space-y-4 border-t border-[#2a2d39] pt-5">
                    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                      <div className="font-semibold text-white">2. Kredensial Deteksi Mutasi ShopeePay Partner</div>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={testingToken}
                        onClick={handleTestToken}
                        className="border-emerald-500/40 bg-emerald-500/10 text-emerald-300 hover:bg-emerald-500/20 cursor-pointer"
                      >
                        {testingToken ? (
                          <>
                            <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                            Mengecek ke ShopeePay...
                          </>
                        ) : (
                          <>
                            <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                            Uji Koneksi Token Sekarang
                          </>
                        )}
                      </Button>
                    </div>

                    {tokenResult && (
                      <div
                        className={`rounded-xl border p-4 text-xs space-y-2 ${
                          tokenResult.ok
                            ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-100'
                            : 'border-red-500/40 bg-red-500/10 text-red-200'
                        }`}
                      >
                        {tokenResult.ok ? (
                          <>
                            <div className="font-semibold text-emerald-300">
                              ✓ Token BERLAKU! Ditemukan {tokenResult.transactions_count ?? 0} transaksi dalam 30 hari terakhir.
                            </div>
                            {tokenResult.stores && tokenResult.stores.length > 0 && (
                              <div className="space-y-1">
                                {tokenResult.stores.map((s) => (
                                  <div key={`${s.merchant_id}-${s.store_id}`} className="font-mono text-[11px] text-emerald-200">
                                    Merchant: <strong>{s.merchant_name || s.merchant_id}</strong> (ID: {s.merchant_id}) • Store:{' '}
                                    <strong>{s.store_name || s.store_id}</strong> (ID: {s.store_id}) — {s.transactions_count} tx
                                  </div>
                                ))}
                              </div>
                            )}
                            {tokenResult.recent_transactions && tokenResult.recent_transactions.length > 0 && (
                              <div className="pt-2 border-t border-emerald-500/20">
                                <div className="text-[11px] text-emerald-300/80 mb-1">Transaksi Terbaru (status 3 = lunas):</div>
                                <div className="space-y-1">
                                  {tokenResult.recent_transactions.slice(0, 4).map((tx) => (
                                    <div key={tx.transaction_id} className="flex items-center justify-between font-mono text-[11px]">
                                      <span>{tx.created_at} WIB</span>
                                      <span>
                                        {formatRupiah(tx.amount)} (status {tx.status})
                                      </span>
                                    </div>
                                  ))}
                                </div>
                              </div>
                            )}
                          </>
                        ) : (
                          <div className="font-medium">✕ {tokenResult.message}</div>
                        )}
                      </div>
                    )}

                    <div className="space-y-2">
                      <Label htmlFor="token" className="text-white text-xs">
                        Perbarui <code>X-Merchant-Token</code> (<code>B:...</code>) — Kosongkan jika tidak ingin mengubah token yang sudah aktif
                      </Label>
                      <Input
                        id="token"
                        type="password"
                        value={form.data.token}
                        onChange={(e) => form.setData('token', e.target.value)}
                        placeholder={
                          settings.has_token
                            ? `Token aktif tersimpan (${settings.masked_token}) — tempel token baru bila expired`
                            : 'B:EH2uUZQKzrnSUs7...'
                        }
                        className="bg-[#1a1c23] border-[#2a2d39] font-mono text-xs text-white"
                      />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                      <div className="space-y-2">
                        <Label htmlFor="merchant_id" className="text-white text-xs">
                          Merchant ID
                        </Label>
                        <Input
                          id="merchant_id"
                          type="number"
                          value={form.data.merchant_id}
                          onChange={(e) => form.setData('merchant_id', Number(e.target.value))}
                          className="bg-[#1a1c23] border-[#2a2d39] font-mono text-white"
                        />
                      </div>

                      <div className="space-y-2">
                        <Label htmlFor="store_id" className="text-white text-xs">
                          Store ID
                        </Label>
                        <Input
                          id="store_id"
                          type="number"
                          value={form.data.store_id}
                          onChange={(e) => form.setData('store_id', Number(e.target.value))}
                          className="bg-[#1a1c23] border-[#2a2d39] font-mono text-white"
                        />
                      </div>

                      <div className="space-y-2">
                        <Label htmlFor="expires_minutes" className="text-white text-xs">
                          Batas Waktu Bayar (Menit)
                        </Label>
                        <Input
                          id="expires_minutes"
                          type="number"
                          min={5}
                          max={120}
                          value={form.data.expires_minutes}
                          onChange={(e) => form.setData('expires_minutes', Number(e.target.value))}
                          className="bg-[#1a1c23] border-[#2a2d39] text-white"
                        />
                      </div>
                    </div>
                  </div>

                  {/* 3. Optional External Detector */}
                  <details className="rounded-xl border border-[#2a2d39] bg-[#1a1c23]/60 p-4">
                    <summary className="cursor-pointer text-xs font-semibold text-slate-300">
                      Opsional: Gunakan External Node.js Detector (<code>/opt/shopeepay-detector</code> port 3002)
                    </summary>
                    <p className="mt-2 text-xs text-slate-400">
                      Secara bawaan Laravel sudah mengecek langsung ke ShopeePay Partner dengan penguncian database atomik (tidak wajib menyalakan Node.js terpisah). Isi bagian ini hanya jika Anda menjalankan service <code>shopeepay-detector</code> eksternal di VPS Linux.
                    </p>
                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                      <div className="space-y-1.5">
                        <Label htmlFor="detector_url" className="text-xs text-slate-300">
                          Detector URL
                        </Label>
                        <Input
                          id="detector_url"
                          value={form.data.detector_url}
                          onChange={(e) => form.setData('detector_url', e.target.value)}
                          placeholder="http://127.0.0.1:3002"
                          className="bg-[#1a1c23] border-[#2a2d39] text-xs text-white"
                        />
                      </div>
                      <div className="space-y-1.5">
                        <Label htmlFor="detector_api_key" className="text-xs text-slate-300">
                          Detector API Key (<code>X-Api-Key</code>)
                        </Label>
                        <Input
                          id="detector_api_key"
                          type="password"
                          value={form.data.detector_api_key}
                          onChange={(e) => form.setData('detector_api_key', e.target.value)}
                          placeholder={settings.has_detector_api_key ? 'Tersimpan' : 'Kosongkan untuk mode Direct Laravel'}
                          className="bg-[#1a1c23] border-[#2a2d39] text-xs text-white"
                        />
                      </div>
                    </div>
                  </details>

                  <div className="flex justify-end">
                    <Button
                      type="submit"
                      disabled={form.processing}
                      className="bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-[#3b82f6] hover:to-[#60a5fa] text-white font-semibold cursor-pointer"
                    >
                      {form.processing ? 'Menyimpan...' : 'Simpan Konfigurasi QRIS'}
                    </Button>
                  </div>
                </form>
              </CardContent>
            </Card>
          </div>

          {/* Right Column: Live Dynamic QRIS Simulator / Preview */}
          <div className="min-w-0">
            <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/80">
              <CardContent className="p-6 text-white space-y-4">
                <div className="flex items-center gap-2 font-semibold text-white">
                  <Sparkles className="h-4 w-4 text-orange-400" />
                  Uji Generate QRIS Dinamis
                </div>
                <p className="text-xs text-slate-400">
                  Tes apakah QRIS statis Anda berhasil diubah menjadi QRIS dinamis dengan nominal terkunci otomatis ketika di-scan dari m-banking / e-wallet.
                </p>

                <div className="space-y-2">
                  <Label htmlFor="preview_amount" className="text-xs text-slate-300">
                    Nominal Uji (Rp)
                  </Label>
                  <Input
                    id="preview_amount"
                    type="number"
                    min={100}
                    value={previewAmount}
                    onChange={(e) => setPreviewAmount(Number(e.target.value))}
                    className="bg-[#1a1c23] border-[#2a2d39] text-white"
                  />
                </div>

                <Button
                  type="button"
                  disabled={previewLoading}
                  onClick={handleGeneratePreview}
                  className="w-full bg-orange-600 hover:bg-orange-500 text-white font-semibold cursor-pointer"
                >
                  {previewLoading ? (
                    <>
                      <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                      Membuat QR...
                    </>
                  ) : (
                    'Generate Preview QR Dinamis'
                  )}
                </Button>

                {previewError && (
                  <div className="rounded-lg border border-red-500/40 bg-red-500/10 p-3 text-xs text-red-200">{previewError}</div>
                )}

                {previewQrDataUrl && previewInfo && (
                  <div className="rounded-2xl bg-white p-4 text-center text-slate-900 shadow-xl space-y-2">
                    <div className="text-xs font-bold uppercase tracking-wider text-orange-600">QRIS DINAMIS</div>
                    {previewInfo.merchant_name && <div className="text-sm font-bold">{previewInfo.merchant_name}</div>}
                    <img src={previewQrDataUrl} alt="Preview QRIS Dinamis" className="mx-auto h-52 w-52 rounded-lg" />
                    <div className="text-base font-extrabold text-slate-900">{formatRupiah(previewInfo.amount)}</div>
                    <div className="text-[11px] text-slate-500">Scan dari aplikasi Bank / E-Wallet untuk cek nominal otomatis</div>
                  </div>
                )}
              </CardContent>
            </Card>
          </div>
        </div>
      </div>
    </AppLayout>
  );
}
