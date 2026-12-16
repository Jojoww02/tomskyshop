import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { PageProps } from '@/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Edit, Plus, TicketPercent, Trash2 } from 'lucide-react';

interface PaginationLink {
  url: string | null;
  label: string;
  active: boolean;
}

interface Paginated<T> {
  data: T[];
  links: PaginationLink[];
  current_page: number;
  last_page: number;
  total: number;
}

interface PromoRow {
  id: number;
  code: string;
  name: string;
  description: string | null;
  type: 'percentage' | 'fixed';
  discount_value: number;
  min_order_amount: number;
  max_discount: number | null;
  usage_limit: number | null;
  used_count: number;
  start_date: string | null;
  end_date: string | null;
  is_active: boolean;
  is_currently_valid: boolean;
}

type AdminPromosIndexProps = PageProps<{
  promos: Paginated<PromoRow>;
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

function formatDate(value: string | null) {
  if (!value) return '-';
  return new Date(value).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
}

export default function AdminPromosIndex() {
  const { promos } = usePage<AdminPromosIndexProps>().props;

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'Admin', href: '/admin' },
        { title: 'Kupon & Promo', href: '/admin/promos' },
      ]}
    >
      <Head title="Admin - Kupon & Promo" />

      <div className="mx-auto w-full max-w-7xl min-w-0 overflow-x-clip px-4 py-8">
        <div className="mb-6 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
          <div>
            <h1 className="font-orbitron text-3xl font-bold text-white">Kupon &amp; Promo</h1>
            <p className="mt-1 text-slate-400">
              Kelola kode kupon diskon resmi dengan batas minimum belanja &amp; maksimal potongan agar margin tetap aman.
            </p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Link href="/admin">
              <Button variant="outline" className="border-slate-700 text-slate-200 hover:bg-slate-800 cursor-pointer">
                Dashboard
              </Button>
            </Link>
            <Link href="/admin/promos/create">
              <Button className="bg-blue-600 hover:bg-blue-500 text-white cursor-pointer">
                <Plus className="h-4 w-4 mr-1" />
                Buat Kupon Baru
              </Button>
            </Link>
          </div>
        </div>

        <Card className="min-w-0 overflow-hidden border-slate-800 bg-slate-900/80">
          <CardContent className="p-6">
            <div className="mb-4 flex items-center justify-between text-sm text-slate-400">
              <span>Daftar Kupon Resmi Admin</span>
              <span>Total: {promos.total}</span>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full min-w-[900px] border-collapse text-left text-sm">
                <thead>
                  <tr className="border-b border-slate-800 text-slate-300">
                    <th className="py-3 pr-4">Kode Kupon</th>
                    <th className="py-3 pr-4">Nama Promo</th>
                    <th className="py-3 pr-4">Potongan</th>
                    <th className="py-3 pr-4">Min. Belanja</th>
                    <th className="py-3 pr-4">Kuota</th>
                    <th className="py-3 pr-4">Periode</th>
                    <th className="py-3 pr-4">Status</th>
                    <th className="py-3 pr-4 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  {promos.data.length === 0 ? (
                    <tr>
                      <td colSpan={8} className="py-10 text-center text-slate-400">
                        Belum ada kupon dibuat. Klik <strong>Buat Kupon Baru</strong> untuk menambahkan.
                      </td>
                    </tr>
                  ) : (
                    promos.data.map((p) => (
                      <tr key={p.id} className="border-b border-slate-900/60 text-slate-200">
                        <td className="py-3 pr-4">
                          <div className="inline-flex items-center gap-1.5 rounded-lg bg-cyan-500/15 px-2.5 py-1 font-mono text-xs font-bold text-cyan-300">
                            <TicketPercent className="h-3.5 w-3.5" />
                            {p.code}
                          </div>
                        </td>
                        <td className="py-3 pr-4">
                          <div className="font-medium text-white">{p.name}</div>
                          {p.description && <div className="text-xs text-slate-500 line-clamp-1">{p.description}</div>}
                        </td>
                        <td className="py-3 pr-4">
                          <div className="font-semibold text-emerald-400">
                            {p.type === 'percentage' ? `${p.discount_value}%` : formatRupiah(p.discount_value)}
                          </div>
                          {p.type === 'percentage' && p.max_discount !== null && (
                            <div className="text-xs text-slate-400">Maks: {formatRupiah(p.max_discount)}</div>
                          )}
                        </td>
                        <td className="py-3 pr-4">
                          {p.min_order_amount > 0 ? formatRupiah(p.min_order_amount) : <span className="text-slate-500">Tanpa min.</span>}
                        </td>
                        <td className="py-3 pr-4">
                          <span className="text-white">{p.used_count}</span>
                          <span className="text-slate-400"> / {p.usage_limit ?? '∞'}</span>
                        </td>
                        <td className="py-3 pr-4 text-xs text-slate-300">
                          {formatDate(p.start_date)} s/d {formatDate(p.end_date)}
                        </td>
                        <td className="py-3 pr-4">
                          <span
                            className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
                              p.is_currently_valid
                                ? 'bg-emerald-600/20 text-emerald-300'
                                : p.is_active
                                  ? 'bg-amber-600/20 text-amber-300'
                                  : 'bg-slate-800 text-slate-400'
                            }`}
                          >
                            {p.is_currently_valid ? 'Aktif & Berlaku' : p.is_active ? 'Terjadwal / Habis' : 'Nonaktif'}
                          </span>
                        </td>
                        <td className="py-3 pr-4 text-right">
                          <div className="inline-flex gap-2">
                            <Link href={`/admin/promos/${p.id}/edit`}>
                              <Button size="sm" variant="outline" className="border-slate-700 text-slate-200 hover:bg-slate-800 cursor-pointer">
                                <Edit className="h-3 w-3 mr-1" />
                                Edit
                              </Button>
                            </Link>
                            <Button
                              size="sm"
                              variant="destructive"
                              className="cursor-pointer"
                              onClick={() => {
                                if (!window.confirm(`Hapus kupon "${p.code}"?`)) return;
                                router.delete(`/admin/promos/${p.id}`, { preserveScroll: true });
                              }}
                            >
                              <Trash2 className="h-3 w-3 mr-1" />
                              Hapus
                            </Button>
                          </div>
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
