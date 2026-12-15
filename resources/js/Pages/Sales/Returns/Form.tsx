import SerialRow from '@/Components/SerialRow';
import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent, Fragment, useEffect, useState } from 'react';

type Row = { sale_line_id: string; label: string; unit: string; sold: string; returnable: string; qty: string; track_serial?: boolean; serial_options?: string[]; serials?: string[] };
type Doc = {
    id?: number;
    number?: string;
    date: string;
    customer_id: string;
    department_id: string;
    sale_id: string;
    refund_method: string;
    bank_id: string;
    memo: string;
    rows: Row[];
};
type SaleOption = { id: number; label: string; department_id: number; has_receivable: boolean };
type Props = {
    doc: Doc | null;
    customers: { id: number; code: string; name: string }[];
    departments: { id: number; code: string; name: string }[];
    banks: { id: number; name: string }[];
    entities: Tab[];
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const today = () => new Date().toISOString().slice(0, 10);

export default function Form({ doc, customers, departments, banks, entities }: Props) {
    const form = useForm<Doc>(
        doc ?? {
            date: today(),
            customer_id: customers[0] ? String(customers[0].id) : '',
            department_id: departments[0] ? String(departments[0].id) : '',
            sale_id: '',
            refund_method: 'cash',
            bank_id: '',
            memo: '',
            rows: [],
        },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const [sales, setSales] = useState<SaleOption[]>([]);

    useEffect(() => {
        if (!data.customer_id) return;
        axios.get(route('sales.returns.customer-sales'), { params: { customer_id: data.customer_id } }).then((r) => setSales(r.data));
    }, [data.customer_id]);

    useEffect(() => {
        if (!data.sale_id) {
            form.setData('rows', []);
            return;
        }
        axios
            .get(route('sales.returns.sale-lines'), { params: { sale_id: data.sale_id, return_id: doc?.id } })
            .then((r) => form.setData('rows', r.data));
    }, [data.sale_id]);

    const selectedSale = sales.find((s) => String(s.id) === data.sale_id);

    const pickSale = (id: string) => {
        const sale = sales.find((s) => String(s.id) === id);
        form.setData((d) => ({
            ...d,
            sale_id: id,
            department_id: sale ? String(sale.department_id) : d.department_id,
            refund_method: d.refund_method === 'receivable' && !sale?.has_receivable ? 'cash' : d.refund_method,
        }));
    };

    const setQty = (i: number, qty: string) => form.setData('rows', data.rows.map((r, x) => (x === i ? { ...r, qty } : r)));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            lines: d.rows.filter((r) => Number(r.qty) > 0).map((r) => ({ sale_line_id: r.sale_line_id, qty: r.qty, serials: r.serials ?? [] })),
        }));
        if (doc?.id) form.put(route('sales.returns.update', doc.id));
        else form.post(route('sales.returns.store'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Penjualan</h2>}>
            <Head title={doc ? 'Ubah Retur Jual' : 'Tambah Retur Jual'} />
            <form onSubmit={submit} className="mx-auto max-w-5xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="returns" />

                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}
                    </ul>
                )}

                <section className="grid grid-cols-1 gap-3 rounded bg-white p-4 shadow-sm md:grid-cols-3">
                    <label className="block text-sm font-medium text-gray-700">
                        Nomor
                        <input className={inp} disabled value={doc?.number ?? '(otomatis)'} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Tanggal
                        <input type="date" className={inp} value={data.date} onChange={(e) => form.setData('date', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Pelanggan
                        <select className={inp} value={data.customer_id}
                            onChange={(e) => form.setData((d) => ({ ...d, customer_id: e.target.value, sale_id: '' }))}>
                            {customers.map((c) => (
                                <option key={c.id} value={c.id}>{c.code} - {c.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700 md:col-span-2">
                        Penjualan asal
                        <select className={inp} value={data.sale_id} onChange={(e) => pickSale(e.target.value)}>
                            <option value="">Pilih penjualan...</option>
                            {sales.map((s) => (
                                <option key={s.id} value={s.id}>{s.label}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Gudang penerima retur
                        <select className={inp} value={data.department_id} onChange={(e) => form.setData('department_id', e.target.value)}>
                            {departments.map((d) => (
                                <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Pengembalian
                        <select className={inp} value={data.refund_method} onChange={(e) => form.setData('refund_method', e.target.value)}>
                            <option value="cash">Kas</option>
                            <option value="bank">Bank</option>
                            <option value="receivable" disabled={!selectedSale?.has_receivable && data.refund_method !== 'receivable'}>Potong piutang</option>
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
                    <label className="block text-sm font-medium text-gray-700 md:col-span-3">
                        Keterangan
                        <input className={inp} value={data.memo} onChange={(e) => form.setData('memo', e.target.value)} />
                    </label>
                </section>

                <section className="space-y-2 rounded bg-white p-4 shadow-sm">
                    <h3 className="font-semibold">Baris yang diretur</h3>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Item</th>
                                    <th className="pr-2">Dijual</th>
                                    <th className="pr-2">Dapat diretur</th>
                                    <th className="pr-2">Jumlah retur</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.rows.map((r, i) => (
                                    <Fragment key={r.sale_line_id}><tr>
                                        <td className="pr-2">{r.label}</td>
                                        <td className="pr-2">{r.sold} {r.unit}</td>
                                        <td className="pr-2">{r.returnable} {r.unit}</td>
                                        <td className="pr-2">
                                            <input type="number" step="any" min="0" className="w-32 rounded border-gray-300 text-sm" value={r.qty}
                                                onChange={(e) => setQty(i, e.target.value)} />
                                            <button type="button" className="ml-2 rounded bg-gray-100 px-2 py-1 text-xs" onClick={() => setQty(i, r.returnable)}>Semua</button>
                                        </td>
                                    </tr>
                                    {r.track_serial && Number(r.qty) > 0 && <SerialRow colSpan={4} itemId={r.sale_line_id} mode="list" options={r.serial_options ?? []} value={r.serials ?? []} onChange={(v) => form.setData('rows', data.rows.map((x, k) => (k === i ? { ...x, serials: v } : x)))} />}
                                    </Fragment>
                                ))}
                                {data.rows.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="py-4 text-center text-gray-500">
                                            {data.sale_id ? 'Tidak ada baris yang dapat diretur.' : 'Pilih penjualan asal.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <p className="text-xs text-gray-500">
                        Nilai pengembalian dihitung dari nilai bersih baris penjualan (termasuk porsi potongan faktur); stok kembali dengan HPP baris asal.
                    </p>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route('sales.returns.index')} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}