import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Role = { id: number; name: string; builtin: boolean; users: number };
type Props = { entities: Tab[]; roles: Role[]; can: { create: boolean; update: boolean; delete: boolean } };

export default function Index({ entities, roles, can }: Props) {
    const { errors } = usePage<any>().props;
    const [name, setName] = useState('');

    const create = (e: FormEvent) => {
        e.preventDefault();
        router.post(route('settings.roles.store'), { name });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pengaturan</h2>}>
            <Head title="Hak Akses" />
            <div className="mx-auto max-w-4xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="roles" />
                {Object.values(errors ?? {}).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{String(v)}</li>)}
                    </ul>
                )}
                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600"><tr><th className="px-3 py-2">Peran</th><th className="px-3 py-2">Jenis</th><th className="px-3 py-2 text-right">Pengguna</th><th /></tr></thead>
                        <tbody>
                            {roles.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-3 py-2">{r.name}</td>
                                    <td className="px-3 py-2">{r.builtin ? 'Bawaan' : 'Kustom'}</td>
                                    <td className="px-3 py-2 text-right">{r.users}</td>
                                    <td className="space-x-3 px-3 py-2 text-right">
                                        <Link href={route('settings.roles.edit', r.id)} className="text-indigo-600">{can.update && r.name !== 'Administrator' ? 'Atur hak' : 'Lihat'}</Link>
                                        {can.delete && !r.builtin && r.users === 0 && (
                                            <button className="text-red-600" onClick={() => confirm(`Hapus peran ${r.name}?`) && router.delete(route('settings.roles.destroy', r.id))}>Hapus</button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {can.create && (
                    <form onSubmit={create} className="flex items-end gap-2 rounded bg-white p-4 shadow-sm">
                        <label className="text-sm font-medium text-gray-700">Peran kustom baru<br />
                            <input className="rounded border-gray-300 text-sm" value={name} onChange={(e) => setName(e.target.value)} />
                        </label>
                        <button className="rounded bg-indigo-600 px-3 py-1.5 text-sm text-white">Buat</button>
                    </form>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
