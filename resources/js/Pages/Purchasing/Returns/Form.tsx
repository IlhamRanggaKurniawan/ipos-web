import SerialRow from '@/Components/SerialRow';
import ItemPicker, { LookupItem } from '@/Components/ItemPicker';
import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent, Fragment, useEffect, useState } from 'react';

type Line = {
    item_id: string;
    label: string;
    unit_id: string;
    qty: string;
    purchase_line_id: string;
    track_serial?: boolean;
    serials?: string[];
    units: { unit_id: number; name: string }[];
};
type Doc = {
    id?: number;
    number?: string;
    date: string;
    supplier_id: string;
    department_id: string;
    purchase_id: string;
    refund_method: string;
    bank_id: string;
    memo: string;
    lines: Line[];
};
type PurchaseOption = { id: number; label: string; department_id: number; payment_method: string };
type Props = {
    doc: Doc | null;
    suppliers: { id: number; code: string; name: string }[];
    departments: { id: number; code: string; name: string }[];
    banks: { id: number; name: string }[];
    entities: Tab[];
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const small = 'rounded bg-gray-100 px-2 py-1 text-xs text-gray-700';
const today = () => new Date().toISOString().slice(0, 10);

function patch<T>(list: T[], i: number, p: Partial<T>): T[] {
    return list.map((r, idx) => (idx === i ? { ...r, ...p } : r));
}

export default function Form({ doc, suppliers, departments, banks, entities }: Props) {
    const form = useForm<Doc>(
        doc ?? {
            date: today(),
            supplier_id: suppliers[0] ? String(suppliers[0].id) : '',
            department_id: departments[0] ? String(departments[0].id) : '',
            purchase_id: '',
            refund_method: 'cash',
            bank_id: '',
            memo: '',
            lines: [],
        },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const [purchases, setPurchases] = useState<PurchaseOption[]>([]);

    useEffect(() => {
        if (!data.supplier_id) return;
        axios.get(route('purchasing.supplier-purchases'), { params: { supplier_id: data.supplier_id } }).then((r) => setPurchases(r.data));
    }, [data.supplier_id]);

    const loadFromPurchase = () => {
        if (!data.purchase_id) return;
        if (data.lines.length > 0 && !confirm('Ganti semua baris dengan baris pembelian asal?')) return;
        axios.get(route('purchasing.purchase-lines'), { params: { purchase_id: data.purchase_id } }).then((r) => {
            const p = purchases.find((x) => String(x.id) === data.purchase_id);
            form.setData((d) => ({ ...d, lines: r.data, department_id: p ? String(p.department_id) : d.department_id }));
        });
    };

    const addLine = (it: LookupItem) =>
        form.setData('lines', [
            ...data.lines,
            { item_id: String(it.id), label: `${it.code} - ${it.name}`, unit_id: String(it.base_unit_id), qty: '1', purchase_line_id: '', track_serial: it.track_serial, serials: [], units: it.units },
        ]);

    const setLine = (i: number, p: Partial<Line>) => form.setData('lines', patch(data.lines, i, p));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (doc?.id) form.put(route('purchasing.documents.update', { kind: 'returns', id: doc.id }));
        else form.post(route('purchasing.documents.store', 'returns'));
    };

    const fromPurchase = data.purchase_id !== '';

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pembelian</h2>}>
            <Head title={doc ? 'Ubah Retur Beli' : 'Tambah Retur Beli'} />
            <form onSubmit={submit} className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="returns" />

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
                    <label className="block text-sm font-medium text-gray-700">
                        Supplier
                        <select className={inp} value={data.supplier_id} onChange={(e) => form.setData((d) => ({ ...d, supplier_id: e.target.value, purchase_id: '' }))}>
                            {suppliers.map((s) => (
                                <option key={s.id} value={s.id}>{s.code} - {s.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Gudang asal barang
                        <select className={inp} value={data.department_id} onChange={(e) => form.setData('department_id', e.target.value)}>
                            {departments.map((d) => (
                                <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                            ))}
                        </select>
                    </label>
                    <div className="md:col-span-2">
                        <label className="block text-sm font-medium text-gray-700">
                            Pembelian asal (opsional)
                            <select className={inp} value={data.purchase_id} onChange={(e) => form.setData('purchase_id', e.target.value)}>
                                <option value="">Tanpa pembelian asal</option>
                                {purchases.map((p) => (
                                    <option key={p.id} value={p.id}>{p.label}</option>
                                ))}
                            </select>
                        </label>
                    </div>
                    <div className="flex items-end">
                        <button type="button" className={small} disabled={!fromPurchase} onClick={loadFromPurchase}>Muat baris pembelian</button>
                    </div>
                    <label className="block text-sm font-medium text-gray-700">
                        Pengembalian
                        <select className={inp} value={data.refund_method} onChange={(e) => form.setData('refund_method', e.target.value)}>
                            <option value="cash">Kas</option>
                            <option value="bank">Bank</option>
                            <option value="payable" disabled={!fromPurchase}>Potong hutang</option>
                        </select>
                    </label>
                    {data.refund_method === 'bank' && (
                        <label className="block text-sm font-medium text-gray-700">
                            Bank
                            <select className={inp} value={data.bank_id} onChange={(e) => form.setData('bank_id', e.target.value)}>
                                <option value="">Pilih bank...</option>
                                {banks.map((b) => (
                                    <option key={b.id} value={b.id}>{b.name}</option>
                                ))}
                            </select>
                        </label>
                    )}
                    <div className="md:col-span-4">
                        <label className="block text-sm font-medium text-gray-700">
                            Keterangan
                            <input className={inp} value={data.memo} onChange={(e) => form.setData('memo', e.target.value)} />
                        </label>
                    </div>
                </section>

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    {!fromPurchase && (
                        <div className="max-w-md">
                            <ItemPicker onPick={addLine} />
                        </div>
                    )}

                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Item</th>
                                    <th className="pr-2">Satuan</th>
                                    <th className="pr-2">Jumlah retur</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {data.lines.map((l, i) => (
                                    <Fragment key={i}><tr>
                                        <td className="pr-2">{l.label}</td>
                                        <td className="pr-2">
                                            <select className={inp} value={l.unit_id} disabled={l.purchase_line_id !== ''}
                                                onChange={(e) => setLine(i, { unit_id: e.target.value })}>
                                                {l.units.map((u) => (
                                                    <option key={u.unit_id} value={u.unit_id}>{u.name}</option>
                                                ))}
                                            </select>
                                        </td>
                                        <td className="pr-2">
                                            <input type="number" step="any" className={inp} value={l.qty} onChange={(e) => setLine(i, { qty: e.target.value })} />
                                        </td>
                                        <td>
                                            <button type="button" className={small} onClick={() => form.setData('lines', data.lines.filter((_, x) => x !== i))}>Hapus</button>
                                        </td>
                                    </tr>
                                    {l.track_serial && <SerialRow colSpan={4} itemId={l.item_id} mode="stock" departmentId={data.department_id} value={l.serials ?? []} onChange={(v) => setLine(i, { serials: v })} />}
                                    </Fragment>
                                ))}
                                {data.lines.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="py-4 text-center text-gray-500">
                                            {fromPurchase ? 'Klik "Muat baris pembelian".' : 'Cari item untuk menambah baris.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <p className="text-xs text-gray-500">
                        Nilai retur dihitung dari harga pokok barang yang dikeluarkan (lapisan pembelian asal lebih dulu, selain itu FIFO).
                    </p>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route('purchasing.documents.index', 'returns')} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}