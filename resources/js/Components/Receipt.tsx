export type ReceiptData = {
    id: number;
    company: { name: string | null; address: string | null; phone: string | null };
    number: string;
    date: string;
    time: string | null;
    cashier: string | null;
    customer: string | null;
    department: string | null;
    lines: { name: string; qty: string; unit: string; price: string; total: string }[];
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