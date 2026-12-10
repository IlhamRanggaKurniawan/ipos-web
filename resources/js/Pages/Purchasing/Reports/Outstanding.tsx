import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Invoice = {
    id: number;
    number: string;
    date: string;
    supplier: string;
    due_date: string;
    amount: string;
    paid: string;
    returned: string;
    outstanding: string;
    days_overdue: number;
};
type Aging = { supplier_id: number; supplier: string; not_due: string; d30: string; d60: string; d90: string; over90: string; total: string };
type Props = {
    entities: Tab[];
    view: 'invoices' | 'aging';
    filters: { supplier_id: string; as_of: string; overdue: boolean };
    rows: { data: Invoice[]; links: PageLink[] } | null;
    aging: Aging[] | null;
    agingTotals: Record<string, string> | null;
    total: string;
    suppliers: { id: number; code: string; name: string }[];
};

const rupiah = (v: string) => Number(v).toLocaleString('id-ID');

export default function Outstanding({ entities, view, filters, rows, aging, agingTotals, total, suppliers }: Props) {
    const { errors } = usePage<any>().props;
    const [mode, setMode] = useState(view);
    const [supplierId, setSupplierId] = useState(filters.supplier_id);
    const [asOf, setAsOf] = useState(filters.as_of);
    const [overdue, setOverdue] = useState(filters.overdue);

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            route('purchasing.payables.index'),
            { view: mode, supplier_id: supplierId, as_of: asOf, overdue: mode === 'invoices' && overdue ? 1 : 0 },
            { preserveState: true },
        );
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pembelian</h2>}>
            <Head title="Hutang Beredar" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="payables" />

                <form onSubmit={find} className="flex flex-wrap items-end gap-2">
                    <select value={mode} onChange={(e) => setMode(e.target.value as 'invoices' | 'aging')} className="rounded border-gray-300 text-sm">
                        <option value="invoices">Per faktur</option>
                        <option value="aging">Umur hutang per supplier</option>
                    </select>
                    <select value={supplierId} onChange={(e) => setSupplierId(e.target.value)} className="rounded border-gray-300 text-sm">
                        <option value="">Semua supplier</option>
                        {suppliers.map((s) => (
                            <option key={s.id} value={s.id}>{s.code} - {s.name}</option>
                        ))}
                    </select>
                    <label className="text-sm text-gray-700">
                        Per tanggal
                        <input type="date" value={asOf} onChange={(e) => setAsOf(e.target.value)} className="mt-1 block rounded border-gray-300 text-sm" />
                    </label>
                    {mode === 'invoices' && (
                        <label className="flex items-center gap-1 text-sm text-gray-600">
                            <input type="checkbox" checked={overdue} onChange={(e) => setOverdue(e.target.checked)} />
                            Hanya yang lewat jatuh tempo
                        </label>
                    )}
                    <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Tampilkan</button>
                </form>

                {Object.values(errors ?? {}).length > 0 && (
                    <ul className="list-disc pl-6 text-sm text-red-600">
                        {Object.values(errors as Record<string, string>).map((m, i) => <li key={i}>{m}</li>)}
                    </ul>
                )}

                <p className="text-sm text-gray-700">
                    Total hutang beredar: <span className="font-semibold">{rupiah(total)}</span>
                </p>

                {view === 'invoices' && rows && (
                    <>
                        <div className="overflow-x-auto rounded bg-white shadow-sm">
                            <table className="min-w-full text-sm">
                                <thead className="bg-gray-50 text-left text-gray-600">
                                    <tr>
                                        {['Faktur', 'Tanggal', 'Supplier', 'Jatuh tempo', 'Jumlah', 'Dibayar', 'Retur', 'Sisa', 'Lewat (hari)'].map((h) => (
                                            <th key={h} className="px-4 py-2">{h}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.data.map((r) => (
                                        <tr key={r.id} className="border-t">
                                            <td className="px-4 py-2">{r.number}</td>
                                            <td className="px-4 py-2">{r.date}</td>
                                            <td className="px-4 py-2">{r.supplier}</td>
                                            <td className="px-4 py-2">{r.due_date}</td>
                                            <td className="px-4 py-2 text-right">{rupiah(r.amount)}</td>
                                            <td className="px-4 py-2 text-right">{rupiah(r.paid)}</td>
                                            <td className="px-4 py-2 text-right">{rupiah(r.returned)}</td>
                                            <td className="px-4 py-2 text-right font-medium">{rupiah(r.outstanding)}</td>
                                            <td className={`px-4 py-2 ${r.days_overdue > 0 ? 'text-red-600' : 'text-gray-500'}`}>{r.days_overdue > 0 ? r.days_overdue : '-'}</td>
                                        </tr>
                                    ))}
                                    {rows.data.length === 0 && (
                                        <tr>
                                            <td colSpan={9} className="px-4 py-6 text-center text-gray-500">Tidak ada hutang beredar.</td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <Pagination links={rows.links} />
                    </>
                )}

                {view === 'aging' && aging && (
                    <div className="overflow-x-auto rounded bg-white shadow-sm">
                        <table className="min-w-full text-sm">
                            <thead className="bg-gray-50 text-left text-gray-600">
                                <tr>
                                    {['Supplier', 'Belum jatuh tempo', '1-30 hari', '31-60 hari', '61-90 hari', '> 90 hari', 'Total'].map((h, i) => (
                                        <th key={h} className={`px-4 py-2 ${i > 0 ? 'text-right' : ''}`}>{h}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {aging.map((a) => (
                                    <tr key={a.supplier_id} className="border-t">
                                        <td className="px-4 py-2">{a.supplier}</td>
                                        {(['not_due', 'd30', 'd60', 'd90', 'over90', 'total'] as const).map((k) => (
                                            <td key={k} className={`px-4 py-2 text-right ${k === 'total' ? 'font-medium' : ''}`}>{rupiah(a[k])}</td>
                                        ))}
                                    </tr>
                                ))}
                                {aging.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="px-4 py-6 text-center text-gray-500">Tidak ada hutang beredar.</td>
                                    </tr>
                                )}
                                {agingTotals && aging.length > 0 && (
                                    <tr className="border-t bg-gray-50 font-medium">
                                        <td className="px-4 py-2">Total</td>
                                        {(['not_due', 'd30', 'd60', 'd90', 'over90', 'total'] as const).map((k) => (
                                            <td key={k} className="px-4 py-2 text-right">{rupiah(agingTotals[k])}</td>
                                        ))}
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}