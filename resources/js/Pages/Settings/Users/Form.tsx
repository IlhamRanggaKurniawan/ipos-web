import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type UserData = { id?: number; name: string; username: string; email: string; role: string; status: string; password: string };
type Props = { entities: Tab[]; user: UserData | null; roles: string[] };

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';

export default function Form({ entities, user, roles }: Props) {
    const form = useForm<UserData>(user ?? { name: '', username: '', email: '', role: roles[0] ?? '', status: 'active', password: '' });
    const { data } = form;
    const errors = form.errors as Record<string, string>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (user?.id) form.put(route('settings.users.update', user.id));
        else form.post(route('settings.users.store'));
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pengaturan</h2>}>
            <Head title={user ? 'Ubah user' : 'Tambah user'} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="users" />
                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{v}</li>)}
                    </ul>
                )}
                <section className="grid grid-cols-1 gap-3 rounded bg-white p-4 shadow-sm md:grid-cols-2">
                    <label className="block text-sm font-medium text-gray-700">Nama
                        <input className={inp} value={data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">Username
                        <input className={inp} value={data.username} onChange={(e) => form.setData('username', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">Email
                        <input type="email" className={inp} value={data.email} onChange={(e) => form.setData('email', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium text-gray-700">Peran
                        <select className={inp} value={data.role} onChange={(e) => form.setData('role', e.target.value)}>{roles.map((r) => <option key={r}>{r}</option>)}</select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">Status
                        <select className={inp} value={data.status} onChange={(e) => form.setData('status', e.target.value)}>
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif (tidak bisa masuk)</option>
                        </select>
                    </label>
                    <label className="block text-sm font-medium text-gray-700">{user ? 'Ganti kata sandi (kosongkan bila tidak)' : 'Kata sandi awal'}
                        <input type="password" autoComplete="new-password" className={inp} value={data.password} onChange={(e) => form.setData('password', e.target.value)} />
                    </label>
                    {user && <p className="text-xs text-gray-500 md:col-span-2">Sandi yang diatur Administrator wajib diganti pengguna saat masuk berikutnya.</p>}
                </section>
                <div className="flex justify-end gap-2">
                    <Link href={route('settings.users.index')} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
