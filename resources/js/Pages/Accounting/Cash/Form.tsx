import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Option = { id: number; code: string; name: string };
type Doc = { id?: number; number?: string; date: string; account_from: string; account_to: string; amount: string; memo: string };
type Props = {
    type: 'in' | 'out' | 'transfer';
    label: string;
    slug: string;
    doc: Doc | null;
    cashAccounts: Option[];
    counterAccounts: Option[];
    entities: Tab[];
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const today = () => new Date().toISOString().slice(0, 10);

export default function Form({ type, label, slug, doc, cashAccounts, counterAccounts, entities }: Props) {
    // account_from dikredit, account_to didebit.
    const fromOptions = type === 'in' ? counterAccounts : cashAccounts;
    const toOptions = type === 'out' ? counterAccounts : cashAccounts;
    const fromTitle = { in: 'Sumber dana (akun lawan, kredit)', out: 'Dibayar dari (kas/bank, kredit)', transfer: 'Dari kas/bank (kredit)' }[type];
    const toTitle = { in: 'Diterima ke (kas/bank, debit)', out: 'Untuk akun (lawan, debit)', transfer: 'Ke kas/bank (debit)' }[type];

    const form = useForm<Doc>(
        doc ?? {
            date: today(),
            account_from: fromOptions[0] ? String(fromOptions[0].id) : '',
            account_to: type === 'transfer' && toOptions[1] ? String(toOptions[1].id) : toOptions[0] ? String(toOptions[0].id) : '',
            amount: '',
            memo: '',
        },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (doc?.id) form.put(route('accounting.cash.update', { type, id: doc.id }));
        else form.post(route('accounting.cash.store', type));
    };

    const select = (key: 'account_from' | 'account_to', title: string, options: Option[]) => (
        <label className="block text-sm font-medium text-gray-700">
            {title}
            <select className={inp} value={data[key]} onChange={(e) => form.setData(key, e.target.value)}>
                {options.map((a) => (
                    <option key={a.id} value={a.id}>{a.code} - {a.name}</option>
                ))}
            </select>
        </label>
    );

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Akuntansi</h2>}>
            <Head title={doc ? `Ubah ${label}` : `Tambah ${label}`} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active={slug} />

                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}
                    </ul>
                )}

                <section className="grid grid-cols-1 gap-3 rounded bg-white p-4 shadow-sm md:grid-cols-2">
                    <label className="block text-sm font-medium text-gray-700">
                        Nomor
                        <input className={inp} disabled value={doc?.number ?? '(otomatis)'} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Tanggal
                        <input type="date" className={inp} value={data.date} onChange={(e) => form.setData('date', e.target.value)} />
                    </label>
                    {select('account_from', fromTitle, fromOptions)}
                    {select('account_to', toTitle, toOptions)}
                    <label className="block text-sm font-medium text-gray-700">
                        Jumlah
                        <input type="number" step="any" className={inp} value={data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700 md:col-span-2">
                        Keterangan
                        <input className={inp} value={data.memo} onChange={(e) => form.setData('memo', e.target.value)} />
                    </label>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={route('accounting.cash.index', type)} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}