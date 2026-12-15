import SerialRow from '@/Components/SerialRow';
import ItemPicker, { LookupItem } from '@/Components/ItemPicker';
import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent, Fragment } from 'react';

type Line = {
    item_id: string;
    label: string;
    unit_id: string;
    qty: string;
    price: string;
    disc1: string;
    disc2: string;
    disc3: string;
    order_line_id?: string;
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
    payment_method: string;
    bank_id: string;
    due_days: string;
    supplier_invoice: string;
    order_id?: string;
    order_number?: string;
    deposit?: string;
    discount: string;
    memo: string;
    lines: Line[];
};
type Props = {
    doc: Doc | null;
    suppliers: { id: number; code: string; name: string }[];
    departments: { id: number; code: string; name: string }[];
    banks: { id: number; name: string }[];
    methods: { value: string; label: string }[];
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

export default function Form({ doc, suppliers, departments, banks, methods, defaultDueDays, entities }: Props) {
    const form = useForm<Doc>(
        doc ?? {
            date: today(),
            supplier_id: suppliers[0] ? String(suppliers[0].id) : '',
            department_id: departments[0] ? String(departments[0].id) : '',
            payment_method: 'cash',
            bank_id: '',
            due_days: '',
            supplier_invoice: '',
            discount: '',
            memo: '',
            lines: [],
        },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const needsBank = data.payment_method === 'debit' || data.payment_method === 'credit_card';

    // Perkiraan tampilan; angka final dihitung server (pembulatan sesuai pengaturan).
    const lineNet = (l: Line) =>
        num(l.qty) * num(l.price) * (1 - num(l.disc1) / 100) * (1 - num(l.disc2) / 100) * (1 - num(l.disc3) / 100);
    const subtotal = data.lines.reduce((s, l) => s + lineNet(l), 0);
    const total = subtotal - num(data.discount);

    const addLine = (it: LookupItem) =>
        form.setData('lines', [
            ...data.lines,
            { item_id: String(it.id), label: `${it.code} - ${it.name}`, unit_id: String(it.base_unit_id), qty: '1', price: '', disc1: '', disc2: '', disc3: '', units: it.units, track_serial: it.track_serial, serials: [] },
        ]);

    const setLine = (i: number, p: Partial<Line>) => form.setData('lines', patch(data.lines, i, p));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (doc?.id) form.put(route('purchasing.documents.update', { kind: 'purchases', id: doc.id }));
        else form.post(route('purchasing.documents.store', 'purchases'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pembelian</h2>}>
            <Head title={doc ? 'Ubah Pembelian' : 'Tambah Pembelian'} />
            <form onSubmit={submit} className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="purchases" />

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
                        <select className={inp} value={data.supplier_id} onChange={(e) => form.setData('supplier_id', e.target.value)}>
                            {suppliers.map((s) => (
                                <option key={s.id} value={s.id}>{s.code} - {s.name}</option>
                            ))}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Gudang penerima
                        <select className={inp} value={data.department_id} onChange={(e) => form.setData('department_id', e.target.value)}>
                            {departments.map((d) => (
                                <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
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
                    {data.payment_method === 'credit' && (
                        <label className="block text-sm font-medium text-gray-700">
                            Jatuh tempo (hari)
                            <input type="number" min={0} max={100} className={inp} placeholder={`Bawaan ${defaultDueDays}`} value={data.due_days}
                                onChange={(e) => form.setData('due_days', e.target.value)} />
                        </label>
                    )}
                    <label className="block text-sm font-medium text-gray-700">
                        No. faktur supplier
                        <input className={inp} value={data.supplier_invoice} onChange={(e) => form.setData('supplier_invoice', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Potongan faktur (Rp)
                        <input type="number" step="any" className={inp} value={data.discount} onChange={(e) => form.setData('discount', e.target.value)} />
                    </label>
                    <div className="md:col-span-4">
                        <label className="block text-sm font-medium text-gray-700">
                            Keterangan
                            <input className={inp} value={data.memo} onChange={(e) => form.setData('memo', e.target.value)} />
                        </label>
                    </div>
                </section>

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <div className="max-w-md">
                        <ItemPicker onPick={addLine} />
                    </div>

                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Item</th>
                                    <th className="pr-2">Satuan</th>
                                    <th className="pr-2">Jumlah</th>
                                    <th className="pr-2">Harga/satuan</th>
                                    <th className="pr-2">Disk 1 %</th>
                                    <th className="pr-2">Disk 2 %</th>
                                    <th className="pr-2">Disk 3 %</th>
                                    <th className="pr-2 text-right">Jumlah (perkiraan)</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {data.lines.map((l, i) => (
                                    <Fragment key={i}><tr>
                                        <td className="pr-2">{l.label}</td>
                                        <td className="pr-2">
                                            <select className={cell} value={l.unit_id} onChange={(e) => setLine(i, { unit_id: e.target.value })}>
                                                {l.units.map((u) => (
                                                    <option key={u.unit_id} value={u.unit_id}>{u.name}</option>
                                                ))}
                                            </select>
                                        </td>
                                        {(['qty', 'price', 'disc1', 'disc2', 'disc3'] as const).map((k) => (
                                            <td key={k} className="pr-2">
                                                <input type="number" step="any" className={cell} value={l[k]} onChange={(e) => setLine(i, { [k]: e.target.value })} />
                                            </td>
                                        ))}
                                        <td className="pr-2 text-right">{rupiah(lineNet(l))}</td>
                                        <td>
                                            <button type="button" className={small} onClick={() => form.setData('lines', data.lines.filter((_, x) => x !== i))}>Hapus</button>
                                        </td>
                                    </tr>
                                    {l.track_serial && <SerialRow colSpan={9} itemId={l.item_id} mode="free" value={l.serials ?? []} onChange={(v) => setLine(i, { serials: v })} />}
                                    </Fragment>
                                ))}
                                {data.lines.length === 0 && (
                                    <tr>
                                        <td colSpan={9} className="py-4 text-center text-gray-500">Cari item untuk menambah baris.</td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="space-y-1 text-right text-sm">
                        <div>Subtotal: <span className="font-medium">{rupiah(subtotal)}</span></div>
                        <div>Potongan faktur: <span className="font-medium">{rupiah(num(data.discount))}</span></div>
                        {num(data.deposit ?? '0') > 0 && data.order_id && <div>DP pesanan {data.order_number} (tersedia): <span className="font-medium">-{rupiah(Math.min(num(data.deposit ?? '0'), total))}</span></div>}
                        <div>Total (perkiraan): <span className="text-base font-semibold">{rupiah(total)}</span></div>
                    </div>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route('purchasing.documents.index', 'purchases')} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}