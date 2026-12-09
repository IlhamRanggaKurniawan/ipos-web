import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Option = { value: string | number; label: string };
type Field = {
    key: string;
    label: string;
    type: 'text' | 'textarea' | 'number' | 'boolean' | 'select';
    required?: boolean;
    list?: boolean;
    default?: any;
    options?: Option[];
};
type Row = Record<string, any> & { id: number };
type Props = {
    entity: string;
    title: string;
    entities: { slug: string; title: string }[];
    fields: Field[];
    rows: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search?: string };
    can: { create: boolean; update: boolean; delete: boolean };
};

export default function Index({ entity, title, entities, fields, rows, filters, can }: Props) {
    const { errors } = usePage<any>().props;
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const [search, setSearch] = useState(filters.search ?? '');

    const blank: Record<string, any> = Object.fromEntries(
        fields.map((f) => [f.key, f.default ?? (f.type === 'boolean' ? false : '')]),
    );
    const form = useForm<Record<string, any>>(blank);

    const open = (row: Row | 'new') => {
        form.clearErrors();
        form.setData(
            row === 'new'
                ? blank
                : Object.fromEntries(fields.map((f) => [f.key, row[f.key] ?? blank[f.key]])),
        );
        setEditing(row);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') {
            form.post(route('master.crud.store', entity), opts);
        } else {
            form.put(route('master.crud.update', { entity, id: (editing as Row).id }), opts);
        }
    };

    const remove = (row: Row) => {
        if (confirm('Hapus data ini?')) {
            router.delete(route('master.crud.destroy', { entity, id: row.id }), { preserveScroll: true });
        }
    };

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('master.crud.index', entity), { search }, { preserveState: true });
    };

    const display = (f: Field, v: any) => {
        if (f.type === 'select') return f.options?.find((o) => String(o.value) === String(v))?.label ?? '-';
        if (f.type === 'boolean') return v ? 'Ya' : 'Tidak';
        return v ?? '-';
    };

    const input = (f: Field) => {
        const v = form.data[f.key];
        const set = (val: any) => form.setData(f.key, val);
        const cls = 'mt-1 w-full rounded border-gray-300 text-sm';

        if (f.type === 'boolean')
            return <input type="checkbox" checked={!!v} onChange={(e) => set(e.target.checked)} />;
        if (f.type === 'select')
            return (
                <select className={cls} value={v ?? ''} onChange={(e) => set(e.target.value)}>
                    <option value="">Pilih...</option>
                    {f.options?.map((o) => (
                        <option key={o.value} value={o.value}>
                            {o.label}
                        </option>
                    ))}
                </select>
            );
        if (f.type === 'textarea')
            return <textarea className={cls} value={v ?? ''} onChange={(e) => set(e.target.value)} />;
        return (
            <input
                type={f.type === 'number' ? 'number' : 'text'}
                step={f.type === 'number' ? 'any' : undefined}
                className={cls}
                value={v ?? ''}
                onChange={(e) => set(e.target.value)}
            />
        );
    };

    const listFields = fields.filter((f) => f.list);

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Master Data</h2>}>
            <Head title={title} />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <div className="flex flex-wrap gap-2">
                    {entities.map((e) => (
                        <Link
                            key={e.slug}
                            href={route('master.crud.index', e.slug)}
                            className={`rounded px-3 py-1 text-sm ${
                                e.slug === entity ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm'
                            }`}
                        >
                            {e.title}
                        </Link>
                    ))}
                </div>

                <div className="flex items-center justify-between gap-2">
                    <form onSubmit={find} className="flex gap-2">
                        <input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari..."
                            className="rounded border-gray-300 text-sm"
                        />
                        <button className="rounded bg-gray-800 px-3 py-1 text-sm text-white">Cari</button>
                    </form>
                    {can.create && (
                        <button onClick={() => open('new')} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">
                            Tambah {title}
                        </button>
                    )}
                </div>

                {errors?.delete && <div className="text-sm text-red-600">{errors.delete}</div>}

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                {listFields.map((f) => (
                                    <th key={f.key} className="px-4 py-2">{f.label}</th>
                                ))}
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((row) => (
                                <tr key={row.id} className="border-t">
                                    {listFields.map((f) => (
                                        <td key={f.key} className="px-4 py-2">{display(f, row[f.key])}</td>
                                    ))}
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        {can.update && (
                                            <button onClick={() => open(row)} className="text-indigo-600">Ubah</button>
                                        )}
                                        {can.delete && (
                                            <button onClick={() => remove(row)} className="text-red-600">Hapus</button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {rows.data.length === 0 && (
                                <tr>
                                    <td colSpan={listFields.length + 1} className="px-4 py-6 text-center text-gray-500">
                                        Belum ada data.
                                    </td>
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

            {editing && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <form onSubmit={submit} className="max-h-full w-full max-w-lg space-y-3 overflow-y-auto rounded bg-white p-6 shadow">
                        <h3 className="font-semibold">
                            {editing === 'new' ? 'Tambah' : 'Ubah'} {title}
                        </h3>
                        {fields.map((f) => (
                            <div key={f.key}>
                                <label className="block text-sm font-medium text-gray-700">
                                    {f.label}
                                    {f.required && ' *'}
                                </label>
                                {input(f)}
                                {form.errors[f.key] && <p className="text-xs text-red-600">{form.errors[f.key]}</p>}
                            </div>
                        ))}
                        <div className="flex justify-end gap-2 pt-2">
                            <button type="button" onClick={() => setEditing(null)} className="rounded px-3 py-1 text-sm text-gray-600">
                                Batal
                            </button>
                            <button disabled={form.processing} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">
                                Simpan
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AuthenticatedLayout>
    );
}