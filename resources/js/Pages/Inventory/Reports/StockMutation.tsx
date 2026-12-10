import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = { item_id: number; code: string; name: string; unit: string; opening: string; in: string; out: string; closing: string; control: string };
type Props = {
    entities: Tab[];
    rows: { data: Row[]; links: PageLink[] };
    filters: { department_id: string; from: string; to: string; search: string };
    departments: { id: number; code: string; name: string }[];
};

const qty = (v: string) => Number(v).toLocaleString('id-ID', { maximumFractionDigits: 4 });

export default function StockMutation({ entities, rows, filters, departments }: Props) {
    const { errors } = usePage<any>().props;
    const [departmentId, setDepartmentId] = useState(filters.department_id);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [search, setSearch] = useState(filters.search);

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('inventory.stock-mutation.index'), { department_id: departmentId, from, to, search }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Persediaan</h2>}>
            <Head title="Mutasi Stok" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="stock-mutation" />

                <form onSubmit={find} className="flex flex-wrap items-end gap-2">
                    <label className="text-sm text-gray-700">
                        Dari
                        <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="mt-1 block rounded border-gray-300 text-sm" />
                    </label>
                    <label className="text-sm text-gray-700">
                        Sampai
                        <input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="mt-1 block rounded border-gray-300 text-sm" />
                    </label>
                    <select value={departmentId} onChange={(e) => setDepartmentId(e.target.value)} className="rounded border-gray-300 text-sm">
                        <option value="">Semua gudang</option>
                        {departments.map((d) => (
                            <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                        ))}
                    </select>
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Kode atau nama" className="rounded border-gray-300 text-sm" />
                    <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Tampilkan</button>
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
                                <th className="px-4 py-2">Kode</th>
                                <th className="px-4 py-2">Nama</th>
                                <th className="px-4 py-2 text-right">Awal</th>
                                <th className="px-4 py-2 text-right">Masuk</th>
                                <th className="px-4 py-2 text-right">Keluar</th>
                                <th className="px-4 py-2 text-right">Akhir</th>
                                <th className="px-4 py-2">Kontrol</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={r.item_id} className="border-t">
                                    <td className="px-4 py-2">{r.code}</td>
                                    <td className="px-4 py-2">{r.name}</td>
                                    <td className="px-4 py-2 text-right">{qty(r.opening)} {r.unit}</td>
                                    <td className="px-4 py-2 text-right">{qty(r.in)}</td>
                                    <td className="px-4 py-2 text-right">{qty(r.out)}</td>
                                    <td className="px-4 py-2 text-right font-medium">{qty(r.closing)} {r.unit}</td>
                                    <td className="px-4 py-2">
                                        {r.control === '' ? (
                                            <span className="text-green-600">Sesuai</span>
                                        ) : (
                                            <span className="text-red-600">Selisih {qty(r.control)} terhadap saldo</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-6 text-center text-gray-500">Tidak ada mutasi pada periode ini.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <Pagination links={rows.links} />
            </div>
        </AuthenticatedLayout>
    );
}