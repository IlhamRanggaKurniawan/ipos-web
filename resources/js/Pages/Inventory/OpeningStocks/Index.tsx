import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent, useEffect, useState } from 'react';

type Row = {
    id: number;
    item_id: number;
    item_code: string;
    item_name: string;
    unit: string | null;
    department_id: number;
    department: string | null;
    qty: string;
    unit_cost: string;
    value: string;
    as_of: string;
};
type LookupItem = { id: number; code: string; name: string; base_unit_id: number; units: { unit_id: number; name: string }[] };
type Props = {
    entities: Tab[];
    rows: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search?: string };
    departments: { id: number; code: string; name: string }[];
    can: { create: boolean; update: boolean; delete: boolean };
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const rupiah = (v: string) => Number(v).toLocaleString('id-ID');
const today = () => new Date().toISOString().slice(0, 10);

export default function Index({ entities, rows, filters, departments, can }: Props) {
    const { errors: pageErrors } = usePage<any>().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const [picked, setPicked] = useState<{ label: string; unit: string } | null>(null);
    const [q, setQ] = useState('');
    const [results, setResults] = useState<LookupItem[]>([]);
    const form = useForm({ item_id: '', department_id: '', qty: '', unit_cost: '', as_of: today() });
    const errors = form.errors as Record<string, string>;

    useEffect(() => {
        if (q.trim().length < 2) {
            setResults([]);
            return;
        }
        const t = setTimeout(() => {
            axios.get(route('master.items.lookup'), { params: { q, type: 'goods' } }).then((r) => setResults(r.data));
        }, 300);
        return () => clearTimeout(t);
    }, [q]);

    const open = (row: Row | 'new') => {
        form.clearErrors();
        setQ('');
        setResults([]);
        if (row === 'new') {
            form.setData({ item_id: '', department_id: departments[0] ? String(departments[0].id) : '', qty: '', unit_cost: '', as_of: today() });
            setPicked(null);
        } else {
            form.setData({
                item_id: String(row.item_id),
                department_id: String(row.department_id),
                qty: row.qty,
                unit_cost: row.unit_cost,
                as_of: row.as_of,
            });
            setPicked({ label: `${row.item_code} - ${row.item_name}`, unit: row.unit ?? '' });
        }
        setEditing(row);
    };

    const pick = (it: LookupItem) => {
        form.setData('item_id', String(it.id));
        setPicked({ label: `${it.code} - ${it.name}`, unit: it.units.find((u) => u.unit_id === it.base_unit_id)?.name ?? '' });
        setQ('');
        setResults([]);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') form.post(route('inventory.opening-stocks.store'), opts);
        else form.put(route('inventory.opening-stocks.update', (editing as Row).id), opts);
    };

    const remove = (row: Row) => {
        if (confirm(`Hapus saldo awal ${row.item_code}?`)) {
            router.delete(route('inventory.opening-stocks.destroy', row.id), { preserveScroll: true });
        }
    };

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('inventory.opening-stocks.index'), { search }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Persediaan</h2>}>
            <Head title="Saldo Awal Stok" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="opening-stocks" />

                <div className="flex items-center justify-between gap-2">
                    <form onSubmit={find} className="flex gap-2">
                        <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Kode atau nama item" className="rounded border-gray-300 text-sm" />
                        <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                    </form>
                    {can.create && (
                        <button onClick={() => open('new')} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">Tambah saldo awal</button>
                    )}
                </div>

                {pageErrors?.delete && <div className="text-sm text-red-600">{pageErrors.delete}</div>}
                {pageErrors?.stock && <div className="text-sm text-red-600">{pageErrors.stock}</div>}

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                {['Tanggal', 'Item', 'Gudang', 'Jumlah', 'Biaya/satuan', 'Nilai', ''].map((h) => (
                                    <th key={h} className="px-4 py-2">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-4 py-2">{r.as_of}</td>
                                    <td className="px-4 py-2">{r.item_code} - {r.item_name}</td>
                                    <td className="px-4 py-2">{r.department}</td>
                                    <td className="px-4 py-2">{r.qty} {r.unit}</td>
                                    <td className="px-4 py-2">{rupiah(r.unit_cost)}</td>
                                    <td className="px-4 py-2">{rupiah(r.value)}</td>
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        {can.update && <button onClick={() => open(r)} className="text-indigo-600">Ubah</button>}
                                        {can.delete && <button onClick={() => remove(r)} className="text-red-600">Hapus</button>}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-6 text-center text-gray-500">Belum ada saldo awal.</td>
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

            {editing && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <form onSubmit={submit} className="w-full max-w-lg space-y-3 rounded bg-white p-6 shadow">
                        <h3 className="font-semibold">{editing === 'new' ? 'Tambah saldo awal stok' : 'Ubah saldo awal stok'}</h3>

                        {Object.keys(errors).length > 0 && (
                            <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                                {Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}
                            </ul>
                        )}

                        <div className="relative">
                            <label className="block text-sm font-medium text-gray-700">
                                Item (barang)
                                <input className={inp} value={q} onChange={(e) => setQ(e.target.value)} placeholder={picked ? picked.label : 'Cari kode, nama, atau barcode...'} />
                            </label>
                            {picked && <p className="mt-1 text-xs text-gray-600">Terpilih: {picked.label}</p>}
                            {results.length > 0 && (
                                <ul className="absolute z-10 mt-1 max-h-56 w-full overflow-y-auto rounded border bg-white text-sm shadow">
                                    {results.map((r) => (
                                        <li key={r.id}>
                                            <button type="button" className="w-full px-3 py-1 text-left hover:bg-gray-100" onClick={() => pick(r)}>
                                                {r.code} - {r.name}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>

                        <label className="block text-sm font-medium text-gray-700">
                            Gudang
                            <select className={inp} value={form.data.department_id} onChange={(e) => form.setData('department_id', e.target.value)}>
                                {departments.map((d) => (
                                    <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                                ))}
                            </select>
                        </label>

                        <div className="grid grid-cols-2 gap-3">
                            <label className="block text-sm font-medium text-gray-700">
                                Jumlah {picked?.unit ? `(${picked.unit})` : '(satuan dasar)'}
                                <input type="number" step="any" className={inp} value={form.data.qty} onChange={(e) => form.setData('qty', e.target.value)} />
                            </label>
                            <label className="block text-sm font-medium text-gray-700">
                                Biaya per satuan dasar
                                <input type="number" step="any" className={inp} value={form.data.unit_cost} onChange={(e) => form.setData('unit_cost', e.target.value)} />
                            </label>
                        </div>

                        <label className="block text-sm font-medium text-gray-700">
                            Per tanggal
                            <input type="date" className={inp} value={form.data.as_of} onChange={(e) => form.setData('as_of', e.target.value)} />
                        </label>

                        <div className="flex justify-end gap-2 pt-2">
                            <button type="button" onClick={() => setEditing(null)} className="rounded px-3 py-1 text-sm text-gray-600">Batal</button>
                            <button disabled={form.processing} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">Simpan</button>
                        </div>
                    </form>
                </div>
            )}
        </AuthenticatedLayout>
    );
}