import MasterTabs, { Tab } from '@/Components/MasterTabs';
import Pagination, { PageLink } from '@/Components/Pagination';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type User = { id: number; name: string; username: string; email: string; role: string; status: string; last_login: string | null; is_self: boolean };
type Invitation = { id: number; role: string; email: string | null; expires_at: string };
type Props = {
    entities: Tab[];
    users: { data: User[]; links: PageLink[] };
    filters: { search: string };
    invitations: Invitation[];
    roles: string[];
    inviteLink: string | null;
    can: { create: boolean; update: boolean; delete: boolean };
};

export default function Index({ entities, users, filters, invitations, roles, inviteLink, can }: Props) {
    const { errors } = usePage<any>().props;
    const [search, setSearch] = useState(filters.search);
    const [role, setRole] = useState(roles.find((r) => r === 'Staf Penjualan') ?? roles[0] ?? '');
    const [email, setEmail] = useState('');

    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('settings.users.index'), { search }, { preserveState: true });
    };
    const invite = (e: FormEvent) => {
        e.preventDefault();
        router.post(route('settings.users.invite'), { role, email }, { preserveScroll: true, onSuccess: () => setEmail('') });
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pengaturan</h2>}>
            <Head title="User" />
            <div className="mx-auto max-w-6xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="users" />

                {Object.values(errors ?? {}).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{String(v)}</li>)}
                    </ul>
                )}

                <div className="flex items-center justify-between">
                    <form onSubmit={find} className="flex gap-2">
                        <input className="rounded border-gray-300 text-sm" placeholder="Nama, email, username" value={search} onChange={(e) => setSearch(e.target.value)} />
                        <button className="rounded bg-white px-3 py-1 text-sm shadow-sm">Cari</button>
                    </form>
                    {can.create && <Link href={route('settings.users.create')} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">Tambah user</Link>}
                </div>

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr><th className="px-3 py-2">Nama</th><th className="px-3 py-2">Username</th><th className="px-3 py-2">Email</th><th className="px-3 py-2">Peran</th><th className="px-3 py-2">Status</th><th className="px-3 py-2">Masuk terakhir</th><th /></tr>
                        </thead>
                        <tbody>
                            {users.data.map((u) => (
                                <tr key={u.id} className="border-t">
                                    <td className="px-3 py-2">{u.name}{u.is_self && ' (Anda)'}</td>
                                    <td className="px-3 py-2">{u.username}</td>
                                    <td className="px-3 py-2">{u.email}</td>
                                    <td className="px-3 py-2">{u.role}</td>
                                    <td className="px-3 py-2">{u.status === 'active' ? 'Aktif' : 'Nonaktif'}</td>
                                    <td className="px-3 py-2">{u.last_login ?? '-'}</td>
                                    <td className="space-x-3 px-3 py-2 text-right">
                                        {can.update && <Link href={route('settings.users.edit', u.id)} className="text-indigo-600">Ubah</Link>}
                                        {can.delete && !u.is_self && (
                                            <button className="text-red-600" onClick={() => confirm(`Hapus pengguna ${u.name}?`) && router.delete(route('settings.users.destroy', u.id), { preserveScroll: true })}>Hapus</button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination links={users.links} />

                {can.create && (
                    <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                        <h3 className="font-medium text-gray-800">Undang staf</h3>
                        <p className="text-xs text-gray-500">Tautan berlaku 7 hari dan hanya bisa dipakai sekali. Kirim tautan ke staf; bila tidak ada SMTP, atur sandi staf lewat tombol Ubah.</p>
                        <form onSubmit={invite} className="flex flex-wrap items-end gap-2">
                            <label className="text-sm">Peran<br />
                                <select className="rounded border-gray-300 text-sm" value={role} onChange={(e) => setRole(e.target.value)}>{roles.map((r) => <option key={r}>{r}</option>)}</select>
                            </label>
                            <label className="text-sm">Email (opsional)<br />
                                <input type="email" className="rounded border-gray-300 text-sm" value={email} onChange={(e) => setEmail(e.target.value)} />
                            </label>
                            <button className="rounded bg-indigo-600 px-3 py-1.5 text-sm text-white">Buat tautan</button>
                        </form>
                        {inviteLink && (
                            <div className="rounded bg-green-50 p-3 text-sm text-green-800">
                                Tautan undangan (salin sekarang): <input readOnly className="mt-1 w-full rounded border-gray-300 text-xs" value={inviteLink} onFocus={(e) => e.target.select()} />
                            </div>
                        )}
                        {invitations.length > 0 && (
                            <table className="min-w-full text-sm">
                                <thead className="text-left text-gray-600"><tr><th className="py-1">Peran</th><th>Email</th><th>Berlaku sampai</th><th /></tr></thead>
                                <tbody>
                                    {invitations.map((i) => (
                                        <tr key={i.id} className="border-t">
                                            <td className="py-1">{i.role}</td><td>{i.email ?? '-'}</td><td>{i.expires_at}</td>
                                            <td className="text-right">{can.delete && <button className="text-red-600" onClick={() => router.delete(route('settings.invitations.destroy', i.id), { preserveScroll: true })}>Cabut</button>}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
