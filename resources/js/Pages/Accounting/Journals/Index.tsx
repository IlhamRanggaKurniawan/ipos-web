import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent, useState } from 'react';

type Row = {
    id: number;
    number: string;
    date: string;
    source: string;
    memo: string | null;
    total: string;
    reversed: boolean;
    reversal: boolean;
    can_reverse: boolean;
};
type Detail = {
    number: string;
    date: string;
    source: string;
    memo: string | null;
    lines: { account: string; debit: string; credit: string; memo: string | null }[];
};
type Props = {
    entities: Tab[];
    rows: { data: Row[]; links: PageLink[] };
    filters: { from: string; to: string; source: string; search: string };
    can: { create: boolean; reverse: boolean };
};

const rupiah = (v: string) => Number(v).toLocaleString('id-ID');

export default function Index({ entities, rows, filters, can }: Props) {
    const { errors } = usePage<any>().props;
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [source, setSource] = useState(filters.source);
    const [search, setSearch] = useState(filters.search);
    const [detail, setDetail] = useState<Detail | null>(null);

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('accounting.journals.index'), { from, to, source, search }, { preserveState: true });
    };

    const open = (row: Row) => axios.get(route('accounting.journals.show', row.id)).then((r) => setDetail(r.data));

    const reverse = (row: Row) => {
        if (confirm(`Balik jurnal ${row.number}? Dibuat jurnal pembalik dengan debit dan kredit tertukar.`)) {
            router.post(route('accounting.journals.reverse', row.id), {}, { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Akuntansi</h2>}>
            <Head title="Jurnal" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="journals" />

                <div className="flex flex-wrap items-end justify-between gap-2">
                    <form onSubmit={find} className="flex flex-wrap items-end gap-2">
                        <label className="text-sm text-gray-700">
                            Dari
                            <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="mt-1 block rounded border-gray-300 text-sm" />
                        </label>
                        <label className="text-sm text-gray-700">
                            Sampai
                            <input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="mt-1 block rounded border-gray-300 text-sm" />
                        </label>
                        <select value={source} onChange={(e) => setSource(e.target.value)} className="rounded border-gray-300 text-sm">
                            <option value="">Semua jurnal</option>
                            <option value="manual">Manual</option>
                            <option value="auto">Otomatis</option>
                        </select>
                        <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Nomor atau keterangan" className="rounded border-gray-300 text-sm" />
                        <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Tampilkan</button>
                    </form>
                    {can.create && (
                        <Link href={route('accounting.journals.create')} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">Tambah jurnal manual</Link>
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
                                {['Nomor', 'Tanggal', 'Sumber', 'Keterangan', 'Total', 'Status', ''].map((h) => (
                                    <th key={h} className={`px-4 py-2 ${h === 'Total' ? 'text-right' : ''}`}>{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-4 py-2">{r.number}</td>
                                    <td className="px-4 py-2">{r.date}</td>
                                    <td className="px-4 py-2">{r.source}</td>
                                    <td className="px-4 py-2">{r.memo}</td>
                                    <td className="px-4 py-2 text-right">{rupiah(r.total)}</td>
                                    <td className="px-4 py-2 text-xs">
                                        {r.reversal && <span className="text-amber-700">Pembalik</span>}
                                        {r.reversed && <span className="text-red-600">Sudah dibalik</span>}
                                    </td>
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        <button onClick={() => open(r)} className="text-indigo-600">Lihat</button>
                                        {can.reverse && r.can_reverse && <button onClick={() => reverse(r)} className="text-red-600">Balik</button>}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-6 text-center text-gray-500">Tidak ada jurnal pada filter ini.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <Pagination links={rows.links} />
            </div>

            {detail && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <div className="max-h-full w-full max-w-2xl space-y-3 overflow-y-auto rounded bg-white p-6 shadow">
                        <div className="flex items-baseline justify-between">
                            <h3 className="font-semibold">{detail.number}</h3>
                            <span className="text-sm text-gray-500">{detail.date} · {detail.source}</span>
                        </div>
                        {detail.memo && <p className="text-sm text-gray-600">{detail.memo}</p>}
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Akun</th>
                                    <th className="pr-2 text-right">Debit</th>
                                    <th className="pr-2 text-right">Kredit</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                {detail.lines.map((l, i) => (
                                    <tr key={i} className="border-t">
                                        <td className="pr-2">{l.account}</td>
                                        <td className="pr-2 text-right">{Number(l.debit) > 0 ? rupiah(l.debit) : ''}</td>
                                        <td className="pr-2 text-right">{Number(l.credit) > 0 ? rupiah(l.credit) : ''}</td>
                                        <td>{l.memo}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <div className="flex justify-end">
                            <button onClick={() => setDetail(null)} className="rounded bg-gray-100 px-3 py-1 text-sm text-gray-700">Tutup</button>
                        </div>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}