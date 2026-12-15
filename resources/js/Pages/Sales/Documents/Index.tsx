import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Props = {
    title: string;
    active: string;
    entities: Tab[];
    columns: { label: string; right?: boolean }[];
    rows: { data: { id: number; cells: (string | null)[] }[]; links: PageLink[] };
    filters: { search?: string };
    searchPlaceholder: string;
    urls: { index: string; create: string; edit: string; destroy: string };
    cancelText: string;
    can: { create: boolean; update: boolean; delete: boolean };
    heading?: string;
};

// Alamat edit/destroy berisi penanda /0 yang diganti id baris.
const fill = (url: string, id: number) => url.replace(/\/0(?=\/|$)/, `/${id}`);

export default function Index({ title, active, entities, columns, rows, filters, searchPlaceholder, urls, cancelText, can, heading }: Props) {
    const { errors } = usePage<any>().props;
    const [search, setSearch] = useState(filters.search ?? '');

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(urls.index, { search }, { preserveState: true });
    };

    const cancel = (id: number) => {
        if (confirm(cancelText)) router.delete(fill(urls.destroy, id), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">{heading ?? 'Penjualan'}</h2>}>
            <Head title={title} />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active={active} />

                <div className="flex items-center justify-between gap-2">
                    <form onSubmit={find} className="flex gap-2">
                        <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={searchPlaceholder} className="rounded border-gray-300 text-sm" />
                        <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                    </form>
                    {can.create && (
                        <Link href={urls.create} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">Tambah</Link>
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
                                {columns.map((c) => (
                                    <th key={c.label} className={`px-4 py-2 ${c.right ? 'text-right' : ''}`}>{c.label}</th>
                                ))}
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={r.id} className="border-t">
                                    {r.cells.map((cell, i) => (
                                        <td key={i} className={`px-4 py-2 ${columns[i]?.right ? 'text-right' : ''}`}>{cell ?? '-'}</td>
                                    ))}
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        {can.update && <Link href={fill(urls.edit, r.id)} className="text-indigo-600">Ubah</Link>}
                                        {can.delete && <button onClick={() => cancel(r.id)} className="text-red-600">Batalkan</button>}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={columns.length + 1} className="px-4 py-6 text-center text-gray-500">Belum ada data.</td>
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