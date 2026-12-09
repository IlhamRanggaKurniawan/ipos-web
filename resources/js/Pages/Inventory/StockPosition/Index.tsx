import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = { item_id: number; department_id: number; code: string; name: string; department: string; unit: string; qty: string; value: string };
type Props = {
    entities: Tab[];
    rows: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search?: string; department_id?: string; show_zero?: boolean };
    departments: { id: number; code: string; name: string }[];
};

const rupiah = (v: string) => Number(v).toLocaleString('id-ID');

export default function Index({ entities, rows, filters, departments }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [departmentId, setDepartmentId] = useState(filters.department_id ?? '');
    const [showZero, setShowZero] = useState(!!filters.show_zero);

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            route('inventory.stock-position.index'),
            { search, department_id: departmentId, show_zero: showZero ? 1 : 0 },
            { preserveState: true },
        );
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Persediaan</h2>}>
            <Head title="Posisi Stok" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="stock-position" />

                <form onSubmit={find} className="flex flex-wrap items-center gap-2">
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Kode atau nama" className="rounded border-gray-300 text-sm" />
                    <select value={departmentId} onChange={(e) => setDepartmentId(e.target.value)} className="rounded border-gray-300 text-sm">
                        <option value="">Semua gudang</option>
                        {departments.map((d) => (
                            <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                        ))}
                    </select>
                    <label className="flex items-center gap-1 text-sm text-gray-600">
                        <input type="checkbox" checked={showZero} onChange={(e) => setShowZero(e.target.checked)} />
                        Tampilkan stok 0
                    </label>
                    <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                </form>

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                {['Kode', 'Nama', 'Gudang', 'Stok (satuan dasar)', 'Nilai (FIFO)'].map((h) => (
                                    <th key={h} className="px-4 py-2">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={`${r.item_id}-${r.department_id}`} className="border-t">
                                    <td className="px-4 py-2">{r.code}</td>
                                    <td className="px-4 py-2">{r.name}</td>
                                    <td className="px-4 py-2">{r.department}</td>
                                    <td className="px-4 py-2">{r.qty} {r.unit}</td>
                                    <td className="px-4 py-2">{rupiah(r.value)}</td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="px-4 py-6 text-center text-gray-500">Belum ada stok.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap gap-1">
                    {rows.links.map((l, i) =>
                        l.url ? (
                            <Link key={i} href={l.url} className={`rounded px-3 py-1 text-sm ${l.active ? 'bg-indigo-600 text-white' : 'bg-white shadow-sm'}`}
                                dangerouslySetInnerHTML={{ __html: l.label }} />
                        ) : (
                            <span key={i} className="px-3 py-1 text-sm text-gray-400" dangerouslySetInnerHTML={{ __html: l.label }} />
                        ),
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}