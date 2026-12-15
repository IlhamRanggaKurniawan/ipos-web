import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Line = { account_id: string; debit: string; credit: string; memo: string };
type Doc = { date: string; memo: string; lines: Line[] };
type Props = { entities: Tab[]; accounts: { id: number; code: string; name: string }[] };

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const cell = 'w-full rounded border-gray-300 text-sm';
const small = 'rounded bg-gray-100 px-2 py-1 text-xs text-gray-700';
const today = () => new Date().toISOString().slice(0, 10);
const rupiah = (v: number) => v.toLocaleString('id-ID');
const num = (v: string) => Number(v) || 0;
const blank = (): Line => ({ account_id: '', debit: '', credit: '', memo: '' });

export default function Form({ entities, accounts }: Props) {
    const form = useForm<Doc>({ date: today(), memo: '', lines: [blank(), blank()] });
    const { data } = form;
    const errors = form.errors as Record<string, string>;

    const debit = data.lines.reduce((s, l) => s + num(l.debit), 0);
    const credit = data.lines.reduce((s, l) => s + num(l.credit), 0);
    const balanced = Math.round(debit * 100) === Math.round(credit * 100) && debit > 0;

    const setLine = (i: number, p: Partial<Line>) => form.setData('lines', data.lines.map((l, x) => (x === i ? { ...l, ...p } : l)));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('accounting.journals.store'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Akuntansi</h2>}>
            <Head title="Tambah Jurnal Manual" />
            <form onSubmit={submit} className="mx-auto max-w-5xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="journals" />

                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}
                    </ul>
                )}

                <section className="grid grid-cols-1 gap-3 rounded bg-white p-4 shadow-sm md:grid-cols-3">
                    <label className="block text-sm font-medium text-gray-700">
                        Tanggal
                        <input type="date" className={inp} value={data.date} onChange={(e) => form.setData('date', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700 md:col-span-2">
                        Keterangan *
                        <input className={inp} value={data.memo} onChange={(e) => form.setData('memo', e.target.value)} />
                    </label>
                </section>

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Akun</th>
                                    <th className="pr-2">Debit</th>
                                    <th className="pr-2">Kredit</th>
                                    <th className="pr-2">Keterangan baris</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {data.lines.map((l, i) => (
                                    <tr key={i}>
                                        <td className="pr-2">
                                            <select className={cell} value={l.account_id} onChange={(e) => setLine(i, { account_id: e.target.value })}>
                                                <option value="">Pilih akun...</option>
                                                {accounts.map((a) => (
                                                    <option key={a.id} value={a.id}>{a.code} - {a.name}</option>
                                                ))}
                                            </select>
                                        </td>
                                        <td className="pr-2">
                                            <input type="number" step="any" min="0" className={cell} value={l.debit}
                                                onChange={(e) => setLine(i, { debit: e.target.value, credit: e.target.value ? '' : l.credit })} />
                                        </td>
                                        <td className="pr-2">
                                            <input type="number" step="any" min="0" className={cell} value={l.credit}
                                                onChange={(e) => setLine(i, { credit: e.target.value, debit: e.target.value ? '' : l.debit })} />
                                        </td>
                                        <td className="pr-2">
                                            <input className={cell} value={l.memo} onChange={(e) => setLine(i, { memo: e.target.value })} />
                                        </td>
                                        <td>
                                            {data.lines.length > 2 && (
                                                <button type="button" className={small} onClick={() => form.setData('lines', data.lines.filter((_, x) => x !== i))}>Hapus</button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="flex items-center justify-between">
                        <button type="button" className={small} onClick={() => form.setData('lines', [...data.lines, blank()])}>+ Baris</button>
                        <div className="text-sm">
                            Debit <span className="font-medium">{rupiah(debit)}</span> · Kredit <span className="font-medium">{rupiah(credit)}</span>{' '}
                            <span className={balanced ? 'text-green-700' : 'text-red-600'}>
                                {balanced ? 'Seimbang' : `Selisih ${rupiah(Math.abs(debit - credit))}`}
                            </span>
                        </div>
                    </div>
                    <p className="text-xs text-gray-500">
                        Akun piutang, hutang, dan persediaan tidak tersedia di sini; gunakan dokumen penjualan, pembelian, pembayaran, atau stok.
                    </p>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route('accounting.journals.index')} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing || !balanced} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white disabled:opacity-50">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}