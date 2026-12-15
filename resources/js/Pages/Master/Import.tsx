import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Kind = { slug: string; title: string; columns: string[]; help: string };

export default function Import({ entities, kinds, max_rows }: { entities: Tab[]; kinds: Kind[]; max_rows: number }) {
    const page = usePage<any>().props;
    const [kind, setKind] = useState(kinds[0].slug);
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);
    const [create, setCreate] = useState(false);
    const cfg = kinds.find((k) => k.slug === kind)!;
    const errors: string[] = page.flash?.import_errors ?? [];
    const total: number = page.flash?.import_error_total ?? errors.length;

    const submit = () => {
        if (!file) return;
        setBusy(true);
        router.post(route('master.import.store', kind), { file, create_master: create ? 1 : 0 }, { forceFormData: true, preserveScroll: true, onFinish: () => setBusy(false) });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Master Data</h2>}>
            <Head title="Import Excel" />
            <div className="mx-auto max-w-4xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="import" />
                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <h3 className="font-semibold">Import dari Excel</h3>
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        <select className="rounded border-gray-300 text-sm" value={kind} onChange={(e) => setKind(e.target.value)}>
                            {kinds.map((k) => <option key={k.slug} value={k.slug}>{k.title}</option>)}
                        </select>
                        <a href={route('master.import.template', kind)} className="text-indigo-600">Unduh templat</a>
                    </div>
                    <p className="text-sm text-gray-600">Kolom: {cfg.columns.join(', ')}. {cfg.help} Maksimal {max_rows} baris. Bila ada satu baris salah, tidak ada yang disimpan.</p>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={create} onChange={(e) => setCreate(e.target.checked)} />
                        Buat otomatis jenis, merek, satuan, dan grup yang belum ada
                    </label>
                    <p className="text-xs text-gray-500">Judul kolom lain yang umum dikenali (mis. "Kode Barang", "Harga Beli", "Telp", "Merk"), sehingga ekspor Excel dari program lama dapat dicoba langsung; kolom yang tidak ada dianggap kosong. Kecocokan dengan ekspor iPos 3.x belum diverifikasi.</p>
                    <div className="flex items-center gap-3">
                        <input type="file" accept=".xlsx" onChange={(e) => setFile(e.target.files?.[0] ?? null)} className="text-sm" />
                        <button disabled={!file || busy} onClick={submit} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white disabled:opacity-50">Impor</button>
                    </div>
                    {page.errors?.file && <p className="text-sm text-red-600">{page.errors.file}</p>}
                </section>
                {errors.length > 0 && (
                    <section className="rounded bg-red-50 p-3 text-sm text-red-700">
                        <div className="font-medium">Impor dibatalkan: {total} kesalahan{total > errors.length ? ` (ditampilkan ${errors.length})` : ''}.</div>
                        <ul className="mt-1 list-disc pl-6">{errors.map((e, i) => <li key={i}>{e}</li>)}</ul>
                    </section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
