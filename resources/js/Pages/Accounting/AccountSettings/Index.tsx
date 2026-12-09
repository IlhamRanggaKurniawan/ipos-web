import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Setting = { key: string; label: string; types: string[]; cash_only: boolean; account_id: string };
type Account = { id: number; code: string; name: string; type: string; is_cash: boolean };
type Props = { entities: Tab[]; settings: Setting[]; accounts: Account[]; can: { update: boolean } };

export default function Index({ entities, settings, accounts, can }: Props) {
    const form = useForm<{ settings: Record<string, string> }>({
        settings: Object.fromEntries(settings.map((s) => [s.key, s.account_id])),
    });
    const errors = form.errors as Record<string, string>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('accounting.account-settings.update'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Akuntansi</h2>}>
            <Head title="Setting Perkiraan" />
            <form onSubmit={submit} className="mx-auto max-w-4xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="account-settings" />

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th className="px-4 py-2">Perkiraan</th>
                                <th className="px-4 py-2">Akun</th>
                            </tr>
                        </thead>
                        <tbody>
                            {settings.map((s) => (
                                <tr key={s.key} className="border-t align-top">
                                    <td className="px-4 py-2">{s.label}</td>
                                    <td className="px-4 py-2">
                                        <select
                                            disabled={!can.update}
                                            className="w-full rounded border-gray-300 text-sm"
                                            value={form.data.settings[s.key] ?? ''}
                                            onChange={(e) =>
                                                form.setData('settings', { ...form.data.settings, [s.key]: e.target.value })
                                            }
                                        >
                                            <option value="">Pilih akun...</option>
                                            {accounts
                                                .filter((a) => s.types.includes(a.type) && (!s.cash_only || a.is_cash))
                                                .map((a) => (
                                                    <option key={a.id} value={a.id}>
                                                        {a.code} - {a.name}
                                                    </option>
                                                ))}
                                        </select>
                                        {errors[`settings.${s.key}`] && (
                                            <p className="mt-1 text-xs text-red-600">{errors[`settings.${s.key}`]}</p>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {can.update && (
                    <div className="flex justify-end">
                        <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">
                            Simpan
                        </button>
                    </div>
                )}
            </form>
        </AuthenticatedLayout>
    );
}