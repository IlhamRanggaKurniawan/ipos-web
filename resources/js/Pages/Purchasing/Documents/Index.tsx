import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = { id: number; number: string; date: string; supplier: string | null; method: string; due: string | null; total: string };
type Props = {
    kind: string;
    label: string;
    entities: Tab[];
    rows: { data: Row[]; links: PageLink[] };
    filters: { search?: string };
    can: { create: boolean; update: boolean; delete: boolean };
};

const rupiah = (v: string) => Number(v).toLocaleString('id-ID');

export default function Index({ kind, label, entities, rows, filters, can }: Props) {
    const { errors } = usePage<any>().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const isPurchase = kind === 'purchases';

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('purchasing.documents.index', kind), { search }, { preserveState: true });
    };

    const cancel = (row: Row) => {
        if (confirm(`Batalkan ${label} ${row.number}? Stok dan jurnalnya akan dibalik.`)) {
            router.delete(route('purchasing.documents.destroy', { kind, id: row.id }), { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pembelian</h2>}>
            <Head title={label} />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active={kind} />

                <div className="flex items-center justify-between gap-2">
                    <form onSubmit={find} className="flex gap-2">
                        <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Nomor dokumen" className="rounded border-gray-300 text-sm" />
                        <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                    </form>
                    {can.create && (
                        <Link href={route('purchasing.documents.create', kind)} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">
                            Tambah {label}
                        </Link>
                    )}
                </div>

                {Object.values(errors ?? {}).length > 0 && (
                    <ul className="list-disc pl-6 text-sm text-red-600">
                        {Object.values(errors as Record<string, string>).map((m, i) => <li key={i}>{m}</li>)}
                    </ul>
                )}

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                {['Nomor', 'Tanggal', 'Supplier', isPurchase ? 'Pembayaran' : 'Pengembalian', ...(isPurchase ? ['Jatuh tempo'] : []), 'Total', ''].map((h) => (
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
                                    <td className="px-4 py-2">{r.method}</td>
                                    {isPurchase && <td className="px-4 py-2">{r.due ?? '-'}</td>}
                                    <td className="px-4 py-2 text-right">{rupiah(r.total)}</td>
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        {can.update && (
                                            <Link href={route('purchasing.documents.edit', { kind, id: r.id })} className="text-indigo-600">Ubah</Link>
                                        )}
                                        {can.delete && <button onClick={() => cancel(r)} className="text-red-600">Batalkan</button>}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-6 text-center text-gray-500">Belum ada dokumen.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <Pagination links={rows.links} />
            </div>
        </AuthenticatedLayout>
    );
}