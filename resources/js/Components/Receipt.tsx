import { connect, downloadBytes, fromBase64, isConnected, printerSupport, reconnect, sendBytes } from '@/lib/printer';
import axios from 'axios';
import { useEffect, useState } from 'react';

export type ReceiptData = {
    id: number;
    company: { name: string | null; address: string | null; phone: string | null };
    number: string;
    date: string;
    time: string | null;
    cashier: string | null;
    customer: string | null;
    department: string | null;
    lines: { name: string; qty: string; unit: string; price: string; total: string; serials?: string[] }[];
    gross_total: string;
    discount: string;
    total: string;
    payments: { label: string; amount: string }[];
};

type Props = {
    data: ReceiptData;
    width: 58 | 80;
    onWidth: (w: 58 | 80) => void;
    tendered?: number;
    change?: number;
    onClose: () => void;
};

const money = (v: string | number) => Number(v).toLocaleString('id-ID');

export default function Receipt({ data, width, onWidth, tendered, change, onClose }: Props) {
    const [ready, setReady] = useState(isConnected());
    const [msg, setMsg] = useState('');
    const cols = width === 58 ? 32 : 48;

    useEffect(() => { reconnect().then(setReady); }, []);

    const escpos = async (mode: 'print' | 'file') => {
        setMsg('');
        try {
            const r = await axios.get(route('sales.pos.escpos', data.id), {
                params: { cols, drawer: localStorage.getItem('printer.drawer') === '1' ? 1 : 0, tendered, change },
            });
            const bytes = fromBase64(r.data.data);
            if (mode === 'file') downloadBytes(bytes, `${data.number.replace(/[^A-Za-z0-9_-]/g, '_')}.bin`);
            else await sendBytes(bytes);
        } catch (e: any) {
            setMsg(e?.message ?? 'Gagal mencetak.');
        }
    };

    const pair = async (kind: 'serial' | 'usb') => {
        setMsg('');
        try { await connect(kind); setReady(true); } catch (e: any) { setMsg(e?.message ?? 'Gagal menyambung.'); }
    };
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 print:bg-transparent">
            <style>{`@media print {
                body * { visibility: hidden; }
                .receipt-print, .receipt-print * { visibility: visible; }
                .receipt-print { position: absolute; left: 0; top: 0; }
                @page { margin: 2mm; }
            }`}</style>

            <div className="max-h-full overflow-y-auto rounded bg-white p-4 shadow">
                <div className="receipt-print mx-auto font-mono text-[11px] leading-tight text-black" style={{ width: `${width}mm` }}>
                    <div className="text-center">
                        <div className="text-sm font-bold">{data.company.name}</div>
                        {data.company.address && <div>{data.company.address}</div>}
                        {data.company.phone && <div>{data.company.phone}</div>}
                    </div>
                    <div className="my-1 border-t border-dashed border-black" />
                    <div>No   : {data.number}</div>
                    <div>Tgl  : {data.date} {data.time}</div>
                    <div>Kasir: {data.cashier ?? '-'}</div>
                    <div>Plg  : {data.customer ?? '-'}</div>
                    <div className="my-1 border-t border-dashed border-black" />
                    {data.lines.map((l, i) => (
                        <div key={i} className="mb-1">
                            <div>{l.name}</div>
                            {l.serials && l.serials.length > 0 && <div>SN: {l.serials.join(', ')}</div>}
                            <div className="flex justify-between">
                                <span>{l.qty} {l.unit} x {money(l.price)}</span>
                                <span>{money(l.total)}</span>
                            </div>
                        </div>
                    ))}
                    <div className="my-1 border-t border-dashed border-black" />
                    {Number(data.discount) > 0 && (
                        <div className="flex justify-between"><span>Diskon</span><span>-{money(data.discount)}</span></div>
                    )}
                    <div className="flex justify-between text-sm font-bold"><span>TOTAL</span><span>{money(data.total)}</span></div>
                    {data.payments.map((p, i) => (
                        <div key={i} className="flex justify-between"><span>{p.label}</span><span>{money(p.amount)}</span></div>
                    ))}
                    {tendered !== undefined && (
                        <>
                            <div className="flex justify-between"><span>Diterima</span><span>{money(tendered)}</span></div>
                            <div className="flex justify-between"><span>Kembali</span><span>{money(change ?? 0)}</span></div>
                        </>
                    )}
                    <div className="my-1 border-t border-dashed border-black" />
                    <div className="text-center">Terima kasih</div>
                </div>

                <div className="mt-3 space-y-1 border-t pt-2 text-xs print:hidden">
                    <div className="flex flex-wrap items-center gap-2">
                        {ready ? (
                            <button onClick={() => escpos('print')} className="rounded bg-green-600 px-3 py-1 text-white">Cetak ESC/POS</button>
                        ) : (
                            <>
                                {printerSupport.serial && <button onClick={() => pair('serial')} className="rounded bg-gray-100 px-2 py-1">Sambung printer (serial/Bluetooth)</button>}
                                {printerSupport.usb && <button onClick={() => pair('usb')} className="rounded bg-gray-100 px-2 py-1">Sambung printer (USB)</button>}
                                {!printerSupport.serial && !printerSupport.usb && <span className="text-gray-500">Browser tidak mendukung printer langsung.</span>}
                            </>
                        )}
                        <button onClick={() => escpos('file')} className="rounded bg-gray-100 px-2 py-1">Unduh .bin</button>
                        <label className="flex items-center gap-1">
                            <input type="checkbox" defaultChecked={localStorage.getItem('printer.drawer') === '1'} onChange={(e) => localStorage.setItem('printer.drawer', e.target.checked ? '1' : '0')} />
                            Buka laci uang
                        </label>
                    </div>
                    {msg && <div className="text-red-600">{msg}</div>}
                </div>

                <div className="mt-3 flex items-center justify-between gap-2 print:hidden">
                    <select className="rounded border-gray-300 text-sm" value={width} onChange={(e) => onWidth(Number(e.target.value) as 58 | 80)}>
                        <option value={58}>Kertas 58 mm</option>
                        <option value={80}>Kertas 80 mm</option>
                    </select>
                    <div className="space-x-2">
                        <button onClick={() => window.print()} className="rounded bg-indigo-600 px-3 py-1 text-sm text-white">Cetak</button>
                        <button onClick={onClose} className="rounded bg-gray-100 px-3 py-1 text-sm text-gray-700">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    );
}