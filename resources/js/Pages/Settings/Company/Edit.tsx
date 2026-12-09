import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Props = {
    entities: Tab[];
    company: { name: string; address: string; phone: string };
    can: { update: boolean };
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';

export default function Edit({ entities, company, can }: Props) {
    const form = useForm(company);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('settings.company.update'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pengaturan</h2>}>
            <Head title="Data Perusahaan" />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="company" />

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <label className="block text-sm font-medium text-gray-700">
                        Nama perusahaan *
                        <input className={inp} disabled={!can.update} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        {form.errors.name && <p className="text-xs text-red-600">{form.errors.name}</p>}
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Alamat
                        <textarea className={inp} disabled={!can.update} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                        {form.errors.address && <p className="text-xs text-red-600">{form.errors.address}</p>}
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Telepon
                        <input className={inp} disabled={!can.update} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                        {form.errors.phone && <p className="text-xs text-red-600">{form.errors.phone}</p>}
                    </label>
                </section>

                {can.update && (
                    <div className="flex justify-end">
                        <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                    </div>
                )}
            </form>
        </AuthenticatedLayout>
    );
}