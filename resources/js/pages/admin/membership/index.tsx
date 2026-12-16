import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageProps } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Crown, Settings, ShieldAlert, Users } from 'lucide-react';
import { useState } from 'react';

interface TierDef {
  name: string;
  discountPercent: number;
  price: number;
}

interface AdminMembershipRequestRow {
  id: string;
  buyer_id: number;
  buyer_username: string;
  buyer_name: string;
  current_tier: string;
  target_tier: string;
  target_tier_name: string;
  amount: number;
  unique_code: number;
  final_amount: number;
  payment_method: string;
  proof_url: string | null;
  status: 'Pending' | 'Approved' | 'Rejected';
  note: string | null;
  processor_name: string | null;
  processed_at: string | null;
  created_at: string;
}

interface AdminBuyerMemberRow {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  balance: number;
  status: string;
  membership_tier: string;
  membership_tier_name: string;
}

type AdminMembershipProps = PageProps<{
  membershipConfig: {
    tom: TierDef;
    tomtom: TierDef;
    tomtomtom: TierDef;
  };
  disabledPayments: string[];
  allowedPayments: string[];
  requests: AdminMembershipRequestRow[];
  buyers: AdminBuyerMemberRow[];
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Math.round(value));
}

export default function AdminMembershipPage() {
  const { membershipConfig, disabledPayments, allowedPayments, requests, buyers, flash } =
    usePage<AdminMembershipProps>().props;

  const configForm = useForm({
    tiers: {
      tom: { ...membershipConfig.tom },
      tomtom: { ...membershipConfig.tomtom },
      tomtomtom: { ...membershipConfig.tomtomtom },
    },
    disabled_payments: [...disabledPayments],
  });

  const [noteById, setNoteById] = useState<Record<string, string>>({});
  const [tierByBuyerId, setTierByBuyerId] = useState<Record<number, string>>(() =>
    Object.fromEntries(buyers.map((b) => [b.id, b.membership_tier])),
  );
  const [processingId, setProcessingId] = useState<string | number | null>(null);

  const toggleDisabledPayment = (method: string) => {
    const current = configForm.data.disabled_payments;
    if (current.includes(method)) {
      configForm.setData(
        'disabled_payments',
        current.filter((m) => m !== method),
      );
    } else {
      configForm.setData('disabled_payments', [...current, method]);
    }
  };

  const handleRequestAction = (id: string, action: 'approve' | 'reject') => {
    setProcessingId(id);
    router.post(
      `/admin/membership/requests/${id}/action`,
      { action, note: noteById[id] ?? '' },
      {
        preserveScroll: true,
        onFinish: () => setProcessingId(null),
      },
    );
  };

  const handleSaveBuyerTier = (buyerId: number) => {
    setProcessingId(buyerId);
    router.patch(
      `/admin/membership/buyers/${buyerId}`,
      { membership_tier: tierByBuyerId[buyerId] ?? 'regular' },
      {
        preserveScroll: true,
        onFinish: () => setProcessingId(null),
      },
    );
  };

  return (
    <AppLayout breadcrumbs={[{ title: 'Admin', href: '/admin' }, { title: 'Manajemen Membership', href: '/admin/membership' }]}>
      <Head title="Admin Membership & Tier Config - TomSkyShop" />

      <div className="mx-auto w-full max-w-7xl min-w-0 overflow-x-clip px-4 py-8 space-y-6">
        <div>
          <h1 className="font-orbitron text-2xl font-bold text-white">Manajemen Membership &amp; Konfigurasi Tier</h1>
          <p className="text-sm text-slate-400">
            Atur harga paket &amp; persentase diskon tier secara dinamis, verifikasi request upgrade, dan kelola level member.
          </p>
        </div>

        {flash?.success && (
          <div className="flex items-center gap-3 rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-4 text-sm text-emerald-200">
            <CheckCircle2 className="h-5 w-5 text-emerald-400 flex-shrink-0" />
            <span>{flash.success}</span>
          </div>
        )}
        {flash?.error && (
          <div className="flex items-center gap-3 rounded-xl border border-red-500/40 bg-red-500/10 p-4 text-sm text-red-200">
            <ShieldAlert className="h-5 w-5 text-red-400 flex-shrink-0" />
            <span>{flash.error}</span>
          </div>
        )}

        {/* Flow A.1: Dynamic AppConfig.membershipConfig & disabledPayments */}
        <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-6 space-y-5">
            <div className="flex items-center gap-2 text-lg font-bold text-white">
              <Settings className="h-5 w-5 text-amber-400" />
              Konfigurasi Tier Dinamis (AppConfig)
            </div>

            <form
              className="space-y-5"
              onSubmit={(e) => {
                e.preventDefault();
                configForm.post('/admin/membership/config', { preserveScroll: true });
              }}
            >
              <div className="grid gap-4 md:grid-cols-3">
                {(['tom', 'tomtom', 'tomtomtom'] as const).map((tierKey) => (
                  <div key={tierKey} className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4 space-y-3">
                    <div className="font-mono text-xs uppercase font-bold text-amber-300">Kode Tier: {tierKey}</div>
                    <div>
                      <Label className="text-xs text-slate-300">Nama Tampilan Tier</Label>
                      <Input
                        value={configForm.data.tiers[tierKey].name}
                        onChange={(e) =>
                          configForm.setData('tiers', {
                            ...configForm.data.tiers,
                            [tierKey]: { ...configForm.data.tiers[tierKey], name: e.target.value },
                          })
                        }
                        className="mt-1 bg-[#232631] border-[#2a2d39] text-white text-xs"
                      />
                    </div>
                    <div className="grid grid-cols-2 gap-2">
                      <div>
                        <Label className="text-xs text-slate-300">Diskon (%)</Label>
                        <Input
                          type="number"
                          step="0.1"
                          min="0"
                          max="50"
                          value={configForm.data.tiers[tierKey].discountPercent}
                          onChange={(e) =>
                            configForm.setData('tiers', {
                              ...configForm.data.tiers,
                              [tierKey]: { ...configForm.data.tiers[tierKey], discountPercent: Number(e.target.value) },
                            })
                          }
                          className="mt-1 bg-[#232631] border-[#2a2d39] text-white text-xs"
                        />
                      </div>
                      <div>
                        <Label className="text-xs text-slate-300">Harga Upgrade (Rp)</Label>
                        <Input
                          type="number"
                          step="1000"
                          min="1000"
                          value={configForm.data.tiers[tierKey].price}
                          onChange={(e) =>
                            configForm.setData('tiers', {
                              ...configForm.data.tiers,
                              [tierKey]: { ...configForm.data.tiers[tierKey], price: Math.round(Number(e.target.value)) },
                            })
                          }
                          className="mt-1 bg-[#232631] border-[#2a2d39] text-white text-xs"
                        />
                      </div>
                    </div>
                  </div>
                ))}
              </div>

              <div className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4 space-y-2">
                <Label className="text-xs text-slate-300">
                  Metode Pembayaran Upgrade (Klik untuk Aktifkan / Nonaktifkan)
                </Label>
                <div className="flex flex-wrap gap-2 pt-1">
                  {allowedPayments.map((method) => {
                    const isDisabled = configForm.data.disabled_payments.includes(method);
                    return (
                      <button
                        key={method}
                        type="button"
                        onClick={() => toggleDisabledPayment(method)}
                        className={`rounded-lg border px-3 py-1.5 text-xs font-bold transition cursor-pointer ${
                          isDisabled
                            ? 'border-red-500/40 bg-red-500/15 text-red-300 line-through'
                            : 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'
                        }`}
                      >
                        {method} {isDisabled ? '(OFF)' : '(ON)'}
                      </button>
                    );
                  })}
                </div>
              </div>

              <Button type="submit" disabled={configForm.processing} className="bg-amber-500 hover:bg-amber-400 text-slate-950 font-extrabold cursor-pointer">
                {configForm.processing ? 'Menyimpan...' : 'Simpan Konfigurasi Tier & Pembayaran'}
              </Button>
            </form>
          </CardContent>
        </Card>

        {/* Flow B.3: Verifikasi Permintaan Upgrade Membership */}
        <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-6">
            <div className="flex items-center gap-2 text-lg font-bold text-white mb-4">
              <Crown className="h-5 w-5 text-amber-400" />
              Daftar Permintaan Upgrade Membership
            </div>

            {requests.length === 0 ? (
              <p className="text-sm text-[#8a8f9e]">Belum ada permintaan upgrade membership.</p>
            ) : (
              <div className="space-y-3">
                {requests.map((req) => (
                  <div key={req.id} className="rounded-xl border border-[#2a2d39] bg-[#1a1c23] p-4 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <span className="font-mono font-bold text-white">{req.id}</span>
                        <span className="ml-2 text-xs text-slate-300">
                          • {req.buyer_name} ({req.buyer_username})
                        </span>
                        <span className="ml-2 rounded bg-amber-500/20 px-2 py-0.5 text-xs font-bold text-amber-300">
                          {req.current_tier} → {req.target_tier_name}
                        </span>
                      </div>
                      <span
                        className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${
                          req.status === 'Approved'
                            ? 'bg-emerald-500/20 text-emerald-300'
                            : req.status === 'Rejected'
                              ? 'bg-red-500/20 text-red-300'
                              : 'bg-amber-500/20 text-amber-300'
                        }`}
                      >
                        {req.status}
                      </span>
                    </div>

                    <div className="mt-2 grid gap-2 sm:grid-cols-3 text-xs text-slate-300">
                      <div>
                        Metode: <strong className="text-blue-300">{req.payment_method}</strong> • Nominal:{' '}
                        <strong className="text-emerald-300">{formatRupiah(req.final_amount)}</strong>
                      </div>
                      <div className="truncate">Bukti: {req.proof_url ?? '-'}</div>
                      <div>Waktu: {new Date(req.created_at).toLocaleString('id-ID')}</div>
                    </div>

                    {req.status === 'Pending' && (
                      <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-[#2a2d39] pt-3">
                        <Button
                          type="button"
                          size="sm"
                          disabled={processingId === req.id}
                          onClick={() => handleRequestAction(req.id, 'approve')}
                          className="bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer"
                        >
                          Approve → {req.target_tier_name}
                        </Button>
                        <Input
                          value={noteById[req.id] ?? ''}
                          onChange={(e) => setNoteById((prev) => ({ ...prev, [req.id]: e.target.value }))}
                          placeholder="Catatan verifikasi / alasan tolak"
                          className="h-8 max-w-xs bg-[#232631] border-[#2a2d39] text-white text-xs"
                        />
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          disabled={processingId === req.id}
                          onClick={() => handleRequestAction(req.id, 'reject')}
                          className="border-red-500/40 text-red-300 hover:bg-red-500/10 cursor-pointer"
                        >
                          Reject
                        </Button>
                      </div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </CardContent>
        </Card>

        {/* Flow A.2: Edit Tier Member Manual */}
        <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/90">
          <CardContent className="p-6">
            <div className="flex items-center gap-2 text-lg font-bold text-white mb-4">
              <Users className="h-5 w-5 text-blue-400" />
              Daftar Member &amp; Ubah Tier Manual
            </div>

            {buyers.length === 0 ? (
              <p className="text-sm text-[#8a8f9e]">Belum ada data buyer.</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs text-slate-300">
                  <thead className="border-b border-[#2a2d39] text-[#8a8f9e] uppercase">
                    <tr>
                      <th className="py-2.5 pr-3">Buyer</th>
                      <th className="py-2.5 pr-3">Saldo Wallet</th>
                      <th className="py-2.5 pr-3">Tier Aktif</th>
                      <th className="py-2.5">Ubah Tier Manual</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#2a2d39]">
                    {buyers.map((b) => (
                      <tr key={b.id}>
                        <td className="py-2.5 pr-3">
                          <div className="font-semibold text-white">{b.name}</div>
                          <div className="text-[#8a8f9e]">{b.email}</div>
                        </td>
                        <td className="py-2.5 pr-3 font-semibold text-emerald-300">{formatRupiah(b.balance)}</td>
                        <td className="py-2.5 pr-3">
                          <span className="rounded-full bg-amber-500/15 px-2.5 py-0.5 font-bold text-amber-300">
                            {b.membership_tier_name}
                          </span>
                        </td>
                        <td className="py-2.5">
                          <div className="flex items-center gap-2">
                            <select
                              value={tierByBuyerId[b.id] ?? b.membership_tier}
                              onChange={(e) => setTierByBuyerId((prev) => ({ ...prev, [b.id]: e.target.value }))}
                              className="h-8 rounded border border-[#2a2d39] bg-[#1a1c23] px-2 text-xs text-white"
                            >
                              <option value="regular">Reguler (0%)</option>
                              <option value="tom">{membershipConfig.tom.name}</option>
                              <option value="tomtom">{membershipConfig.tomtom.name}</option>
                              <option value="tomtomtom">{membershipConfig.tomtomtom.name}</option>
                            </select>
                            <Button
                              type="button"
                              size="sm"
                              disabled={processingId === b.id || (tierByBuyerId[b.id] ?? b.membership_tier) === b.membership_tier}
                              onClick={() => handleSaveBuyerTier(b.id)}
                              className="h-8 bg-blue-600 hover:bg-blue-500 text-white text-xs cursor-pointer"
                            >
                              Simpan
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
