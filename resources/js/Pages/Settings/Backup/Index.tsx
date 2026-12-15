import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Props = { entities: Tab[]; can: { restore: boolean } };

export default function Index({ entities, can }: Props) {
    const form = useForm<{ file: File | null; confirm: string }>({ file: null, confirm: '' });
    const errors = form.errors as Record<string, string>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('settings.backup.restore'), { forceFormData: true, onSuccess: () => form.reset() });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pengaturan</h2>}>
            <Head title="Backup/Restore" />
            <div className="mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="backup" />

                <section className="space-y-2 rounded bg-white p-4 shadow-sm">
                    <h3 className="font-medium text-gray-800">Backup</h3>
                    <p className="text-sm text-gray-600">Mengunduh seluruh data perusahaan ini (master, transaksi, stok, jurnal, periode, penomoran, pengaturan) sebagai satu berkas JSON. Daftar user dan hak akses tidak ikut.</p>
                    <a href={route('settings.backup.download')} className="inline-block rounded bg-indigo-600 px-4 py-1.5 text-sm text-white">Unduh backup</a>
                </section>

                {can.restore && (
                    <form onSubmit={submit} className="space-y-3 rounded border border-red-200 bg-white p-4 shadow-sm">
                        <h3 className="font-medium text-red-700">Restore</h3>
                        <p className="text-sm text-gray-600">Mengganti <strong>seluruh</strong> data perusahaan ini dengan isi berkas backup. Data sekarang hilang. Hanya backup dari perusahaan ini dan versi aplikasi yang sama yang diterima. Unduh backup terlebih dahulu bila ragu.</p>
                        {Object.keys(errors).length > 0 && (
                            <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">{Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}</ul>
                        )}
                        <input type="file" accept=".json,application/json" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} className="block text-sm" />
                        <label className="block text-sm text-gray-700">Ketik <code>PULIHKAN</code> untuk mengonfirmasi
                            <input className="mt-1 block rounded border-gray-300 text-sm" value={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.value)} />
                        </label>
                        <button disabled={form.processing || !form.data.file} className="rounded bg-red-600 px-4 py-1.5 text-sm text-white disabled:opacity-50">Pulihkan data</button>
                    </form>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
