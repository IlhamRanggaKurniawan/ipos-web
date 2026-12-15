import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Props = {
    entities: Tab[];
    role: { id: number; name: string; locked: boolean };
    granted: string[];
    modules: { key: string; label: string; forms: { key: string; label: string }[] }[];
    actions: string[];
    can: { update: boolean };
};

const ACTION_LABEL: Record<string, string> = { view: 'Lihat', create: 'Tambah', update: 'Ubah', delete: 'Hapus' };

export default function Edit({ entities, role, granted, modules, actions, can }: Props) {
    const { errors } = usePage<any>().props;
    const [set, setSet] = useState<Set<string>>(new Set(granted));
    const editable = can.update && !role.locked;

    const toggle = (name: string) => {
        const next = new Set(set);
        next.has(name) ? next.delete(name) : next.add(name);
        setSet(next);
    };
    const toggleModule = (key: string, forms: { key: string }[], on: boolean) => {
        const next = new Set(set);
        forms.forEach((f) => actions.forEach((a) => (on ? next.add(`${key}.${f.key}.${a}`) : next.delete(`${key}.${f.key}.${a}`))));
        setSet(next);
    };
    const save = () => router.put(route('settings.roles.update', role.id), { permissions: Array.from(set) }, { preserveScroll: true });

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Pengaturan</h2>}>
            <Head title={`Hak akses ${role.name}`} />
            <div className="mx-auto max-w-5xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="roles" />
                <div className="flex items-center justify-between">
                    <h3 className="text-lg font-semibold text-gray-800">Peran: {role.name}</h3>
                    <Link href={route('settings.roles.index')} className="text-sm text-indigo-600">&larr; Daftar peran</Link>
                </div>
                {role.locked && <p className="rounded bg-blue-50 p-3 text-sm text-blue-800">Administrator selalu memegang semua hak dan tidak dapat diubah.</p>}
                {Object.values(errors ?? {}).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">{Object.entries(errors).map(([k, v]) => <li key={k}>{String(v)}</li>)}</ul>
                )}
                {modules.map((m) => (
                    <section key={m.key} className="overflow-x-auto rounded bg-white shadow-sm">
                        <div className="flex items-center justify-between bg-gray-50 px-3 py-2">
                            <h4 className="font-medium text-gray-800">{m.label}</h4>
                            {editable && (
                                <span className="space-x-3 text-xs">
                                    <button type="button" className="text-indigo-600" onClick={() => toggleModule(m.key, m.forms, true)}>Pilih semua</button>
                                    <button type="button" className="text-gray-500" onClick={() => toggleModule(m.key, m.forms, false)}>Kosongkan</button>
                                </span>
                            )}
                        </div>
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-500"><tr><th className="px-3 py-1">Form</th>{actions.map((a) => <th key={a} className="w-20 px-3 py-1 text-center">{ACTION_LABEL[a] ?? a}</th>)}</tr></thead>
                            <tbody>
                                {m.forms.map((f) => (
                                    <tr key={f.key} className="border-t">
                                        <td className="px-3 py-1">{f.label}</td>
                                        {actions.map((a) => {
                                            const name = `${m.key}.${f.key}.${a}`;
                                            return <td key={a} className="text-center"><input type="checkbox" disabled={!editable} checked={role.locked || set.has(name)} onChange={() => toggle(name)} /></td>;
                                        })}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                ))}
                {editable && <div className="flex justify-end"><button onClick={save} className="rounded bg-indigo-600 px-4 py-1.5 text-sm text-white">Simpan hak akses</button></div>}
            </div>
        </AuthenticatedLayout>
    );
}
