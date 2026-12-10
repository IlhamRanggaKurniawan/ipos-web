import ItemPicker, { LookupItem } from '@/Components/ItemPicker';
import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = { id: number; number: string; date: string; supplier: string; unit: string; qty: string; price: string; discount: string; unit_cost: string };
type Props = {
    entities: Tab[];
    filters: { item_id: string; supplier_id: string; from: string; to: string };
    item: { id: number; label: string } | null;
    rows: { data: Row[]; links: PageLink[] } | null;
    summary: { count: number; min: string; max: string; latest: string } | null;
    suppliers: { id: number; code: string; name: string }[];
};

const rupiah = (v: string) => (v === '' ? '-' : Number(v).toLocaleString('id-ID', { maximumFractionDigits: 4 }));

export default function PriceHistory({ entities, filters, item, rows, summary, suppliers }: Props) {
    const { errors } = usePage<any>().props;
    const [picked, setPicked] = useState<{ id: string; label: string } | null>(item ? { id: String(item.id), label: item.label } : null);
    const [supplierId, setSupplierId] = useState(filters.supplier_id);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const show = (e: FormEvent) => {
        e.preventDefault();
        if (!picked) return;
        router.get(route('purchasing.price-history.index'), { item_id: picked.id, supplier_id: supplierId, from, to }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pembelian</h2>}>
            <Head title="Riwayat Harga Beli" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="price-history" />

                <form onSubmit={show} className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-4">
                        <div className="md:col-span-2">
                            <label className="block text-sm font-medium text-gray-700">Item</label>
                            <div className="mt-1">
                                <ItemPicker onPick={(it: LookupItem) => setPicked({ id: String(it.id), label: `${it.code} - ${it.name}` })} />
                            </div>
                            <p className="mt-1 text-xs text-gray-600">{picked ? `Terpilih: ${picked.label}` : 'Belum ada item dipilih.'}</p>
                        </div>
                        <label className="block text-sm font-medium text-gray-700">
                            Supplier
                            <select className="mt-1 w-full rounded border-gray-300 text-sm" value={supplierId} onChange={(e) => setSupplierId(e.target.value)}>
                                <option value="">Semua supplier</option>
                                {suppliers.map((s) => (
                                    <option key={s.id} value={s.id}>{s.code} - {s.name}</option>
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
                            ['Pembelian', String(summary.count)],
                            ['Biaya terakhir / satuan dasar', rupiah(summary.latest)],
                            ['Terendah', rupiah(summary.min)],
                            ['Tertinggi', rupiah(summary.max)],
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
                                        {['Tanggal', 'Faktur', 'Supplier', 'Jumlah', 'Harga/satuan', 'Diskon %', 'Biaya/satuan dasar'].map((h, i) => (
                                            <th key={h} className={`px-4 py-2 ${i >= 3 ? 'text-right' : ''}`}>{h}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.data.map((r) => (
                                        <tr key={r.id} className="border-t">
                                            <td className="px-4 py-2">{r.date}</td>
                                            <td className="px-4 py-2">{r.number}</td>
                                            <td className="px-4 py-2">{r.supplier}</td>
                                            <td className="px-4 py-2 text-right">{rupiah(r.qty)} {r.unit}</td>
                                            <td className="px-4 py-2 text-right">{rupiah(r.price)}</td>
                                            <td className="px-4 py-2 text-right">{r.discount || '-'}</td>
                                            <td className="px-4 py-2 text-right font-medium">{rupiah(r.unit_cost)}</td>
                                        </tr>
                                    ))}
                                    {rows.data.length === 0 && (
                                        <tr>
                                            <td colSpan={7} className="px-4 py-6 text-center text-gray-500">Belum ada pembelian untuk filter ini.</td>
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