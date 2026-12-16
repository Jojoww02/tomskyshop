import { Head, Link, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { PageProps } from '@/types';
import { Card, CardContent } from '@/components/ui/card';

interface PaginationLink {
  url: string | null;
  label: string;
  active: boolean;
}

interface Paginated<T> {
  data: T[];
  links: PaginationLink[];
  total: number;
}

interface OrderRow {
  id: number;
  order_number: string;
  status: string;
  payment_status: string;
  payment_method: string | null;
  final_amount: number;
  created_at: string;
  game: { id: number; name: string; slug: string } | null;
  product: { id: number; name: string; slug: string } | null;
}

type OrdersIndexProps = PageProps<{
  orders: Paginated<OrderRow>;
}>;

function formatRupiah(value: number) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

export default function OrdersIndex() {
  const { orders } = usePage<OrdersIndexProps>().props;

  return (
    <AppLayout breadcrumbs={[{ title: 'Orders', href: '/orders' }]}>
      <Head title="Orders" />

      <div className="mx-auto w-full max-w-7xl min-w-0 overflow-x-clip px-3 sm:px-4 py-6 sm:py-8">
        <h1 className="font-orbitron text-2xl sm:text-3xl font-bold text-white">Riwayat Pesanan</h1>
        <p className="mt-1 text-[#8a8f9e]">Riwayat transaksi Anda.</p>

        <div className="mt-6 space-y-3">
          {orders.data.map((o) => (
            <Link key={o.id} href={`/orders/${o.order_number}`} className="block min-w-0">
              <Card className="min-w-0 overflow-hidden border-[#2a2d39] bg-[#232631]/80 transition hover:border-blue-500/40">
                <CardContent className="flex flex-col gap-2 p-4 sm:p-6 md:flex-row md:items-center md:justify-between min-w-0">
                  <div className="min-w-0">
                    <div className="text-xs sm:text-sm text-[#8a8f9e] break-all">{o.order_number}</div>
                    <div className="text-base sm:text-lg font-semibold text-white break-words">{o.game?.name ?? '-'}</div>
                    <div className="text-xs sm:text-sm text-[#8a8f9e] break-words">{o.product?.name ?? '-'}</div>
                  </div>
                  <div className="flex items-center justify-between md:block md:text-right pt-2 md:pt-0 border-t border-[#2a2d39] md:border-0">
                    <div className="text-base sm:text-lg font-bold text-white tabular-nums">{formatRupiah(o.final_amount)}</div>
                    <div className="md:mt-1 flex flex-wrap items-center justify-end gap-1.5 sm:gap-2 text-xs">
                      <span className="rounded-full bg-[#2a2d39] px-2 py-0.5 text-white">{o.status}</span>
                      <span className="rounded-full bg-[#2a2d39] px-2 py-0.5 text-white">{o.payment_status}</span>
                    </div>
                  </div>
                </CardContent>
              </Card>
            </Link>
          ))}
        </div>
      </div>
    </AppLayout>
  );
}

