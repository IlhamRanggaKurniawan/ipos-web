import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Props = {
    entities: Tab[];
    settings: { decimal_digits: string; default_due_days: string; default_customer_id: string };
    customers: { id: number; code: string; name: string }[];
    can: { update: boolean };
};

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';

export default function Edit({ entities, settings, customers, can }: Props) {
    const form = useForm(settings);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('settings.general.update'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pengaturan</h2>}>
            <Head title="Pengaturan Umum" />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="general" />

                <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                    <label className="block text-sm font-medium text-gray-700">
                        Jumlah digit desimal (0-3)
                        <input type="number" min={0} max={3} className={inp} disabled={!can.update} value={form.data.decimal_digits}
                            onChange={(e) => form.setData('decimal_digits', e.target.value)} />
                        <span className="text-xs font-normal text-gray-500">Pembulatan setengah ke atas pada total transaksi berikutnya.</span>
                        {form.errors.decimal_digits && <p className="text-xs text-red-600">{form.errors.decimal_digits}</p>}
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Jatuh tempo default (hari, 0-100)
                        <input type="number" min={0} max={100} className={inp} disabled={!can.update} value={form.data.default_due_days}
                            onChange={(e) => form.setData('default_due_days', e.target.value)} />
                        <span className="text-xs font-normal text-gray-500">Dipakai pada pembayaran kredit: tanggal transaksi + N hari.</span>
                        {form.errors.default_due_days && <p className="text-xs text-red-600">{form.errors.default_due_days}</p>}
                    </label>
                    <label className="block text-sm font-medium text-gray-700">
                        Pelanggan umum default
                        <select className={inp} disabled={!can.update} value={form.data.default_customer_id}
                            onChange={(e) => form.setData('default_customer_id', e.target.value)}>
                            <option value="">Pilih pelanggan...</option>
                            {customers.map((c) => (
                                <option key={c.id} value={c.id}>{c.code} - {c.name}</option>
                            ))}
                        </select>
                        {form.errors.default_customer_id && <p className="text-xs text-red-600">{form.errors.default_customer_id}</p>}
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