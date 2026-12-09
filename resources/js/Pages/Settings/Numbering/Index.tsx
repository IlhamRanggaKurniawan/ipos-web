import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Row = {
    id: number;
    doc_type: string;
    label: string;
    department_id: number | null;
    department: string;
    format: string;
    digits: number;
    last_number: number;
    preview: string;
};
type Props = {
    entities: Tab[];
    rows: Row[];
    departments: { id: number; code: string; name: string }[];
    docTypes: { value: string; label: string }[];
    tokens: string[];
    can: { create: boolean; update: boolean; delete: boolean };
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';

export default function Index({ entities, rows, departments, docTypes, tokens, can }: Props) {
    const { errors: pageErrors } = usePage<any>().props;
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const form = useForm({ doc_type: '', department_id: '', format: '', digits: '5', last_number: '0' });

    const open = (row: Row | 'new') => {
        form.clearErrors();
        form.setData(
            row === 'new'
                ? {
                      doc_type: docTypes[0]?.value ?? '',
                      department_id: '',
                      format: rows.find((r) => r.department_id === null)?.format ?? '[CNT]',
                      digits: '5',
                      last_number: '0',
                  }
                : {
                      doc_type: row.doc_type,
                      department_id: String(row.department_id ?? ''),
                      format: row.format,
                      digits: String(row.digits),
                      last_number: String(row.last_number),
                  },
        );
        setEditing(row);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') form.post(route('settings.numbering.store'), opts);
        else form.put(route('settings.numbering.update', (editing as Row).id), opts);
    };

    const remove = (row: Row) => {
        if (confirm(`Hapus penghitung ${row.label} untuk ${row.department}?`)) {
            router.delete(route('settings.numbering.destroy', row.id), { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pengaturan</h2>}>
            <Head title="Penomoran" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="numbering" />

                <div className="flex items-center justify-between">
                    <p className="text-sm text-gray-600">Token: {tokens.join('  ')} ([CNT] wajib).</p>
                    {can.create && (
                        <button onClick={() => open('new')} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">
                            Tambah penghitung departemen
                        </button>
                    )}
                </div>

                {pageErrors?.delete && <div className="text-sm text-red-600">{pageErrors.delete}</div>}

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                {['Dokumen', 'Departemen', 'Format', 'Digit', 'Nomor terakhir', 'Nomor berikutnya', ''].map((h) => (
                                    <th key={h} className="px-4 py-2">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-4 py-2">{r.label}</td>
                                    <td className="px-4 py-2">{r.department}</td>
                                    <td className="px-4 py-2 font-mono">{r.format}</td>
                                    <td className="px-4 py-2">{r.digits}</td>
                                    <td className="px-4 py-2">{r.last_number}</td>
                                    <td className="px-4 py-2 font-mono">{r.preview}</td>
                                    <td className="space-x-3 px-4 py-2 text-right">
                                        {can.update && <button onClick={() => open(r)} className="text-indigo-600">Ubah</button>}
                                        {can.delete && r.department_id !== null && (
                                            <button onClick={() => remove(r)} className="text-red-600">Hapus</button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            {editing && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <form onSubmit={submit} className="w-full max-w-lg space-y-3 rounded bg-white p-6 shadow">
                        <h3 className="font-semibold">{editing === 'new' ? 'Tambah penghitung departemen' : 'Ubah penomoran'}</h3>

                        {editing === 'new' ? (
                            <>
                                <label className="block text-sm font-medium text-gray-700">
                                    Dokumen
                                    <select className={inp} value={form.data.doc_type} onChange={(e) => form.setData('doc_type', e.target.value)}>
                                        {docTypes.map((d) => (
                                            <option key={d.value} value={d.value}>{d.label}</option>
                                        ))}
                                    </select>
                                    {form.errors.doc_type && <p className="text-xs text-red-600">{form.errors.doc_type}</p>}
                                </label>
                                <label className="block text-sm font-medium text-gray-700">
                                    Departemen
                                    <select className={inp} value={form.data.department_id} onChange={(e) => form.setData('department_id', e.target.value)}>
                                        <option value="">Pilih...</option>
                                        {departments.map((d) => (
                                            <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                                        ))}
                                    </select>
                                    {form.errors.department_id && <p className="text-xs text-red-600">{form.errors.department_id}</p>}
                                </label>
                            </>
                        ) : (
                            <p className="text-sm text-gray-600">{editing.label} · {editing.department}</p>
                        )}

                        <div>
                            <label className="block text-sm font-medium text-gray-700">
                                Format
                                <input className={`${inp} font-mono`} value={form.data.format} onChange={(e) => form.setData('format', e.target.value)} />
                            </label>
                            <div className="mt-1 flex flex-wrap gap-1">
                                {tokens.map((t) => (
                                    <button key={t} type="button" className="rounded bg-gray-100 px-2 py-0.5 text-xs"
                                        onClick={() => form.setData('format', form.data.format + t)}>{t}</button>
                                ))}
                            </div>
                            {form.errors.format && <p className="text-xs text-red-600">{form.errors.format}</p>}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <label className="block text-sm font-medium text-gray-700">
                                Digit (1-12)
                                <input type="number" className={inp} value={form.data.digits} onChange={(e) => form.setData('digits', e.target.value)} />
                                {form.errors.digits && <p className="text-xs text-red-600">{form.errors.digits}</p>}
                            </label>
                            <label className="block text-sm font-medium text-gray-700">
                                Nomor terakhir
                                <input type="number" className={inp} value={form.data.last_number} onChange={(e) => form.setData('last_number', e.target.value)} />
                                {form.errors.last_number && <p className="text-xs text-red-600">{form.errors.last_number}</p>}
                            </label>
                        </div>
                        <p className="text-xs text-amber-700">
                            Menurunkan nomor terakhir dapat menghasilkan nomor yang sudah pernah dipakai; transaksi dengan nomor ganda akan ditolak.
                        </p>

                        <div className="flex justify-end gap-2 pt-2">
                            <button type="button" onClick={() => setEditing(null)} className="rounded px-3 py-1 text-sm text-gray-600">Batal</button>
                            <button disabled={form.processing} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">Simpan</button>
                        </div>
                    </form>
                </div>
            )}
        </AuthenticatedLayout>
    );
}