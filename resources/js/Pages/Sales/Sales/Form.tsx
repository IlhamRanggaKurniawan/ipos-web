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
    price: string;
    disc1: string;
    disc2: string;
    disc3: string;
    line_discount: string;
    order_line_id?: string;
    track_serial?: boolean;
    serials?: string[];
    units: { unit_id: number; name: string }[];
};
type Payment = { method: string; bank_id: string; amount: string };
type SalesShare = { salesperson_id: string; share_pct: string };
type Doc = {
    id?: number;
    number?: string;
    date: string;
    customer_id: string;
    department_id: string;
    due_days: string;
    discount: string;
    memo: string;
    salespeople: SalesShare[];
    redeem_points: string;
    order_id?: string;
    order_number?: string;
    deposit?: string;
    lines: Line[];
    payments: Payment[];
};
type Props = {
    doc: Doc | null;
    customers: { id: number; code: string; name: string; points: number; point_value: string }[];
    salespeople: { id: number; code: string; name: string }[];
    departments: { id: number; code: string; name: string }[];
    banks: { id: number; name: string }[];
    methods: { value: string; label: string }[];
    defaultCustomerId: number | null;
    defaultDueDays: number;
    entities: Tab[];
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const cell = 'w-full rounded border-gray-300 text-sm';
const small = 'rounded bg-gray-100 px-2 py-1 text-xs text-gray-700';
const today = () => new Date().toISOString().slice(0, 10);
const num = (v: string) => Number(v) || 0;
const rupiah = (v: number) => Math.round(v).toLocaleString('id-ID');

function patch<T>(list: T[], i: number, p: Partial<T>): T[] {
    return list.map((r, idx) => (idx === i ? { ...r, ...p } : r));
}

export default function Form({ doc, customers, salespeople, departments, banks, methods, defaultCustomerId, defaultDueDays, entities }: Props) {
    const firstCustomer = defaultCustomerId ? String(defaultCustomerId) : customers[0] ? String(customers[0].id) : '';
    const form = useForm<Doc>(
        doc ?? {
            date: today(),
            customer_id: firstCustomer,
            department_id: departments[0] ? String(departments[0].id) : '',
            due_days: '',
            discount: '',
            memo: '',
            salespeople: [],
            redeem_points: '',
            lines: [],
            payments: [{ method: 'cash', bank_id: '', amount: '' }],
        },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const [quoteError, setQuoteError] = useState('');

    const lineTotal = (l: Line) =>
        num(l.qty) * num(l.price) * (1 - num(l.disc1) / 100) * (1 - num(l.disc2) / 100) * (1 - num(l.disc3) / 100) - num(l.line_discount);
    const subtotal = data.lines.reduce((s, l) => s + lineTotal(l), 0);
    const customer = customers.find((c) => String(c.id) === data.customer_id);
    const pointValue = num(customer?.point_value ?? '0');
    const pointDiscount = pointValue > 0 ? num(data.redeem_points) * pointValue : 0;
    const shareSum = data.salespeople.reduce((s, x) => s + num(x.share_pct), 0);
    const deposit = data.order_id ? Math.min(num(data.deposit ?? '0'), Math.max(0, subtotal - num(data.discount) - pointDiscount)) : 0; // BR-09: DP pesanan mengurangi tagihan
    const total = subtotal - num(data.discount) - pointDiscount - deposit;
    const paid = data.payments.reduce((s, p) => s + num(p.amount), 0);
    const hasCredit = data.payments.some((p) => p.method === 'credit' && num(p.amount) > 0);

    // Bila hanya ada satu baris pembayaran, jumlahnya otomatis mengikuti total (perkiraan).
    useEffect(() => {
        if (data.payments.length === 1) {
            form.setData('payments', [{ ...data.payments[0], amount: total > 0 ? String(Math.round(total)) : '' }]);
        }
    }, [Math.round(total), data.payments.length]);

    const fetchQuote = (line: Line, customerId: string) =>
        axios
            .get(route('sales.quote'), { params: { item_id: line.item_id, unit_id: line.unit_id, qty: line.qty || 1, customer_id: customerId } })
            .then((r) => {
                setQuoteError('');
                return { price: r.data.price, disc1: r.data.disc1, disc2: r.data.disc2, disc3: r.data.disc3 };
            })
            .catch((e) => {
                setQuoteError(e.response?.data?.errors?.price?.[0] ?? 'Harga belum diatur untuk item ini; isi harga manual.');
                return {};
            });

    const requote = (i: number, line: Line, customerId = data.customer_id) =>
        fetchQuote(line, customerId).then((q) =>
            form.setData((d) => ({ ...d, lines: patch(d.lines, i, q as Partial<Line>) })),
        );

    const addLine = (it: LookupItem) => {
        const line: Line = {
            item_id: String(it.id),
            label: `${it.code} - ${it.name}`,
            unit_id: String(it.base_unit_id),
            qty: '1',
            price: '',
            disc1: '',
            disc2: '',
            disc3: '',
            line_discount: '',
            track_serial: it.track_serial,
            serials: [],
            units: it.units,
        };
        const index = data.lines.length;
        form.setData('lines', [...data.lines, line]);
        fetchQuote(line, data.customer_id).then((q) =>
            form.setData((d) => ({ ...d, lines: patch(d.lines, index, q as Partial<Line>) })),
        );
    };

    const changeCustomer = (customerId: string) => {
        form.setData('customer_id', customerId);
        data.lines.forEach((l, i) => requote(i, l, customerId));
    };

    const setLine = (i: number, p: Partial<Line>) => form.setData('lines', patch(data.lines, i, p));
    const setPayment = (i: number, p: Partial<Payment>) => form.setData('payments', patch(data.payments, i, p));

    const remainderFor = (i: number) =>
        String(Math.max(0, Math.round(total - data.payments.reduce((s, p, x) => (x === i ? s : s + num(p.amount)), 0))));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (doc?.id) form.put(route('sales.documents.update', doc.id));
        else form.post(route('sales.documents.store'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Penjualan</h2>}>
            <Head title={doc?.id ? 'Ubah Penjualan' : 'Tambah Penjualan'} />
            <form onSubmit={submit} className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="sales" />

                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}
                    </ul>
                )}
                {quoteError && <p className="rounded bg-amber-50 p-2 text-sm text-amber-800">{quoteError}</p>}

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
                        Pelanggan
                        <select className={inp} value={data.customer_id} onChange={(e) => changeCustomer(e.target.value)}>
                            {customers.map((c) => (
                                <option key={c.id} value={c.id}>{c.code} - {c.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Gudang
                        <select className={inp} value={data.department_id} onChange={(e) => form.setData('department_id', e.target.value)}>
                            {departments.map((d) => (
                                <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Potongan faktur (Rp)
                        <input type="number" step="any" className={inp} value={data.discount} onChange={(e) => form.setData('discount', e.target.value)} />
                    </label>
                    {hasCredit && (
                        <label className="block text-sm font-medium text-gray-700">
                            Jatuh tempo (hari)
                            <input type="number" min={0} max={100} className={inp} placeholder={`Bawaan ${defaultDueDays}`} value={data.due_days}
                                onChange={(e) => form.setData('due_days', e.target.value)} />
                        </label>
                    )}
                    {pointValue > 0 && (
                        <label className="block text-sm font-medium text-gray-700">
                            Tukar poin (saldo {customer?.points ?? 0}, 1 poin = Rp {rupiah(pointValue)})
                            <input type="number" min={0} className={inp} value={data.redeem_points} onChange={(e) => form.setData('redeem_points', e.target.value)} />
                        </label>
                    )}
                    <div className="space-y-1 md:col-span-4">
                        <div className="flex items-center gap-2 text-sm font-medium text-gray-700">
                            Sales (maks. 4, total 100%)
                            {data.salespeople.length < 4 && (
                                <button type="button" className={small} onClick={() => form.setData('salespeople', [...data.salespeople, { salesperson_id: '', share_pct: data.salespeople.length === 0 ? '100' : '' }])}>+ Sales</button>
                            )}
                            {data.salespeople.length > 0 && <span className={shareSum === 100 ? 'text-green-700' : 'text-red-600'}>Total {shareSum}%</span>}
                        </div>
                        {data.salespeople.map((s, i) => (
                            <div key={i} className="flex gap-2">
                                <select className="rounded border-gray-300 text-sm" value={s.salesperson_id} onChange={(e) => form.setData('salespeople', patch(data.salespeople, i, { salesperson_id: e.target.value }))}>
                                    <option value="">Pilih sales...</option>
                                    {salespeople.map((p) => <option key={p.id} value={p.id}>{p.code} - {p.name}</option>)}
                                </select>
                                <input type="number" step="any" className="w-24 rounded border-gray-300 text-sm" placeholder="%" value={s.share_pct} onChange={(e) => form.setData('salespeople', patch(data.salespeople, i, { share_pct: e.target.value }))} />
                                <button type="button" className={small} onClick={() => form.setData('salespeople', data.salespeople.filter((_, x) => x !== i))}>Hapus</button>
                            </div>
                        ))}
                    </div>
                    <div className="md:col-span-4">
                        <label className="block text-sm font-medium text-gray-700">
                            Keterangan
                            <input className={inp} value={data.memo} onChange={(e) => form.setData('memo', e.target.value)} />
                        </label>
                    </div>
                </section>

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <div className="max-w-md">
                        <ItemPicker onPick={addLine} type="" />
                    </div>

                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Item</th>
                                    <th className="pr-2">Satuan</th>
                                    <th className="pr-2">Jumlah</th>
                                    <th className="pr-2">Harga</th>
                                    <th className="pr-2">Disk 1 %</th>
                                    <th className="pr-2">Disk 2 %</th>
                                    <th className="pr-2">Disk 3 %</th>
                                    <th className="pr-2">Potongan</th>
                                    <th className="pr-2 text-right">Jumlah (perkiraan)</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {data.lines.map((l, i) => (
                                    <Fragment key={i}><tr>
                                        <td className="pr-2">{l.label}</td>
                                        <td className="pr-2">
                                            <select className={cell} value={l.unit_id}
                                                onChange={(e) => {
                                                    const next = { ...l, unit_id: e.target.value };
                                                    setLine(i, { unit_id: e.target.value });
                                                    requote(i, next);
                                                }}>
                                                {l.units.map((u) => (
                                                    <option key={u.unit_id} value={u.unit_id}>{u.name}</option>
                                                ))}
                                            </select>
                                        </td>
                                        <td className="pr-2">
                                            <input type="number" step="any" className={cell} value={l.qty}
                                                onChange={(e) => setLine(i, { qty: e.target.value })}
                                                onBlur={() => requote(i, l)} />
                                        </td>
                                        {(['price', 'disc1', 'disc2', 'disc3', 'line_discount'] as const).map((k) => (
                                            <td key={k} className="pr-2">
                                                <input type="number" step="any" className={cell} value={l[k]} onChange={(e) => setLine(i, { [k]: e.target.value })} />
                                            </td>
                                        ))}
                                        <td className="pr-2 text-right">{rupiah(lineTotal(l))}</td>
                                        <td>
                                            <button type="button" className={small} onClick={() => form.setData('lines', data.lines.filter((_, x) => x !== i))}>Hapus</button>
                                        </td>
                                    </tr>
                                    {l.track_serial && <SerialRow colSpan={10} itemId={l.item_id} mode="stock" departmentId={data.department_id} value={l.serials ?? []} onChange={(v) => setLine(i, { serials: v })} />}
                                    </Fragment>
                                ))}
                                {data.lines.length === 0 && (
                                    <tr>
                                        <td colSpan={10} className="py-4 text-center text-gray-500">Cari item untuk menambah baris.</td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="space-y-1 text-right text-sm">
                        <div>Subtotal: <span className="font-medium">{rupiah(subtotal)}</span></div>
                        <div>Potongan faktur: <span className="font-medium">{rupiah(num(data.discount))}</span></div>
                        {deposit > 0 && <div>DP pesanan {data.order_number}: <span className="font-medium">-{rupiah(deposit)}</span></div>}
                        {pointDiscount > 0 && <div>Potongan poin: <span className="font-medium">{rupiah(pointDiscount)}</span></div>}
                        <div>{deposit > 0 ? 'Sisa dibayar (perkiraan)' : 'Total (perkiraan)'}: <span className="text-base font-semibold">{rupiah(total)}</span></div>
                    </div>
                </section>

                <section className="space-y-2 rounded bg-white p-4 shadow-sm">
                    <div className="flex items-center justify-between">
                        <h3 className="font-semibold">Pembayaran</h3>
                        <button type="button" className={small} onClick={() => form.setData('payments', [...data.payments, { method: 'cash', bank_id: '', amount: '' }])}>
                            + Metode
                        </button>
                    </div>

                    {data.payments.map((p, i) => (
                        <div key={i} className="flex flex-wrap items-center gap-2">
                            <select className="rounded border-gray-300 text-sm" value={p.method} onChange={(e) => setPayment(i, { method: e.target.value })}>
                                {methods.map((m) => (
                                    <option key={m.value} value={m.value}>{m.label}</option>
                                ))}
                            </select>
                            {(p.method === 'debit' || p.method === 'credit_card') && (
                                <select className="rounded border-gray-300 text-sm" value={p.bank_id} onChange={(e) => setPayment(i, { bank_id: e.target.value })}>
                                    <option value="">Pilih bank...</option>
                                    {banks.map((b) => (
                                        <option key={b.id} value={b.id}>{b.name}</option>
                                    ))}
                                </select>
                            )}
                            <input type="number" step="any" className="w-40 rounded border-gray-300 text-sm" placeholder="Jumlah" value={p.amount}
                                onChange={(e) => setPayment(i, { amount: e.target.value })} />
                            <button type="button" className={small} onClick={() => setPayment(i, { amount: remainderFor(i) })}>Isi sisa</button>
                            {data.payments.length > 1 && (
                                <button type="button" className={small} onClick={() => form.setData('payments', data.payments.filter((_, x) => x !== i))}>Hapus</button>
                            )}
                        </div>
                    ))}

                    <div className={`text-sm ${Math.round(paid) === Math.round(total) ? 'text-green-700' : 'text-red-600'}`}>
                        Dibayar {rupiah(paid)} dari total {rupiah(total)}
                        {Math.round(paid) !== Math.round(total) && ` (selisih ${rupiah(total - paid)})`}
                    </div>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route('sales.documents.index')} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}