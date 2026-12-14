import ItemPicker, { LookupItem } from '@/Components/ItemPicker';
import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = { id: number; number: string; date: string; customer: string; unit: string; qty: string; price: string; discount: string; effective: string };
type Props = {
    entities: Tab[];
    filters: { item_id: string; customer_id: string; from: string; to: string };
    item: { id: number; label: string } | null;
    rows: { data: Row[]; links: PageLink[] } | null;
    summary: { count: number; min: string; max: string; latest: string } | null;
    customers: { id: number; code: string; name: string }[];
};

const fmt = (v: string) => (v === '' ? '-' : Number(v).toLocaleString('id-ID', { maximumFractionDigits: 4 }));

export default function PriceHistory({ entities, filters, item, rows, summary, customers }: Props) {
    const { errors } = usePage<any>().props;
    const [picked, setPicked] = useState<{ id: string; label: string } | null>(item ? { id: String(item.id), label: item.label } : null);
    const [customerId, setCustomerId] = useState(filters.customer_id);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const show = (e: FormEvent) => {
        e.preventDefault();
        if (!picked) return;
        router.get(route('sales.price-history.index'), { item_id: picked.id, customer_id: customerId, from, to }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Penjualan</h2>}>
            <Head title="Riwayat Harga Jual" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="price-history" />

                <form onSubmit={show} className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-4">
                        <div className="md:col-span-2">
                            <label className="block text-sm font-medium text-gray-700">Item</label>
                            <div className="mt-1">
                                <ItemPicker type="" onPick={(it: LookupItem) => setPicked({ id: String(it.id), label: `${it.code} - ${it.name}` })} />
                            </div>
                            <p className="mt-1 text-xs text-gray-600">{picked ? `Terpilih: ${picked.label}` : 'Belum ada item dipilih.'}</p>
                        </div>
                        <label className="block text-sm font-medium text-gray-700">
                            Pelanggan
                            <select className="mt-1 w-full rounded border-gray-300 text-sm" value={customerId} onChange={(e) => setCustomerId(e.target.value)}>
                                <option value="">Semua pelanggan</option>
                                {customers.map((c) => (
                                    <option key={c.id} value={c.id}>{c.code} - {c.name}</option>
                                ))}
                            </select>
                        </label>
                        <div className="grid grid-cols-2 gap-2">
                            <label className="block text-sm font-medium text-gray-700">
                                Dari
                                <input type="date" className="mt-1 w-full rounded border-gray-300 text-sm" value={from} onChange={(e) => setFrom(e.target.value)} />
                            </label>
                            <label className="block text-sm font-medium text-gray-700">
                                Sampai
                                <input type="date" className="mt-1 w-full rounded border-gray-300 text-sm" value={to} onChange={(e) => setTo(e.target.value)} />
                            </label>
                        </div>
                    </div>
                    {Object.values(errors ?? {}).length > 0 && (
                        <ul className="list-disc pl-6 text-sm text-red-600">
                            {Object.values(errors as Record<string, string>).map((m, i) => <li key={i}>{m}</li>)}
                        </ul>
                    )}
                    <div className="flex justify-end">
                        <button disabled={!picked} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white disabled:opacity-50">Tampilkan</button>
                    </div>
                </form>

                {summary && (
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                        {[
                            ['Penjualan', String(summary.count)],
                            ['Harga efektif terakhir / satuan dasar', fmt(summary.latest)],
                            ['Terendah', fmt(summary.min)],
                            ['Tertinggi', fmt(summary.max)],
                        ].map(([label, value]) => (
                            <div key={label} className="rounded bg-white p-3 shadow-sm">
                                <div className="text-xs text-gray-500">{label}</div>
                                <div className="text-lg font-semibold">{value}</div>
                            </div>
                        ))}
                    </div>
                )}

                {rows && (
                    <>
                        <div className="overflow-x-auto rounded bg-white shadow-sm">
                            <table className="min-w-full text-sm">
                                <thead className="bg-gray-50 text-left text-gray-600">
                                    <tr>
                                        {['Tanggal', 'Faktur', 'Pelanggan', 'Jumlah', 'Harga/satuan', 'Diskon %', 'Harga efektif/satuan dasar'].map((h, i) => (
                                            <th key={h} className={`px-4 py-2 ${i >= 3 ? 'text-right' : ''}`}>{h}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.data.map((r) => (
                                        <tr key={r.id} className="border-t">
                                            <td className="px-4 py-2">{r.date}</td>
                                            <td className="px-4 py-2">{r.number}</td>
                                            <td className="px-4 py-2">{r.customer}</td>
                                            <td className="px-4 py-2 text-right">{fmt(r.qty)} {r.unit}</td>
                                            <td className="px-4 py-2 text-right">{fmt(r.price)}</td>
                                            <td className="px-4 py-2 text-right">{r.discount || '-'}</td>
                                            <td className="px-4 py-2 text-right font-medium">{fmt(r.effective)}</td>
                                        </tr>
                                    ))}
                                    {rows.data.length === 0 && (
                                        <tr>
                                            <td colSpan={7} className="px-4 py-6 text-center text-gray-500">Belum ada penjualan untuk filter ini.</td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <Pagination links={rows.links} />
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}