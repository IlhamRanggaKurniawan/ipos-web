import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent, useMemo } from 'react';

type Row = { id: number; code: string; name: string; debit: string; credit: string };
type Props = {
    asOf: string;
    accounts: Row[];
    equity: { code: string; name: string } | null;
    can: { save: boolean };
    entities: Tab[];
};

const inp = 'w-full rounded border-gray-300 text-right text-sm';
const fmt = (n: number) => n.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function Edit({ asOf, accounts, equity, can, entities }: Props) {
    const form = useForm({
        as_of: asOf,
        lines: accounts.map((a) => ({ account_id: a.id, debit: a.debit, credit: a.credit })),
    });
    const errors = form.errors as Record<string, string>;

    const { debit, credit } = useMemo(
        () => ({
            debit: form.data.lines.reduce((s, l) => s + (Number(l.debit) || 0), 0),
            credit: form.data.lines.reduce((s, l) => s + (Number(l.credit) || 0), 0),
        }),
        [form.data.lines],
    );
    const diff = Math.round((debit - credit) * 100) / 100;

    const set = (i: number, key: 'debit' | 'credit', value: string) =>
        form.setData(
            'lines',
            form.data.lines.map((l, idx) => (idx === i ? { ...l, [key]: value } : l)),
        );

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('accounting.opening-balances.update'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Akuntansi</h2>}>
            <Head title="Saldo Awal Akun" />
            <form onSubmit={submit} className="mx-auto max-w-4xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="opening-balances" />

                <p className="rounded bg-blue-50 p-3 text-sm text-blue-800">
                    Akun piutang, hutang, dan persediaan tidak muncul di sini: isi lewat Piutang Awal, Hutang Awal, dan Saldo Awal Stok.
                    Selisih debit dan kredit otomatis masuk ke akun {equity ? `${equity.code} - ${equity.name}` : 'Modal Awal'}.
                </p>

                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}
                    </ul>
                )}

                <label className="block text-sm font-medium text-gray-700">
                    Tanggal saldo awal
                    <input type="date" disabled={!can.save} className="mt-1 block rounded border-gray-300 text-sm" value={form.data.as_of} onChange={(e) => form.setData('as_of', e.target.value)} />
                </label>

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th className="px-3 py-2">Kode</th>
                                <th className="px-3 py-2">Akun</th>
                                <th className="w-40 px-3 py-2 text-right">Debit</th>
                                <th className="w-40 px-3 py-2 text-right">Kredit</th>
                            </tr>
                        </thead>
                        <tbody>
                            {accounts.map((a, i) => (
                                <tr key={a.id} className="border-t">
                                    <td className="px-3 py-1">{a.code}</td>
                                    <td className="px-3 py-1">{a.name}</td>
                                    <td className="px-3 py-1">
                                        <input type="number" step="any" min="0" disabled={!can.save} className={inp} value={form.data.lines[i].debit} onChange={(e) => set(i, 'debit', e.target.value)} />
                                    </td>
                                    <td className="px-3 py-1">
                                        <input type="number" step="any" min="0" disabled={!can.save} className={inp} value={form.data.lines[i].credit} onChange={(e) => set(i, 'credit', e.target.value)} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot className="border-t bg-gray-50 font-medium">
                            <tr>
                                <td className="px-3 py-2" colSpan={2}>Total</td>
                                <td className="px-3 py-2 text-right">{fmt(debit)}</td>
                                <td className="px-3 py-2 text-right">{fmt(credit)}</td>
                            </tr>
                            <tr>
                                <td className="px-3 py-2" colSpan={2}>Penyeimbang ke Modal Awal ({diff >= 0 ? 'kredit' : 'debit'})</td>
                                <td className="px-3 py-2 text-right" colSpan={2}>{fmt(Math.abs(diff))}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                {can.save && (
                    <div className="flex justify-end">
                        <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                    </div>
                )}
            </form>
        </AuthenticatedLayout>
    );
}
