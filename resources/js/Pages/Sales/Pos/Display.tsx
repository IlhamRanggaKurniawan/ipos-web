import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Row = { label: string; qty: string; price: string; total: number };
type State =
    | { type: 'idle' }
    | { type: 'cart'; lines: Row[]; total: number }
    | { type: 'pay'; total: number; tendered: number }
    | { type: 'thanks'; total: number; change: number };

const rp = (v: number | string) => 'Rp ' + Math.round(Number(v)).toLocaleString('id-ID');

/** Layar pelanggan: hanya menampilkan data yang dikirim jendela kasir; tidak memanggil server. */
export default function Display({ company }: { company: string | null }) {
    const [s, setS] = useState<State>({ type: 'idle' });

    useEffect(() => {
        const ch = new BroadcastChannel('pos-display');
        ch.onmessage = (e) => {
            const d = e.data;
            if (d.type === 'cart') setS(d.lines.length ? { type: 'cart', lines: d.lines, total: d.total } : { type: 'idle' });
            else if (d.type === 'pay' || d.type === 'thanks') setS(d);
        };
        return () => ch.close();
    }, []);

    useEffect(() => {
        if (s.type !== 'thanks') return;
        const t = setTimeout(() => setS({ type: 'idle' }), 8000);
        return () => clearTimeout(t);
    }, [s]);

    return (
        <div className="flex min-h-screen flex-col bg-gray-900 p-8 text-white">
            <Head title="Layar Pelanggan" />
            <div className="mb-4 text-2xl font-semibold">{company}</div>
            {s.type === 'idle' && <div className="m-auto text-4xl text-gray-300">Selamat datang</div>}
            {s.type === 'cart' && (
                <>
                    <div className="flex-1 space-y-2 overflow-y-auto text-xl">
                        {s.lines.map((l, i) => (
                            <div key={i} className="flex justify-between border-b border-gray-700 pb-1">
                                <span>{l.label} <span className="text-gray-400">{l.qty} x {rp(l.price)}</span></span>
                                <span className="tabular-nums">{rp(l.total)}</span>
                            </div>
                        ))}
                    </div>
                    <div className="mt-4 flex justify-between text-5xl font-bold"><span>Total</span><span className="tabular-nums">{rp(s.total)}</span></div>
                </>
            )}
            {s.type === 'pay' && (
                <div className="m-auto space-y-4 text-center">
                    <div className="text-3xl text-gray-300">Total belanja</div>
                    <div className="text-7xl font-bold tabular-nums">{rp(s.total)}</div>
                    {s.tendered > s.total && <div className="text-3xl text-green-400">Kembali {rp(s.tendered - s.total)}</div>}
                </div>
            )}
            {s.type === 'thanks' && (
                <div className="m-auto space-y-4 text-center">
                    <div className="text-6xl font-bold">Terima kasih</div>
                    {s.change > 0 && <div className="text-4xl text-green-400">Kembali {rp(s.change)}</div>}
                </div>
            )}
        </div>
    );
}
