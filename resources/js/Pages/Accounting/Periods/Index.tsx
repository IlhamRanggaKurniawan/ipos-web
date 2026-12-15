import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Period = { id: number; label: string; closed_at: string; year_closed: boolean; accounts: number; can_reopen: boolean };
type Props = {
    entities: Tab[];
    periods: Period[];
    next: { year: number; month: number; label: string } | null;
    can: { close: boolean; reopen: boolean };
};

export default function Index({ entities, periods, next, can }: Props) {
    const { errors } = usePage<any>().props;
    const [year, setYear] = useState(String(new Date().getFullYear() - 1));
    const [month, setMonth] = useState('12');
    const [closeYear, setCloseYear] = useState(false);

    const target = next ?? { year: Number(year), month: Number(month), label: `${month}/${year}` };
    const isDec = target.month === 12;

    const close = () => {
        if (confirm(`Tutup periode ${target.label}? Transaksi bertanggal sampai akhir periode ini tidak dapat diubah.`)) {
            router.post(route('accounting.periods.close'), { year: target.year, month: target.month, close_year: isDec && closeYear }, { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Akuntansi</h2>}>
            <Head title="Tutup Periode" />
            <div className="mx-auto max-w-4xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="periods" />

                {Object.values(errors ?? {}).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => <li key={k}>{String(v)}</li>)}
                    </ul>
                )}

                {can.close && (
                    <section className="space-y-3 rounded bg-white p-4 shadow-sm">
                        <h3 className="font-medium text-gray-800">{next ? `Tutup berikutnya: ${next.label}` : 'Tutup periode pertama'}</h3>
                        {!next && (
                            <div className="flex gap-2 text-sm">
                                <input type="number" className="w-24 rounded border-gray-300 text-sm" value={year} onChange={(e) => setYear(e.target.value)} />
                                <input type="number" min={1} max={12} className="w-20 rounded border-gray-300 text-sm" value={month} onChange={(e) => setMonth(e.target.value)} />
                            </div>
                        )}
                        {isDec && (
                            <label className="flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" checked={closeYear} onChange={(e) => setCloseYear(e.target.checked)} />
                                Sekaligus tutup tahun (pindahkan laba rugi berjalan ke Laba Ditahan)
                            </label>
                        )}
                        <button onClick={close} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Tutup periode</button>
                    </section>
                )}

                <div className="overflow-x-auto rounded bg-white shadow-sm">
                    <table className="min-w-full text-sm">
                        <thead className="bg-gray-50 text-left text-gray-600">
                            <tr><th className="px-3 py-2">Periode</th><th className="px-3 py-2">Ditutup</th><th className="px-3 py-2">Tutup tahun</th><th className="px-3 py-2 text-right">Akun bersaldo</th><th /></tr>
                        </thead>
                        <tbody>
                            {periods.map((p) => (
                                <tr key={p.id} className="border-t">
                                    <td className="px-3 py-2">{p.label}</td>
                                    <td className="px-3 py-2">{p.closed_at}</td>
                                    <td className="px-3 py-2">{p.year_closed ? 'Ya' : '-'}</td>
                                    <td className="px-3 py-2 text-right">{p.accounts}</td>
                                    <td className="px-3 py-2 text-right">
                                        {can.reopen && p.can_reopen && (
                                            <button
                                                className="text-red-600"
                                                onClick={() => confirm(`Buka kembali ${p.label}?`) && router.post(route('accounting.periods.reopen', p.id), {}, { preserveScroll: true })}
                                            >
                                                Buka kembali
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {periods.length === 0 && <tr><td className="px-3 py-4 text-center text-gray-500" colSpan={5}>Belum ada periode yang ditutup.</td></tr>}
                        </tbody>
                    </table>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
