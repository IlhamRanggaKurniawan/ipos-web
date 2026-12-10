import ItemPicker, { LookupItem } from '@/Components/ItemPicker';
import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = {
    date: string;
    document: string;
    reversal: boolean;
    department: string | null;
    in: string;
    out: string;
    unit_cost: string;
    balance: string;
    balance_value: string;
};
type Result = {
    opening: { qty: string; value: string };
    rows: Row[];
    closing: { qty: string; value: string };
    truncated: boolean;
};
type Props = {
    entities: Tab[];
    filters: { item_id: string; department_id: string; from: string; to: string };
    item: { id: number; label: string; unit: string | null } | null;
    result: Result | null;
    departments: { id: number; code: string; name: string }[];
};

const rupiah = (v: string) => Number(v).toLocaleString('id-ID');
const qty = (v: string) => (v === '' ? '' : Number(v).toLocaleString('id-ID', { maximumFractionDigits: 4 }));

export default function StockCard({ entities, filters, item, result, departments }: Props) {
    const { errors } = usePage<any>().props;
    const [picked, setPicked] = useState<{ id: string; label: string } | null>(item ? { id: String(item.id), label: item.label } : null);
    const [departmentId, setDepartmentId] = useState(filters.department_id);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const show = (e: FormEvent) => {
        e.preventDefault();
        if (!picked) return;
        router.get(route('inventory.stock-card.index'), { item_id: picked.id, department_id: departmentId, from, to }, { preserveState: true });
    };

    const allDepartments = departmentId === '';

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Persediaan</h2>}>
            <Head title="Kartu Stok" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="stock-card" />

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
                            Gudang
                            <select className="mt-1 w-full rounded border-gray-300 text-sm" value={departmentId} onChange={(e) => setDepartmentId(e.target.value)}>
                                <option value="">Semua gudang</option>
                                {departments.map((d) => (
                                    <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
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

                {result && (
                    <div className="overflow-x-auto rounded bg-white shadow-sm">
                        <table className="min-w-full text-sm">
                            <thead className="bg-gray-50 text-left text-gray-600">
                                <tr>
                                    <th className="px-4 py-2">Tanggal</th>
                                    <th className="px-4 py-2">Dokumen</th>
                                    {allDepartments && <th className="px-4 py-2">Gudang</th>}
                                    <th className="px-4 py-2 text-right">Masuk</th>
                                    <th className="px-4 py-2 text-right">Keluar</th>
                                    <th className="px-4 py-2 text-right">Biaya/satuan</th>
                                    <th className="px-4 py-2 text-right">Saldo ({item?.unit})</th>
                                    <th className="px-4 py-2 text-right">Nilai saldo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr className="border-t bg-gray-50 font-medium">
                                    <td className="px-4 py-2" colSpan={allDepartments ? 6 : 5}>Saldo awal</td>
                                    <td className="px-4 py-2 text-right">{qty(result.opening.qty) || 0}</td>
                                    <td className="px-4 py-2 text-right">{rupiah(result.opening.value)}</td>
                                </tr>
                                {result.rows.map((r, i) => (
                                    <tr key={i} className="border-t">
                                        <td className="px-4 py-2">{r.date}</td>
                                        <td className="px-4 py-2">
                                            {r.document}
                                            {r.reversal && <span className="ml-1 text-xs text-amber-700">(pembatalan)</span>}
                                        </td>
                                        {allDepartments && <td className="px-4 py-2">{r.department}</td>}
                                        <td className="px-4 py-2 text-right">{qty(r.in)}</td>
                                        <td className="px-4 py-2 text-right">{qty(r.out)}</td>
                                        <td className="px-4 py-2 text-right">{rupiah(r.unit_cost)}</td>
                                        <td className="px-4 py-2 text-right">{qty(r.balance) || 0}</td>
                                        <td className="px-4 py-2 text-right">{rupiah(r.balance_value)}</td>
                                    </tr>
                                ))}
                                <tr className="border-t bg-gray-50 font-medium">
                                    <td className="px-4 py-2" colSpan={allDepartments ? 6 : 5}>Saldo akhir</td>
                                    <td className="px-4 py-2 text-right">{qty(result.closing.qty) || 0}</td>
                                    <td className="px-4 py-2 text-right">{rupiah(result.closing.value)}</td>
                                </tr>
                            </tbody>
                        </table>
                        {result.truncated && (
                            <p className="p-3 text-xs text-amber-700">Hanya 2.000 baris pertama yang ditampilkan; persempit rentang tanggal.</p>
                        )}
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}