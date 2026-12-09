import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = { id: number; number: string; date: string; department: string; memo: string | null; lines: number; value: string };
type Props = {
    kind: string;
    label: string;
    entities: Tab[];
    rows: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search?: string };
    can: { create: boolean; update: boolean; delete: boolean };
};

const rupiah = (v: string) => Number(v).toLocaleString('id-ID');

export default function Index({ kind, label, entities, rows, filters, can }: Props) {
    const { errors } = usePage<any>().props;
    const [search, setSearch] = useState(filters.search ?? '');

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('inventory.documents.index', kind), { search }, { preserveState: true });
    };

    const cancel = (row: Row) => {
        if (confirm(`Batalkan ${label} ${row.number}? Stok dan jurnalnya akan dibalik.`)) {
            router.delete(route('inventory.documents.destroy', { kind, id: row.id }), { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Persediaan</h2>}>
            <Head title={label} />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active={kind} />

                <div className="flex items-center justify-between gap-2">
                    <form onSubmit={find} className="flex gap-2">
                        <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Nomor dokumen" className="rounded border-gray-300 text-sm" />
                        <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                    </form>
                    {can.create && (
                        <Link href={route('inventory.documents.create', kind)} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">
                            Tambah {label}
                        </Link>
                    )}
                </div>

                {(errors?.stock || errors?.delete) && <div className="text-sm text-red-600">{errors.stock ?? errors.delete}</div>}

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                {['Nomor', 'Tanggal', 'Gudang', 'Keterangan', 'Baris', 'Nilai', ''].map((h) => (
                                    <th key={h} className="px-4 py-2">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-4 py-2">{r.number}</td>
                                    <td className="px-4 py-2">{r.date}</td>
                                    <td className="px-4 py-2">{r.department}</td>
                                    <td className="px-4 py-2">{r.memo ?? '-'}</td>
                                    <td className="px-4 py-2">{r.lines}</td>
                                    <td className="px-4 py-2">{rupiah(r.value)}</td>
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        {can.update && (
                                            <Link href={route('inventory.documents.edit', { kind, id: r.id })} className="text-indigo-600">Ubah</Link>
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

                <div className="flex flex-wrap gap-1">
                    {rows.links.map((l, i) =>
                        l.url ? (
                            <Link key={i} href={l.url} className={`rounded px-3 py-1 text-sm ${l.active ? 'bg-indigo-600 text-white' : 'bg-white shadow-sm'}`}
                                dangerouslySetInnerHTML={{ __html: l.label }} />
                        ) : (
                            <span key={i} className="px-3 py-1 text-sm text-gray-400" dangerouslySetInnerHTML={{ __html: l.label }} />
                        ),
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}