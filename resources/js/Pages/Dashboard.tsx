import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';

type Day = { date: string; sales: number; purchases: number };
type Charts = {
    range: [string, string];
    trend: { days: Day[]; sales: boolean; purchases: boolean } | null;
    top_items: { label: string; value: number }[] | null;
    debts: { label: string; value: number }[] | null;
    low_stock: number | null;
};

const rp = (v: number) => 'Rp ' + Math.round(v).toLocaleString('id-ID');
const short = (v: number) => (v >= 1e9 ? (v / 1e9).toFixed(1) + ' M' : v >= 1e6 ? (v / 1e6).toFixed(1) + ' jt' : v >= 1e3 ? (v / 1e3).toFixed(0) + ' rb' : String(Math.round(v)));
const SALES = '#4f46e5';
const BUY = '#d97706';

function Trend({ days, sales, purchases }: NonNullable<Charts['trend']>) {
    const W = 720, H = 220, L = 52, B = 24, T = 10, R = 10;
    const max = Math.max(1, ...days.map((d) => Math.max(sales ? d.sales : 0, purchases ? d.purchases : 0)));
    const x = (i: number) => L + (i * (W - L - R)) / Math.max(1, days.length - 1);
    const y = (v: number) => T + (1 - v / max) * (H - T - B);
    const line = (k: 'sales' | 'purchases') => days.map((d, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(d[k]).toFixed(1)}`).join(' ');
    const ticks = [0, 0.5, 1];

    return (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full" role="img" aria-label="Grafik penjualan dan pembelian 30 hari terakhir">
            {ticks.map((t) => (
                <g key={t}>
                    <line x1={L} x2={W - R} y1={y(max * t)} y2={y(max * t)} stroke="#e5e7eb" />
                    <text x={L - 6} y={y(max * t) + 4} textAnchor="end" fontSize="10" fill="#6b7280">{short(max * t)}</text>
                </g>
            ))}
            {[0, Math.floor(days.length / 2), days.length - 1].map((i) => (
                <text key={i} x={x(i)} y={H - 6} textAnchor="middle" fontSize="10" fill="#6b7280">{days[i].date.slice(5)}</text>
            ))}
            {sales && <path d={line('sales')} fill="none" stroke={SALES} strokeWidth="2" />}
            {purchases && <path d={line('purchases')} fill="none" stroke={BUY} strokeWidth="2" />}
            {days.map((d, i) => (
                <circle key={d.date} cx={x(i)} cy={y(sales ? d.sales : d.purchases)} r="6" fill="transparent">
                    <title>{`${d.date}${sales ? ` | Penjualan ${rp(d.sales)}` : ''}${purchases ? ` | Pembelian ${rp(d.purchases)}` : ''}`}</title>
                </circle>
            ))}
        </svg>
    );
}

function Bars({ rows, color }: { rows: { label: string; value: number }[]; color: string }) {
    const max = Math.max(1, ...rows.map((r) => r.value));
    return (
        <ul className="space-y-2 text-sm">
            {rows.map((r) => (
                <li key={r.label}>
                    <div className="flex justify-between"><span className="truncate pr-2">{r.label}</span><span className="tabular-nums text-gray-600">{rp(r.value)}</span></div>
                    <div className="h-2 rounded bg-gray-100"><div className="h-2 rounded" style={{ width: `${(r.value / max) * 100}%`, background: color }} /></div>
                </li>
            ))}
            {rows.length === 0 && <li className="text-gray-500">Belum ada data.</li>}
        </ul>
    );
}

export default function Dashboard({ charts }: { charts: Charts }) {
    const empty = !charts.trend && !charts.top_items && !charts.debts && charts.low_stock === null;

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold leading-tight text-gray-800">Dashboard</h2>}>
            <Head title="Dashboard" />
            <div className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                {empty && <div className="rounded bg-white p-6 text-gray-700 shadow-sm">Selamat datang. Pilih menu di atas untuk mulai bekerja.</div>}

                {(charts.debts || charts.low_stock !== null) && (
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        {charts.debts?.map((d) => (
                            <div key={d.label} className="rounded bg-white p-4 shadow-sm"><div className="text-sm text-gray-500">{d.label}</div><div className="text-xl font-semibold tabular-nums">{rp(d.value)}</div></div>
                        ))}
                        {charts.low_stock !== null && (
                            <div className="rounded bg-white p-4 shadow-sm"><div className="text-sm text-gray-500">Item di bawah stok minimum</div><div className="text-xl font-semibold tabular-nums">{charts.low_stock}</div></div>
                        )}
                    </div>
                )}

                {charts.trend && (
                    <section className="rounded bg-white p-4 shadow-sm">
                        <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <h3 className="font-semibold">Transaksi 30 hari terakhir</h3>
                            <div className="flex gap-3 text-xs text-gray-600">
                                {charts.trend.sales && <span><span className="mr-1 inline-block h-2 w-3 align-middle" style={{ background: SALES }} />Penjualan</span>}
                                {charts.trend.purchases && <span><span className="mr-1 inline-block h-2 w-3 align-middle" style={{ background: BUY }} />Pembelian</span>}
                            </div>
                        </div>
                        <Trend {...charts.trend} />
                    </section>
                )}

                {charts.top_items && (
                    <section className="rounded bg-white p-4 shadow-sm">
                        <h3 className="mb-2 font-semibold">5 item terlaris (nilai penjualan, 30 hari)</h3>
                        <Bars rows={charts.top_items} color={SALES} />
                    </section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
