import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent, useEffect } from 'react';

type Row = { payable_id: string; label: string; purchase_date: string; due_date: string; outstanding: string; amount: string };
type Doc = {
    id?: number;
    number?: string;
    date: string;
    supplier_id: string;
    payment_method: string;
    bank_id: string;
    memo: string;
    allocations: Row[];
};
type Props = {
    doc: Doc | null;
    suppliers: { id: number; code: string; name: string }[];
    banks: { id: number; name: string }[];
    methods: { value: string; label: string }[];
    entities: Tab[];
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const small = 'rounded bg-gray-100 px-2 py-1 text-xs text-gray-700';
const today = () => new Date().toISOString().slice(0, 10);
const rupiah = (v: string | number) => Number(v).toLocaleString('id-ID');

export default function Form({ doc, suppliers, banks, methods, entities }: Props) {
    const form = useForm<Doc>(
        doc ?? {
            date: today(),
            supplier_id: suppliers[0] ? String(suppliers[0].id) : '',
            payment_method: 'cash',
            bank_id: '',
            memo: '',
            allocations: [],
        },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const needsBank = data.payment_method === 'debit' || data.payment_method === 'credit_card';

    useEffect(() => {
        if (!data.supplier_id) return;
        axios
            .get(route('purchasing.payments.payables'), { params: { supplier_id: data.supplier_id, payment_id: doc?.id } })
            .then((r) => form.setData('allocations', r.data));
    }, [data.supplier_id]);

    const setAmount = (i: number, amount: string) =>
        form.setData('allocations', data.allocations.map((a, x) => (x === i ? { ...a, amount } : a)));

    const payAll = () => form.setData('allocations', data.allocations.map((a) => ({ ...a, amount: a.outstanding })));

    const total = data.allocations.reduce((s, a) => s + (Number(a.amount) || 0), 0);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            allocations: d.allocations.filter((a) => Number(a.amount) > 0).map((a) => ({ payable_id: a.payable_id, amount: a.amount })),
        }));
        if (doc?.id) form.put(route('purchasing.payments.update', doc.id));
        else form.post(route('purchasing.payments.store'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pembelian</h2>}>
            <Head title={doc ? 'Ubah Pembayaran Hutang' : 'Tambah Pembayaran Hutang'} />
            <form onSubmit={submit} className="mx-auto max-w-5xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="payments" />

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
                        Supplier
                        <select className={inp} value={data.supplier_id} onChange={(e) => form.setData('supplier_id', e.target.value)}>
                            {suppliers.map((s) => (
                                <option key={s.id} value={s.id}>{s.code} - {s.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Pembayaran
                        <select className={inp} value={data.payment_method} onChange={(e) => form.setData('payment_method', e.target.value)}>
                            {methods.map((m) => (
                                <option key={m.value} value={m.value}>{m.label}</option>
                            ))}
                        </select>
                    </label>
                    {needsBank && (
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

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <div className="flex items-center justify-between">
                        <h3 className="font-semibold">Faktur beredar</h3>
                        <button type="button" className={small} onClick={payAll}>Lunasi semua</button>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Faktur</th>
                                    <th className="pr-2">Tanggal</th>
                                    <th className="pr-2">Jatuh tempo</th>
                                    <th className="pr-2 text-right">Sisa hutang</th>
                                    <th className="pr-2">Dibayar</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {data.allocations.map((a, i) => (
                                    <tr key={a.payable_id}>
                                        <td className="pr-2">{a.label}</td>
                                        <td className="pr-2">{a.purchase_date}</td>
                                        <td className="pr-2">{a.due_date}</td>
                                        <td className="pr-2 text-right">{rupiah(a.outstanding)}</td>
                                        <td className="pr-2">
                                            <input type="number" step="any" className="w-40 rounded border-gray-300 text-sm" value={a.amount}
                                                onChange={(e) => setAmount(i, e.target.value)} />
                                        </td>
                                        <td>
                                            <button type="button" className={small} onClick={() => setAmount(i, a.outstanding)}>Lunasi</button>
                                        </td>
                                    </tr>
                                ))}
                                {data.allocations.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="py-4 text-center text-gray-500">Supplier ini tidak memiliki hutang beredar.</td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="text-right text-sm">
                        Total pembayaran: <span className="text-base font-semibold">{rupiah(total)}</span>
                    </div>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route('purchasing.payments.index')} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}