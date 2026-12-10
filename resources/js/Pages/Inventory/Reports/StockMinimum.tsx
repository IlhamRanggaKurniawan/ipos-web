import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = { item_id: number; code: string; name: string; department: string | null; unit: string; stock: string; min_stock: string; shortage: string };
type Props = {
    entities: Tab[];
    rows: { data: Row[]; links: PageLink[] };
    filters: { mode: string; department_id: string; search: string };
    departments: { id: number; code: string; name: string }[];
};

const qty = (v: string) => Number(v).toLocaleString('id-ID', { maximumFractionDigits: 4 });

export default function StockMinimum({ entities, rows, filters, departments }: Props) {
    const [mode, setMode] = useState(filters.mode);
    const [departmentId, setDepartmentId] = useState(filters.department_id);
    const [search, setSearch] = useState(filters.search);

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('inventory.stock-minimum.index'), { mode, department_id: mode === 'department' ? departmentId : '', search }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Persediaan</h2>}>
            <Head title="Stok Minimum" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="stock-minimum" />

                <form onSubmit={find} className="flex flex-wrap items-center gap-2">
                    <select value={mode} onChange={(e) => setMode(e.target.value)} className="rounded border-gray-300 text-sm">
                        <option value="total">Stok total semua gudang</option>
                        <option value="department">Stok per gudang</option>
                    </select>
                    {mode === 'department' && (
                        <select value={departmentId} onChange={(e) => setDepartmentId(e.target.value)} className="rounded border-gray-300 text-sm">
                            <option value="">Semua gudang</option>
                            {departments.map((d) => (
                                <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                            ))}
                        </select>
                    )}
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Kode atau nama" className="rounded border-gray-300 text-sm" />
                    <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                </form>

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th className="px-4 py-2">Kode</th>
                                <th className="px-4 py-2">Nama</th>
                                {mode === 'department' && <th className="px-4 py-2">Gudang</th>}
                                <th className="px-4 py-2 text-right">Stok</th>
                                <th className="px-4 py-2 text-right">Minimum</th>
                                <th className="px-4 py-2 text-right">Kurang</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r, i) => (
                                <tr key={`${r.item_id}-${i}`} className="border-t">
                                    <td className="px-4 py-2">{r.code}</td>
                                    <td className="px-4 py-2">{r.name}</td>
                                    {mode === 'department' && <td className="px-4 py-2">{r.department}</td>}
                                    <td className="px-4 py-2 text-right">{qty(r.stock)} {r.unit}</td>
                                    <td className="px-4 py-2 text-right">{qty(r.min_stock)} {r.unit}</td>
                                    <td className="px-4 py-2 text-right font-medium text-red-600">{qty(r.shortage)} {r.unit}</td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-4 py-6 text-center text-gray-500">Tidak ada barang di bawah stok minimum.</td>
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