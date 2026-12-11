import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import Receipt, { ReceiptData } from '@/Components/Receipt';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent, useState } from 'react';

type Row = { id: number; number: string; date: string; time: string | null; cashier: string | null; customer: string | null; methods: string; total: string };
type Props = {
    entities: Tab[];
    rows: { data: Row[]; links: PageLink[] };
    filters: { search?: string };
    can: { delete: boolean };
};

const rupiah = (v: string) => Number(v).toLocaleString('id-ID');

export default function History({ entities, rows, filters, can }: Props) {
    const { errors } = usePage<any>().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const [receipt, setReceipt] = useState<ReceiptData | null>(null);
    const [width, setWidth] = useState<58 | 80>(localStorage.getItem('pos.width') === '58' ? 58 : 80);

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('sales.pos.history'), { search }, { preserveState: true });
    };

    const reprint = (row: Row) => axios.get(route('sales.pos.receipt', row.id)).then((r) => setReceipt(r.data));

    const cancel = (row: Row) => {
        if (confirm(`Batalkan penjualan kasir ${row.number}? Stok dan jurnalnya akan dibalik.`)) {
            router.delete(route('sales.pos.cancel', row.id), { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Penjualan</h2>}>
            <Head title="Riwayat Kasir" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="pos-history" />

                <form onSubmit={find} className="flex gap-2">
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Nomor struk" className="rounded border-gray-300 text-sm" />
                    <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                </form>

                {Object.values(errors ?? {}).length > 0 && (
                    <ul className="list-disc pl-6 text-sm text-red-600">
                        {Object.values(errors as Record<string, string>).map((m, i) => <li key={i}>{m}</li>)}
                    </ul>
                )}

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                {['Nomor', 'Tanggal', 'Jam', 'Kasir', 'Pelanggan', 'Pembayaran', 'Total', ''].map((h) => (
                                    <th key={h} className="px-4 py-2">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-4 py-2">{r.number}</td>
                                    <td className="px-4 py-2">{r.date}</td>
                                    <td className="px-4 py-2">{r.time}</td>
                                    <td className="px-4 py-2">{r.cashier ?? '-'}</td>
                                    <td className="px-4 py-2">{r.customer}</td>
                                    <td className="px-4 py-2">{r.methods || '-'}</td>
                                    <td className="px-4 py-2 text-right">{rupiah(r.total)}</td>
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        <button onClick={() => reprint(r)} className="text-indigo-600">Cetak ulang</button>
                                        {can.delete && <button onClick={() => cancel(r)} className="text-red-600">Batalkan</button>}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={8} className="px-4 py-6 text-center text-gray-500">Belum ada penjualan kasir.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <Pagination links={rows.links} />
            </div>

            {receipt && (
                <Receipt
                    data={receipt}
                    width={width}
                    onWidth={(w) => {
                        setWidth(w);
                        localStorage.setItem('pos.width', String(w));
                    }}
                    onClose={() => setReceipt(null)}
                />
            )}
        </AuthenticatedLayout>
    );
}