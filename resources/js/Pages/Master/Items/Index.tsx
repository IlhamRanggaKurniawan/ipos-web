import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = {
    id: number;
    code: string;
    name: string;
    type: string;
    category: string | null;
    brand: string | null;
    base_unit: string | null;
    price_mode: string;
    sell_status: string;
    cost_price: string;
    has_image: boolean;
};
type Props = {
    entities: Tab[];
    rows: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search?: string; type?: string };
    can: { create: boolean; update: boolean; delete: boolean };
};

const TYPE: Record<string, string> = { goods: 'Barang', service: 'Jasa', non_inventory: 'Non-inventory', assembly: 'Rakitan' };
const MODE: Record<string, string> = { single: 'Satu harga', unit: 'Per satuan', qty_tier: 'Per jumlah', level: 'Per level' };

export default function Index({ entities, rows, filters, can }: Props) {
    const { errors } = usePage<any>().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const [type, setType] = useState(filters.type ?? '');

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('master.items.index'), { search, type }, { preserveState: true });
    };

    const remove = (row: Row) => {
        if (confirm(`Hapus item ${row.code}?`)) {
            router.delete(route('master.items.destroy', row.id), { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Master Data</h2>}>
            <Head title="Barang & Jasa" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="items" />

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <form onSubmit={find} className="flex gap-2">
                        <input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Kode, nama, atau barcode"
                            className="rounded border-gray-300 text-sm"
                        />
                        <select value={type} onChange={(e) => setType(e.target.value)} className="rounded border-gray-300 text-sm">
                            <option value="">Semua tipe</option>
                            {Object.entries(TYPE).map(([k, v]) => (
                                <option key={k} value={k}>{v}</option>
                            ))}
                        </select>
                        <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                    </form>
                    {can.create && (
                        <Link href={route('master.items.create')} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">
                            Tambah item
                        </Link>
                    )}
                </div>

                {errors?.delete && <div className="text-sm text-red-600">{errors.delete}</div>}

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                {['Kode', 'Nama', 'Tipe', 'Jenis', 'Merek', 'Satuan dasar', 'Harga jual', 'Status', ''].map((h) => (
                                    <th key={h} className="px-4 py-2">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-4 py-2">{r.code}</td>
                                    <td className="px-4 py-2">
                                        <div className="flex items-center gap-2">
                                            {r.has_image && <img src={route('master.items.image', r.id)} alt="" className="h-8 w-8 rounded object-cover" />}
                                            {r.name}
                                        </div>
                                    </td>
                                    <td className="px-4 py-2">{TYPE[r.type]}</td>
                                    <td className="px-4 py-2">{r.category ?? '-'}</td>
                                    <td className="px-4 py-2">{r.brand ?? '-'}</td>
                                    <td className="px-4 py-2">{r.base_unit ?? '-'}</td>
                                    <td className="px-4 py-2">{MODE[r.price_mode]}</td>
                                    <td className="px-4 py-2">{r.sell_status === 'active' ? 'Dijual' : 'Tidak dijual'}</td>
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        <a href={route('master.items.barcodes', { ids: String(r.id) })} target="_blank" className="text-gray-600">Barcode</a>
                                        {can.update && (
                                            <Link href={route('master.items.edit', r.id)} className="text-indigo-600">Ubah</Link>
                                        )}
                                        {can.delete && (
                                            <button onClick={() => remove(r)} className="text-red-600">Hapus</button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={9} className="px-4 py-6 text-center text-gray-500">Belum ada item.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap gap-1">
                    {rows.links.map((l, i) =>
                        l.url ? (
                            <Link
                                key={i}
                                href={l.url}
                                className={`rounded px-3 py-1 text-sm ${l.active ? 'bg-indigo-600 text-white' : 'bg-white shadow-sm'}`}
                                dangerouslySetInnerHTML={{ __html: l.label }}
                            />
                        ) : (
                            <span key={i} className="px-3 py-1 text-sm text-gray-400" dangerouslySetInnerHTML={{ __html: l.label }} />
                        ),
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}