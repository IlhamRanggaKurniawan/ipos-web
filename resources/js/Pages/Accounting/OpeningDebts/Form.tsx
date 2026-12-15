import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Party = { id: number; code: string; name: string };
type Doc = {
    id?: number;
    number?: string;
    date: string;
    due_date: string;
    party_id: string;
    reference: string;
    amount: string;
    memo: string;
};
type Props = {
    kind: 'payable' | 'receivable';
    label: string;
    slug: string;
    partyLabel: string;
    doc: Doc | null;
    parties: Party[];
    entities: Tab[];
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const today = () => new Date().toISOString().slice(0, 10);

export default function Form({ kind, label, slug, partyLabel, doc, parties, entities }: Props) {
    const form = useForm<Doc>(
        doc ?? { date: today(), due_date: today(), party_id: parties[0] ? String(parties[0].id) : '', reference: '', amount: '', memo: '' },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (doc?.id) form.put(route('accounting.opening-debts.update', { kind, id: doc.id }));
        else form.post(route('accounting.opening-debts.store', kind));
    };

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
                        {partyLabel}
                        <select className={inp} value={data.party_id} onChange={(e) => form.setData('party_id', e.target.value)}>
                            {parties.map((p) => <option key={p.id} value={p.id}>{p.code} - {p.name}</option>)}
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Tanggal saldo
                        <input type="date" className={inp} value={data.date} onChange={(e) => form.setData('date', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Jatuh tempo
                        <input type="date" className={inp} value={data.due_date} onChange={(e) => form.setData('due_date', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Referensi (nomor faktur lama)
                        <input className={inp} value={data.reference} onChange={(e) => form.setData('reference', e.target.value)} />
                    </label>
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
                    <Link href={route('accounting.opening-debts.index', kind)} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
