import { Head, Link, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { PageProps } from '@/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Checkbox } from '@/components/ui/checkbox';
import { ArrowLeft, Save } from 'lucide-react';

type Mode = 'create' | 'edit';

interface PromoEditData {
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
}

type AdminPromoFormProps = PageProps<{
  mode: Mode;
  promo: PromoEditData | null;
}>;

function toDatetimeLocal(value: string | null) {
  if (!value) return '';
  const date = new Date(value);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export default function AdminPromoForm() {
  const { mode, promo } = usePage<AdminPromoFormProps>().props;

  const form = useForm({
    code: promo?.code ?? '',
    name: promo?.name ?? '',
    description: promo?.description ?? '',
    type: (promo?.type ?? 'percentage') as 'percentage' | 'fixed',
    discount_value: promo?.discount_value ?? 5,
    min_order_amount: promo?.min_order_amount ?? 20000,
    max_discount: promo?.max_discount ?? ('' as number | ''),
    usage_limit: promo?.usage_limit ?? ('' as number | ''),
    start_date: toDatetimeLocal(promo?.start_date ?? null),
    end_date: toDatetimeLocal(promo?.end_date ?? null),
    is_active: promo?.is_active ?? true,
  });

  const title = mode === 'create' ? 'Buat Kupon Baru' : `Edit Kupon ${promo?.code ?? ''}`;

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'Admin', href: '/admin' },
        { title: 'Kupon & Promo', href: '/admin/promos' },
        { title, href: mode === 'create' ? '/admin/promos/create' : `/admin/promos/${promo?.id}/edit` },
      ]}
    >
      <Head title={`Admin - ${title}`} />

      <div className="mx-auto w-full max-w-3xl px-4 py-8">
        <div className="mb-6 flex items-center justify-between">
          <div>
            <h1 className="font-orbitron text-3xl font-bold text-white">{title}</h1>
            <p className="mt-1 text-slate-400">
              Atur besaran diskon, minimal belanja, dan batas potongan maksimal agar keuntungan tetap terjaga.
            </p>
          </div>
          <Link href="/admin/promos">
            <Button variant="outline" className="border-slate-700 text-slate-200 hover:bg-slate-800 cursor-pointer">
              <ArrowLeft className="h-4 w-4 mr-1" />
              Kembali
            </Button>
          </Link>
        </div>

        <Card className="border-slate-800 bg-slate-900/80">
          <CardContent className="p-6">
            <form
              onSubmit={(e) => {
                e.preventDefault();
                if (mode === 'create') {
                  form.post('/admin/promos');
                } else {
                  form.put(`/admin/promos/${promo?.id}`);
                }
              }}
              className="space-y-6"
            >
              <div className="grid gap-4 md:grid-cols-2">
                <div className="space-y-2">
                  <Label htmlFor="code">Kode Kupon</Label>
                  <Input
                    id="code"
                    placeholder="Contoh: HEMAT5"
                    value={form.data.code}
                    onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                  />
                  {form.errors.code && <div className="text-sm text-red-400">{form.errors.code}</div>}
                </div>

                <div className="space-y-2">
                  <Label htmlFor="name">Nama Promo</Label>
                  <Input
                    id="name"
                    placeholder="Contoh: Diskon Akhir Pekan 5%"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                  />
                  {form.errors.name && <div className="text-sm text-red-400">{form.errors.name}</div>}
                </div>

                <div className="space-y-2">
                  <Label htmlFor="type">Tipe Potongan</Label>
                  <select
                    id="type"
                    value={form.data.type}
                    onChange={(e) => form.setData('type', e.target.value as 'percentage' | 'fixed')}
                    className="h-10 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white cursor-pointer"
                  >
                    <option value="percentage">Persentase (%)</option>
                    <option value="fixed">Nominal Tetap (Rp)</option>
                  </select>
                  {form.errors.type && <div className="text-sm text-red-400">{form.errors.type}</div>}
                </div>

                <div className="space-y-2">
                  <Label htmlFor="discount_value">
                    {form.data.type === 'percentage' ? 'Nilai Diskon (%)' : 'Nilai Potongan (Rp)'}
                  </Label>
                  <Input
                    id="discount_value"
                    type="number"
                    min={1}
                    max={form.data.type === 'percentage' ? 100 : undefined}
                    value={form.data.discount_value}
                    onChange={(e) => form.setData('discount_value', Number(e.target.value))}
                  />
                  <div className="text-xs text-slate-400">
                    Tips: pastikan diskon lebih kecil dari margin produk (misal ≤ 5%) agar tidak jual rugi.
                  </div>
                  {form.errors.discount_value && <div className="text-sm text-red-400">{form.errors.discount_value}</div>}
                </div>

                <div className="space-y-2">
                  <Label htmlFor="min_order_amount">Minimal Belanja (Rp)</Label>
                  <Input
                    id="min_order_amount"
                    type="number"
                    min={0}
                    value={form.data.min_order_amount}
                    onChange={(e) => form.setData('min_order_amount', Number(e.target.value))}
                  />
                  {form.errors.min_order_amount && <div className="text-sm text-red-400">{form.errors.min_order_amount}</div>}
                </div>

                {form.data.type === 'percentage' && (
                  <div className="space-y-2">
                    <Label htmlFor="max_discount">Maksimal Potongan (Rp, opsional)</Label>
                    <Input
                      id="max_discount"
                      type="number"
                      min={0}
                      placeholder="Contoh: 5000"
                      value={form.data.max_discount}
                      onChange={(e) => form.setData('max_discount', e.target.value === '' ? '' : Number(e.target.value))}
                    />
                    {form.errors.max_discount && <div className="text-sm text-red-400">{form.errors.max_discount}</div>}
                  </div>
                )}

                <div className="space-y-2">
                  <Label htmlFor="usage_limit">Batas Kuota Pemakaian (opsional)</Label>
                  <Input
                    id="usage_limit"
                    type="number"
                    min={1}
                    placeholder="Kosongkan untuk tanpa batas"
                    value={form.data.usage_limit}
                    onChange={(e) => form.setData('usage_limit', e.target.value === '' ? '' : Number(e.target.value))}
                  />
                  {form.errors.usage_limit && <div className="text-sm text-red-400">{form.errors.usage_limit}</div>}
                </div>

                <div className="space-y-2">
                  <Label htmlFor="start_date">Mulai Berlaku (opsional)</Label>
                  <Input
                    id="start_date"
                    type="datetime-local"
                    value={form.data.start_date}
                    onChange={(e) => form.setData('start_date', e.target.value)}
                  />
                  {form.errors.start_date && <div className="text-sm text-red-400">{form.errors.start_date}</div>}
                </div>

                <div className="space-y-2">
                  <Label htmlFor="end_date">Berakhir Pada (opsional)</Label>
                  <Input
                    id="end_date"
                    type="datetime-local"
                    value={form.data.end_date}
                    onChange={(e) => form.setData('end_date', e.target.value)}
                  />
                  {form.errors.end_date && <div className="text-sm text-red-400">{form.errors.end_date}</div>}
                </div>
              </div>

              <div className="space-y-2">
                <Label htmlFor="description">Deskripsi (opsional)</Label>
                <textarea
                  id="description"
                  value={form.data.description}
                  onChange={(e) => form.setData('description', e.target.value)}
                  className="min-h-24 w-full rounded-lg border border-slate-700 bg-slate-950 p-3 text-sm text-white"
                />
                {form.errors.description && <div className="text-sm text-red-400">{form.errors.description}</div>}
              </div>

              <div className="flex items-center gap-3 rounded-lg border border-slate-800 bg-slate-950 p-3">
                <Checkbox
                  id="is_active"
                  checked={form.data.is_active}
                  onCheckedChange={(v) => form.setData('is_active', Boolean(v))}
                />
                <Label htmlFor="is_active" className="text-slate-200 cursor-pointer">
                  Aktifkan Kupon Ini
                </Label>
              </div>

              <div className="flex justify-end">
                <Button type="submit" disabled={form.processing} className="bg-blue-600 hover:bg-blue-500 text-white cursor-pointer">
                  <Save className="h-4 w-4 mr-1.5" />
                  {mode === 'create' ? 'Simpan Kupon' : 'Update Kupon'}
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
