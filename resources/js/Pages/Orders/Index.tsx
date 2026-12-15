import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = { id: number; number: string; date: string; party: string | null; total: string; deposit: string; status: string };
type Props = {
    kind: 'sale' | 'purchase';
    title: string;
    partyLabel: string;
    active: string;
    entities: Tab[];
    rows: { data: Row[]; links: PageLink[] };
    filters: { search: string };
    invoiceUrl: string;
    can: { create: boolean; update: boolean; delete: boolean; invoice: boolean };
};

const rupiah = (v: string) => Number(v).toLocaleString('id-ID');

export default function Index({ kind, title, partyLabel, active, entities, rows, filters, invoiceUrl, can }: Props) {
    const { errors } = usePage<any>().props;
    const [search, setSearch] = useState(filters.search);
    const module = kind === 'sale' ? 'sales' : 'purchasing';
    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route(`${module}.orders.index`), { search }, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">{kind === 'sale' ? 'Penjualan' : 'Pembelian'}</h2>}>
            <Head title={title} />
            <div className="mx-auto max-w-6xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active={active} />
                {Object.values(errors ?? {}).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">{Object.entries(errors).map(([k, v]) => <li key={k}>{String(v)}</li>)}</ul>
                )}
                <div className="flex items-center justify-between">
                    <form onSubmit={find} className="flex gap-2">
                        <input className="rounded border-gray-300 text-sm" placeholder="Nomor" value={search} onChange={(e) => setSearch(e.target.value)} />
                        <button className="rounded bg-white px-3 py-1 text-sm shadow-sm">Cari</button>
                    </form>
                    {can.create && <Link href={route(`${module}.orders.create`)} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">Tambah {title.toLowerCase()}</Link>}
                </div>
                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr><th className="px-3 py-2">Nomor</th><th className="px-3 py-2">Tanggal</th><th className="px-3 py-2">{partyLabel}</th><th className="px-3 py-2 text-right">Total</th><th className="px-3 py-2 text-right">DP</th><th className="px-3 py-2">Status</th><th /></tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-3 py-2">{r.number}</td>
                                    <td className="px-3 py-2">{r.date}</td>
                                    <td className="px-3 py-2">{r.party}</td>
                                    <td className="px-3 py-2 text-right">{rupiah(r.total)}</td>
                                    <td className="px-3 py-2 text-right">{rupiah(r.deposit)}</td>
                                    <td className="px-3 py-2">{({ open: 'Terbuka', partial: 'Sebagian difakturkan', invoiced: 'Sudah difakturkan' } as Record<string, string>)[r.status] ?? r.status}</td>
                                    <td className="space-x-3 px-3 py-2 text-right">
                                        {r.status !== 'invoiced' && can.invoice && <a href={`${invoiceUrl}?order=${r.id}`} className="text-green-700">Jadikan faktur</a>}
                                        {r.status === 'open' && can.update && <Link href={route(`${module}.orders.edit`, r.id)} className="text-indigo-600">Ubah</Link>}
                                        {r.status === 'open' && can.delete && (
                                            <button className="text-red-600" onClick={() => confirm(`Batalkan ${r.number}? DP akan dikembalikan (jurnal dibalik).`) && router.delete(route(`${module}.orders.destroy`, r.id), { preserveScroll: true })}>Batalkan</button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && <tr><td colSpan={7} className="px-3 py-6 text-center text-gray-500">Belum ada {title.toLowerCase()}.</td></tr>}
                        </tbody>
                    </table>
                </div>
                <Pagination links={rows.links} />
            </div>
        </AuthenticatedLayout>
    );
}
