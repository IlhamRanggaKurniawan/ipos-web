import ItemPicker, { LookupItem } from '@/Components/ItemPicker';
import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent } from 'react';

type Line = { item_id: string; label: string; unit_id: string; qty: string; price: string; disc1: string; disc2: string; disc3: string; line_discount: string; units: { unit_id: number; name: string }[] };
type Deposit = { date: string; method: string; bank_id: string; amount: string };
type Doc = { id?: number; number?: string; date: string; party_id: string; department_id: string; discount: string; memo: string; lines: Line[]; deposits: Deposit[] };
type Props = {
    kind: 'sale' | 'purchase';
    title: string;
    partyLabel: string;
    active: string;
    module: string;
    doc: Doc | null;
    parties: { id: number; code: string; name: string }[];
    departments: { id: number; code: string; name: string }[];
    banks: { id: number; name: string }[];
    methods: { value: string; label: string }[];
    entities: Tab[];
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const cell = 'w-full rounded border-gray-300 text-sm';
const small = 'rounded bg-gray-100 px-2 py-1 text-xs text-gray-700';
const today = () => new Date().toISOString().slice(0, 10);
const num = (v: string) => Number(v) || 0;
const rupiah = (v: number) => Math.round(v).toLocaleString('id-ID');
const patch = <T,>(list: T[], i: number, p: Partial<T>): T[] => list.map((r, idx) => (idx === i ? { ...r, ...p } : r));

export default function Form({ kind, title, partyLabel, active, module, doc, parties, departments, banks, methods, entities }: Props) {
    const form = useForm<Doc>(
        doc ?? { date: today(), party_id: parties[0] ? String(parties[0].id) : '', department_id: departments[0] ? String(departments[0].id) : '', discount: '', memo: '', lines: [], deposits: [] },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;

    const lineTotal = (l: Line) => num(l.qty) * num(l.price) * (1 - num(l.disc1) / 100) * (1 - num(l.disc2) / 100) * (1 - num(l.disc3) / 100) - num(l.line_discount);
    const subtotal = data.lines.reduce((s, l) => s + lineTotal(l), 0);
    const total = subtotal - num(data.discount);
    const deposit = data.deposits.reduce((s, d) => s + num(d.amount), 0);

    const quote = (line: Line, partyId: string) =>
        kind !== 'sale'
            ? Promise.resolve({})
            : axios.get(route('sales.quote'), { params: { item_id: line.item_id, unit_id: line.unit_id, qty: line.qty || 1, customer_id: partyId } })
                .then((r) => ({ price: r.data.price, disc1: r.data.disc1, disc2: r.data.disc2, disc3: r.data.disc3 }))
                .catch(() => ({}));

    const requote = (i: number, line: Line) => quote(line, data.party_id).then((q) => form.setData((d) => ({ ...d, lines: patch(d.lines, i, q as Partial<Line>) })));

    const addLine = (it: LookupItem) => {
        const line: Line = { item_id: String(it.id), label: `${it.code} - ${it.name}`, unit_id: String(it.base_unit_id), qty: '1', price: '', disc1: '', disc2: '', disc3: '', line_discount: '', units: it.units };
        const index = data.lines.length;
        form.setData('lines', [...data.lines, line]);
        quote(line, data.party_id).then((q) => form.setData((d) => ({ ...d, lines: patch(d.lines, index, q as Partial<Line>) })));
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (doc?.id) form.put(route(`${module}.orders.update`, doc.id));
        else form.post(route(`${module}.orders.store`));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">{kind === 'sale' ? 'Penjualan' : 'Pembelian'}</h2>}>
            <Head title={doc ? `Ubah ${title}` : `Tambah ${title}`} />
            <form onSubmit={submit} className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active={active} />
                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">{Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}</ul>
                )}

                <section className="grid grid-cols-1 gap-3 rounded bg-white p-4 shadow-sm md:grid-cols-4">
                    <label className="block text-sm font-medium text-gray-700">Nomor<input className={inp} disabled value={doc?.number ?? '(otomatis)'} /></label>
                    <label className="block text-sm font-medium text-gray-700">Tanggal<input type="date" className={inp} value={data.date} onChange={(e) => form.setData('date', e.target.value)} /></label>
                    <label className="block text-sm font-medium text-gray-700">{partyLabel}
                        <select className={inp} value={data.party_id} onChange={(e) => { form.setData('party_id', e.target.value); data.lines.forEach((l, i) => quote(l, e.target.value).then((q) => form.setData((d) => ({ ...d, lines: patch(d.lines, i, q as Partial<Line>) })))); }}>
                            {parties.map((p) => <option key={p.id} value={p.id}>{p.code} - {p.name}</option>)}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">Gudang
                        <select className={inp} value={data.department_id} onChange={(e) => form.setData('department_id', e.target.value)}>{departments.map((d) => <option key={d.id} value={d.id}>{d.code} - {d.name}</option>)}</select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">Potongan (Rp)<input type="number" step="any" className={inp} value={data.discount} onChange={(e) => form.setData('discount', e.target.value)} /></label>
                    <label className="block text-sm font-medium text-gray-700 md:col-span-3">Keterangan<input className={inp} value={data.memo} onChange={(e) => form.setData('memo', e.target.value)} /></label>
                </section>

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <div className="max-w-md"><ItemPicker onPick={addLine} type="" /></div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr><th className="pr-2">Item</th><th className="pr-2">Satuan</th><th className="pr-2">Jumlah</th><th className="pr-2">Harga</th><th className="pr-2">Disk 1 %</th><th className="pr-2">Disk 2 %</th><th className="pr-2">Disk 3 %</th>{kind === 'sale' && <th className="pr-2">Potongan</th>}<th className="pr-2 text-right">Jumlah</th><th /></tr>
                            </thead>
                            <tbody>
                                {data.lines.map((l, i) => (
                                    <tr key={i}>
                                        <td className="pr-2">{l.label}</td>
                                        <td className="pr-2">
                                            <select className={cell} value={l.unit_id} onChange={(e) => { form.setData('lines', patch(data.lines, i, { unit_id: e.target.value })); requote(i, { ...l, unit_id: e.target.value }); }}>
                                                {l.units.map((u) => <option key={u.unit_id} value={u.unit_id}>{u.name}</option>)}
                                            </select>
                                        </td>
                                        <td className="pr-2"><input type="number" step="any" className={cell} value={l.qty} onChange={(e) => form.setData('lines', patch(data.lines, i, { qty: e.target.value }))} onBlur={() => requote(i, l)} /></td>
                                        {(kind === 'sale' ? (['price', 'disc1', 'disc2', 'disc3', 'line_discount'] as const) : (['price', 'disc1', 'disc2', 'disc3'] as const)).map((k) => (
                                            <td key={k} className="pr-2"><input type="number" step="any" className={cell} value={l[k]} onChange={(e) => form.setData('lines', patch(data.lines, i, { [k]: e.target.value }))} /></td>
                                        ))}
                                        <td className="pr-2 text-right">{rupiah(lineTotal(l))}</td>
                                        <td><button type="button" className={small} onClick={() => form.setData('lines', data.lines.filter((_, x) => x !== i))}>Hapus</button></td>
                                    </tr>
                                ))}
                                {data.lines.length === 0 && <tr><td colSpan={10} className="py-4 text-center text-gray-500">Cari item untuk menambah baris.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                    <div className="space-y-1 text-right text-sm">
                        <div>Subtotal: <span className="font-medium">{rupiah(subtotal)}</span></div>
                        <div>Total pesanan: <span className="text-base font-semibold">{rupiah(total)}</span></div>
                    </div>
                </section>

                <section className="space-y-2 rounded bg-white p-4 shadow-sm">
                    <div className="flex items-center justify-between">
                        <h3 className="font-semibold">DP / uang muka</h3>
                        <button type="button" className={small} onClick={() => form.setData('deposits', [...data.deposits, { date: data.date, method: 'cash', bank_id: '', amount: '' }])}>+ DP</button>
                    </div>
                    {data.deposits.map((d, i) => (
                        <div key={i} className="flex flex-wrap items-center gap-2">
                            <input type="date" className="rounded border-gray-300 text-sm" value={d.date} onChange={(e) => form.setData('deposits', patch(data.deposits, i, { date: e.target.value }))} />
                            <select className="rounded border-gray-300 text-sm" value={d.method} onChange={(e) => form.setData('deposits', patch(data.deposits, i, { method: e.target.value }))}>{methods.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}</select>
                            {(d.method === 'debit' || d.method === 'credit_card') && (
                                <select className="rounded border-gray-300 text-sm" value={d.bank_id} onChange={(e) => form.setData('deposits', patch(data.deposits, i, { bank_id: e.target.value }))}>
                                    <option value="">Pilih bank...</option>{banks.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                                </select>
                            )}
                            <input type="number" step="any" className="w-40 rounded border-gray-300 text-sm" placeholder="Jumlah" value={d.amount} onChange={(e) => form.setData('deposits', patch(data.deposits, i, { amount: e.target.value }))} />
                            <button type="button" className={small} onClick={() => form.setData('deposits', data.deposits.filter((_, x) => x !== i))}>Hapus</button>
                        </div>
                    ))}
                    <div className={`text-sm ${deposit > total ? 'text-red-600' : 'text-gray-600'}`}>Total DP {rupiah(deposit)}; sisa tagihan setelah faktur {rupiah(total - deposit)}.</div>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route(`${module}.orders.index`)} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
