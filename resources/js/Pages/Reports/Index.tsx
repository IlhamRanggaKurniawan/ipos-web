import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';

type Props = { groups: Record<string, { slug: string; title: string }[]> };

export default function Index({ groups }: Props) {
    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Laporan</h2>}>
            <Head title="Laporan" />
            <div className="mx-auto grid max-w-6xl grid-cols-1 gap-4 px-4 py-6 sm:px-6 md:grid-cols-2 lg:grid-cols-3 lg:px-8">
                {Object.entries(groups).map(([group, reports]) => (
                    <section key={group} className="rounded bg-white p-4 shadow-sm">
                        <h3 className="mb-2 font-semibold text-gray-800">{group}</h3>
                        <ul className="space-y-1 text-sm">
                            {reports.map((r) => (
                                <li key={r.slug}>
                                    <Link href={route('reports.show', r.slug)} className="text-indigo-600 hover:underline">{r.title}</Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </AuthenticatedLayout>
    );
}
