import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Filter = { key: string; label: string; type: 'date' | 'select' | 'text'; options: { value: string; label: string }[] | null };
type Column = { key: string; label: string; type?: string };
type Row = { cells: string[]; style: string | null };
type Props = {
    slug: string;
    title: string;
    filters: Filter[];
    values: Record<string, string>;
    columns: Column[];
    rows: Row[];
    totals: string[] | null;
    notice: string | null;
    subtitle: string;
};

const inp = 'mt-1 rounded border-gray-300 text-sm';
const rowClass = (s: string | null) =>
    s === 'header' ? 'bg-gray-100 font-semibold' : s === 'sub' ? 'font-semibold' : s === 'total' ? 'border-t-2 border-gray-700 font-bold' : '';

export default function Show({ slug, title, filters, values, columns, rows, totals, notice, subtitle }: Props) {
    const [form, setForm] = useState<Record<string, string>>(values);
    const right = (c: Column) => (c.type === 'money' || c.type === 'qty' ? 'text-right' : '');

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('reports.show', slug), form, { preserveState: true });
    };
    const exportUrl = (format: string) => route('reports.show', slug) + '?' + new URLSearchParams({ ...form, format }).toString();

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Laporan</h2>}>
            <Head title={title} />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <div className="flex items-center justify-between">
                    <div>
                        <Link href={route('reports.index')} className="text-sm text-indigo-600">&larr; Semua laporan</Link>
                        <h3 className="text-lg font-semibold text-gray-800">{title}</h3>
                        <p className="text-sm text-gray-500">{subtitle}</p>
                    </div>
                    <div className="flex gap-2 text-sm">
                        <a href={exportUrl('print')} target="_blank" rel="noreferrer" className="rounded bg-white px-3 py-1 shadow-sm">Cetak</a>
                        <a href={exportUrl('pdf')} className="rounded bg-white px-3 py-1 shadow-sm">PDF</a>
                        <a href={exportUrl('xlsx')} className="rounded bg-white px-3 py-1 shadow-sm">Excel</a>
                    </div>
                </div>

                <form onSubmit={submit} className="flex flex-wrap items-end gap-3 rounded bg-white p-3 shadow-sm">
                    {filters.map((f) => (
                        <label key={f.key} className="text-sm font-medium text-gray-700">
                            {f.label}
                            <br />
                            {f.type === 'select' ? (
                                <select className={inp} value={form[f.key] ?? ''} onChange={(e) => setForm({ ...form, [f.key]: e.target.value })}>
                                    <option value="">Semua</option>
                                    {f.options?.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                                </select>
                            ) : (
                                <input type={f.type === 'date' ? 'date' : 'text'} className={inp} value={form[f.key] ?? ''} onChange={(e) => setForm({ ...form, [f.key]: e.target.value })} />
                            )}
                        </label>
                    ))}
                    <button className="rounded bg-indigo-600 px-4 py-1.5 text-sm text-white">Tampilkan</button>
                </form>

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>{columns.map((c) => <th key={c.key} className={`px-3 py-2 ${right(c)}`}>{c.label}</th>)}</tr>
                        </thead>
                        <tbody>
                            {rows.map((r, i) => (
                                <tr key={i} className={`border-t ${rowClass(r.style)}`}>
                                    {r.cells.map((cell, j) => <td key={j} className={`px-3 py-1 ${right(columns[j])}`}>{cell}</td>)}
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan={columns.length} className="px-3 py-6 text-center text-gray-500">Tidak ada data.</td></tr>}
                        </tbody>
                        {totals && rows.length > 0 && (
                            <tfoot className="border-t-2 bg-gray-50 font-semibold">
                                <tr>{totals.map((t, j) => <td key={j} className={`px-3 py-2 ${right(columns[j])}`}>{j === 0 && t === '' ? 'TOTAL' : t}</td>)}</tr>
                            </tfoot>
                        )}
                    </table>
                </div>
                {notice && <p className="text-xs text-gray-500">{notice}</p>}
            </div>
        </AuthenticatedLayout>
    );
}
