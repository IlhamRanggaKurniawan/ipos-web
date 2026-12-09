import ItemPicker, { LookupItem } from '@/Components/ItemPicker';
import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent } from 'react';

type Line = {
    item_id: string;
    label: string;
    unit_id: string;
    qty: string;
    unit_cost: string;
    units: { unit_id: number; name: string }[];
};
type Doc = {
    id?: number;
    number?: string;
    date: string;
    department_id: string;
    from_department_id: string;
    to_department_id: string;
    memo: string;
    lines: Line[];
};
type Dept = { id: number; code: string; name: string };
type Props = { kind: string; label: string; doc: Doc | null; departments: Dept[]; entities: Tab[] };

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const small = 'rounded bg-gray-100 px-2 py-1 text-xs text-gray-700';
const today = () => new Date().toISOString().slice(0, 10);

function patch<T>(list: T[], i: number, p: Partial<T>): T[] {
    return list.map((r, idx) => (idx === i ? { ...r, ...p } : r));
}

export default function Form({ kind, label, doc, departments, entities }: Props) {
    const isTransfer = kind === 'transfer';
    const isOpname = kind === 'opname';
    const needsCost = kind === 'adjustment-in';
    const first = departments[0] ? String(departments[0].id) : '';
    const second = departments[1] ? String(departments[1].id) : first;

    const form = useForm<Doc>(
        doc ?? { date: today(), department_id: first, from_department_id: first, to_department_id: second, memo: '', lines: [] },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;

    const addLine = (it: LookupItem) => {
        if (data.lines.some((l) => l.item_id === String(it.id))) return;
        form.setData('lines', [
            ...data.lines,
            {
                item_id: String(it.id),
                label: `${it.code} - ${it.name}`,
                unit_id: String(it.base_unit_id),
                qty: isOpname ? '0' : '1',
                unit_cost: '',
                units: it.units,
            },
        ]);
    };

    const loadStock = () => {
        if (data.lines.length > 0 && !confirm('Ganti semua baris dengan stok gudang ini?')) return;
        axios.get(route('inventory.opname.load'), { params: { department_id: data.department_id } }).then((r) => form.setData('lines', r.data));
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (doc?.id) form.put(route('inventory.documents.update', { kind, id: doc.id }));
        else form.post(route('inventory.documents.store', kind));
    };

    const deptSelect = (key: 'department_id' | 'from_department_id' | 'to_department_id', title: string) => (
        <label className="block text-sm font-medium text-gray-700">
            {title}
            <select className={inp} value={data[key]} onChange={(e) => form.setData(key, e.target.value)}>
                {departments.map((d) => (
                    <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                ))}
            </select>
        </label>
    );

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Persediaan</h2>}>
            <Head title={doc ? `Ubah ${label}` : `Tambah ${label}`} />
            <form onSubmit={submit} className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active={kind} />

                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}
                    </ul>
                )}

                <section className="grid grid-cols-1 gap-3 rounded bg-white p-4 shadow-sm md:grid-cols-4">
                    <label className="block text-sm font-medium text-gray-700">
                        Nomor
                        <input className={inp} disabled value={doc?.number ?? '(otomatis)'} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Tanggal
                        <input type="date" className={inp} value={data.date} onChange={(e) => form.setData('date', e.target.value)} />
                    </label>
                    {isTransfer ? (
                        <>
                            {deptSelect('from_department_id', 'Dari gudang')}
                            {deptSelect('to_department_id', 'Ke gudang')}
                        </>
                    ) : (
                        deptSelect('department_id', 'Gudang')
                    )}
                    <div className="md:col-span-4">
                        <label className="block text-sm font-medium text-gray-700">
                            Keterangan
                            <input className={inp} value={data.memo} onChange={(e) => form.setData('memo', e.target.value)} />
                        </label>
                    </div>
                </section>

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <div className="flex items-center justify-between gap-3">
                        <div className="w-full max-w-md">
                            <ItemPicker onPick={addLine} />
                        </div>
                        {isOpname && (
                            <button type="button" className={small} onClick={loadStock}>Muat stok gudang</button>
                        )}
                    </div>

                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Item</th>
                                    <th className="pr-2">Satuan</th>
                                    <th className="pr-2">{isOpname ? 'Jumlah fisik' : 'Jumlah'}</th>
                                    {needsCost && <th className="pr-2">Harga per satuan</th>}
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {data.lines.map((l, i) => (
                                    <tr key={l.item_id}>
                                        <td className="pr-2">{l.label}</td>
                                        <td className="pr-2">
                                            <select className={inp} value={l.unit_id} onChange={(e) => form.setData('lines', patch(data.lines, i, { unit_id: e.target.value }))}>
                                                {l.units.map((u) => (
                                                    <option key={u.unit_id} value={u.unit_id}>{u.name}</option>
                                                ))}
                                            </select>
                                        </td>
                                        <td className="pr-2">
                                            <input type="number" step="any" className={inp} value={l.qty}
                                                onChange={(e) => form.setData('lines', patch(data.lines, i, { qty: e.target.value }))} />
                                        </td>
                                        {needsCost && (
                                            <td className="pr-2">
                                                <input type="number" step="any" className={inp} value={l.unit_cost}
                                                    onChange={(e) => form.setData('lines', patch(data.lines, i, { unit_cost: e.target.value }))} />
                                            </td>
                                        )}
                                        <td>
                                            <button type="button" className={small}
                                                onClick={() => form.setData('lines', data.lines.filter((_, x) => x !== i))}>Hapus</button>
                                        </td>
                                    </tr>
                                ))}
                                {data.lines.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="py-4 text-center text-gray-500">Cari item untuk menambah baris.</td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    {isOpname && (
                        <p className="text-xs text-gray-500">
                            Selisih dihitung saat disimpan: fisik lebih besar dari stok sistem menjadi stok masuk, lebih kecil menjadi stok keluar (FIFO).
                        </p>
                    )}
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route('inventory.documents.index', kind)} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}