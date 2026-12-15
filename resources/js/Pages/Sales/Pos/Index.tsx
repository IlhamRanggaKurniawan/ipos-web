import SerialRow from '@/Components/SerialRow';
import Receipt, { ReceiptData } from '@/Components/Receipt';
import { fromBase64, reconnect, sendBytes } from '@/lib/printer';
import { Head, Link } from '@inertiajs/react';
import axios from 'axios';
import { Fragment, useEffect, useRef, useState } from 'react';

type Unit = { unit_id: number; name: string };
type Line = {
    uid: number;
    item_id: string;
    label: string;
    unit_id: string;
    qty: string;
    price: string;
    disc1: string;
    disc2: string;
    disc3: string;
    stock: string | null;
    track_serial?: boolean;
    serials?: string[];
    units: Unit[];
};
type Payment = { method: string; bank_id: string; amount: string };
type PayState = { total: string; payments: Payment[]; tendered: string; error: string };
type Held = { id: number; note: string | null; cashier: string | null; created: string; lines: number };
type Found = { id: number; code: string; name: string; base_unit_id: number; units: Unit[]; track_serial?: boolean };
type Props = {
    company: string | null;
    departments: { id: number; code: string; name: string }[];
    customers: { id: number; code: string; name: string }[];
    banks: { id: number; name: string }[];
    methods: { value: string; label: string }[];
    defaultCustomerId: number | null;
    heldCount: number;
};

const num = (v: string | number) => Number(v) || 0;
const money = (v: number | string) => Math.round(Number(v)).toLocaleString('id-ID');
const messages = (e: any): string => {
    const errs = e?.response?.data?.errors;
    if (errs) return (Object.values(errs) as string[][]).flat().join(' ');
    return e?.response?.data?.message ?? 'Terjadi kesalahan.';
};

let counter = 0;

export default function Pos({ company, departments, customers, banks, methods, defaultCustomerId, heldCount }: Props) {
    const storedDept = localStorage.getItem('pos.department');
    const [departmentId, setDepartmentId] = useState(
        storedDept && departments.some((d) => String(d.id) === storedDept) ? storedDept : departments[0] ? String(departments[0].id) : '',
    );
    const [customerId, setCustomerId] = useState(defaultCustomerId ? String(defaultCustomerId) : customers[0] ? String(customers[0].id) : '');
    const [lines, setLines] = useState<Line[]>([]);
    const [scan, setScan] = useState('');
    const [results, setResults] = useState<Found[]>([]);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [held, setHeld] = useState<Held[] | null>(null);
    const [heldTotal, setHeldTotal] = useState(heldCount);
    const [pay, setPay] = useState<PayState | null>(null);
    const [receipt, setReceipt] = useState<{ data: ReceiptData; tendered?: number; change?: number } | null>(null);
    const [width, setWidth] = useState<58 | 80>(localStorage.getItem('pos.width') === '58' ? 58 : 80);
    const scanRef = useRef<HTMLInputElement>(null);

    useEffect(() => scanRef.current?.focus(), [receipt, pay, held]);

    const lineTotal = (l: Line) =>
        num(l.qty) * num(l.price) * (1 - num(l.disc1) / 100) * (1 - num(l.disc2) / 100) * (1 - num(l.disc3) / 100);
    const estimate = lines.reduce((s, l) => s + lineTotal(l), 0);

    const cartPayload = () => ({
        customer_id: customerId,
        department_id: departmentId,
        lines: lines.map((l) => ({ item_id: l.item_id, unit_id: l.unit_id, qty: l.qty, serials: l.serials ?? [] })),
    });

    const fetchQuote = (itemId: string, unitId: string, qty: string, customer = customerId) =>
        axios
            .get(route('sales.quote'), { params: { item_id: itemId, unit_id: unitId, qty: qty || 1, customer_id: customer } })
            .then((r) => ({ price: r.data.price, disc1: r.data.disc1, disc2: r.data.disc2, disc3: r.data.disc3 }));

    const requote = (l: Line, customer = customerId) =>
        fetchQuote(l.item_id, l.unit_id, l.qty, customer)
            .then((q) => setLines((prev) => prev.map((x) => (x.uid === l.uid ? { ...x, ...q } : x))))
            .catch((e) => setError(messages(e)));

    const patchLine = (uid: number, p: Partial<Line>) => setLines((prev) => prev.map((x) => (x.uid === uid ? { ...x, ...p } : x)));

    const pushLine = (incoming: Omit<Line, 'uid'>) => {
        const existing = lines.find((l) => l.item_id === incoming.item_id && l.unit_id === incoming.unit_id);

        if (existing) {
            const next = { ...existing, qty: String(num(existing.qty) + num(incoming.qty)) };
            patchLine(existing.uid, { qty: next.qty });
            requote(next);
        } else {
            setLines((prev) => [...prev, { ...incoming, uid: ++counter }]);
        }
    };

    const addFound = async (it: Found) => {
        try {
            const q = await fetchQuote(String(it.id), String(it.base_unit_id), '1');
            pushLine({
                item_id: String(it.id),
                label: `${it.code} - ${it.name}`,
                unit_id: String(it.base_unit_id),
                qty: '1',
                stock: null,
                track_serial: it.track_serial,
                serials: [],
                units: it.units,
                ...q,
            });
            setScan('');
            setResults([]);
        } catch (e) {
            setError(messages(e));
        }
    };

    const onScan = async () => {
        const code = scan.trim();
        if (!code) return;
        setError('');

        try {
            const r = await axios.get(route('sales.pos.scan'), { params: { code, customer_id: customerId, department_id: departmentId } });
            pushLine(r.data);
            setScan('');
            setResults([]);
        } catch (e: any) {
            if (e.response?.status !== 404) {
                setError(messages(e));
                return;
            }

            const r = await axios.get(route('master.items.lookup'), { params: { q: code } });

            if (r.data.length === 1) await addFound(r.data[0]);
            else if (r.data.length === 0) setError('Item tidak ditemukan.');
            else setResults(r.data);
        }
    };

    const changeCustomer = (id: string) => {
        setCustomerId(id);
        lines.forEach((l) => requote(l, id));
    };

    const hold = async () => {
        if (lines.length === 0) return;
        const note = window.prompt('Keterangan keranjang (opsional):', '') ?? null;
        if (note === null) return;

        try {
            const r = await axios.post(route('sales.pos.hold'), {
                ...cartPayload(),
                note,
                lines: lines.map((l) => ({ item_id: l.item_id, unit_id: l.unit_id, qty: l.qty, label: l.label, units: l.units, serials: l.serials ?? [], track_serial: !!l.track_serial })),
            });
            setHeldTotal(r.data.count);
            setLines([]);
            setError('');
        } catch (e) {
            setError(messages(e));
        }
    };

    const openHeld = async () => {
        const r = await axios.get(route('sales.pos.held'));
        setHeld(r.data);
        setHeldTotal(r.data.length);
    };

    const resume = async (id: number) => {
        if (lines.length > 0 && !confirm('Keranjang saat ini akan diganti. Lanjutkan?')) return;

        try {
            const r = await axios.post(route('sales.pos.resume', id));
            setCustomerId(String(r.data.customer_id));
            if (departments.some((d) => String(d.id) === String(r.data.department_id))) setDepartmentId(String(r.data.department_id));

            const restored: Line[] = r.data.lines.map((l: any) => ({
                uid: ++counter, item_id: String(l.item_id), label: l.label, unit_id: String(l.unit_id), qty: String(l.qty),
                price: '', disc1: '', disc2: '', disc3: '', stock: null, units: l.units ?? [], track_serial: !!l.track_serial, serials: l.serials ?? [],
            }));
            setLines(restored);
            restored.forEach((l) => requote(l, String(r.data.customer_id)));
            setHeld(null);
            setHeldTotal((n) => Math.max(0, n - 1));
        } catch (e) {
            setError(messages(e));
            openHeld();
        }
    };

    const discard = async (id: number) => {
        if (!confirm('Hapus keranjang tertunda ini?')) return;
        const r = await axios.delete(route('sales.pos.discard', id));
        setHeldTotal(r.data.count);
        openHeld();
    };

    // Layar pelanggan: kirim keranjang ke jendela kedua lewat BroadcastChannel (satu browser, dua layar).
    const display = useRef<BroadcastChannel | null>(null);
    useEffect(() => {
        display.current = new BroadcastChannel('pos-display');
        return () => display.current?.close();
    }, []);
    useEffect(() => {
        display.current?.postMessage({
            type: 'cart',
            company,
            lines: lines.map((l) => ({ label: l.label, qty: l.qty, price: l.price, total: lineTotal(l) })),
            total: estimate,
        });
    }, [lines]);
    useEffect(() => {
        if (pay) display.current?.postMessage({ type: 'pay', total: num(pay.total), tendered: num(pay.tendered) });
    }, [pay?.total, pay?.tendered]);

    const openDrawer = async () => {
        try {
            if (!(await reconnect())) { setError('Printer/laci belum tersambung (sambung dari layar struk).'); return; }
            const r = await axios.post(route('sales.pos.drawer'));
            await sendBytes(fromBase64(r.data.data));
        } catch (e: any) {
            setError(e?.message ?? 'Gagal membuka laci.');
        }
    };

    const autoPrint = async (id: number, tendered?: number, change?: number) => {
        try {
            if (!(await reconnect())) return;
            const r = await axios.get(route('sales.pos.escpos', id), {
                params: { cols: width === 58 ? 32 : 48, drawer: localStorage.getItem('printer.drawer') === '1' ? 1 : 0, tendered, change },
            });
            await sendBytes(fromBase64(r.data.data));
        } catch (e: any) {
            setError(e?.message ?? 'Gagal mencetak otomatis.');
        }
    };

    const openPay = async () => {
        if (lines.length === 0 || busy) return;
        setBusy(true);
        setError('');

        try {
            const r = await axios.post(route('sales.pos.preview'), cartPayload());
            const total = String(r.data.total);
            setPay({ total, payments: [{ method: 'cash', bank_id: '', amount: total }], tendered: total, error: '' });
        } catch (e) {
            setError(messages(e));
        } finally {
            setBusy(false);
        }
    };

    const checkout = async () => {
        if (!pay || busy) return;
        setBusy(true);

        try {
            const r = await axios.post(route('sales.pos.checkout'), {
                ...cartPayload(),
                payments: pay.payments.map((p) => ({ method: p.method, bank_id: p.bank_id || null, amount: p.amount })),
            });
            const cash = pay.payments.filter((p) => p.method === 'cash').reduce((s, p) => s + num(p.amount), 0);

            setReceipt({
                data: r.data,
                tendered: cash > 0 ? num(pay.tendered) : undefined,
                change: cash > 0 ? Math.max(0, num(pay.tendered) - cash) : undefined,
            });
            display.current?.postMessage({ type: 'thanks', total: num(r.data.total), change: cash > 0 ? Math.max(0, num(pay.tendered) - cash) : 0 });
            if (localStorage.getItem('printer.auto') === '1') autoPrint(r.data.id, cash > 0 ? num(pay.tendered) : undefined, cash > 0 ? Math.max(0, num(pay.tendered) - cash) : undefined);
            setLines([]);
            setPay(null);
        } catch (e) {
            setPay({ ...pay, error: messages(e) });
        } finally {
            setBusy(false);
        }
    };

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'F5') {
                e.preventDefault();
                hold();
            } else if (e.key === 'F8') {
                e.preventDefault();
                openPay();
            } else if (e.key === 'Escape') {
                setPay(null);
                setHeld(null);
                setResults([]);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    const paid = pay ? pay.payments.reduce((s, p) => s + num(p.amount), 0) : 0;
    const cashPaid = pay ? pay.payments.filter((p) => p.method === 'cash').reduce((s, p) => s + num(p.amount), 0) : 0;
    const change = pay && cashPaid > 0 ? Math.max(0, num(pay.tendered) - cashPaid) : 0;

    const setPayment = (i: number, p: Partial<Payment>) =>
        pay && setPay({ ...pay, error: '', payments: pay.payments.map((x, idx) => (idx === i ? { ...x, ...p } : x)) });

    return (
        <div className="flex h-screen flex-col bg-gray-100">
            <Head title="Kasir" />

            <header className="flex flex-wrap items-center gap-3 bg-indigo-700 px-4 py-2 text-sm text-white">
                <span className="font-semibold">Kasir · {company}</span>
                <select
                    className="rounded border-0 py-1 text-sm text-gray-800"
                    value={departmentId}
                    onChange={(e) => {
                        setDepartmentId(e.target.value);
                        localStorage.setItem('pos.department', e.target.value);
                    }}
                >
                    {departments.map((d) => (
                        <option key={d.id} value={d.id}>{d.code} - {d.name}</option>
                    ))}
                </select>
                <select className="max-w-xs rounded border-0 py-1 text-sm text-gray-800" value={customerId} onChange={(e) => changeCustomer(e.target.value)}>
                    {customers.map((c) => (
                        <option key={c.id} value={c.id}>{c.code} - {c.name}</option>
                    ))}
                </select>
                <div className="ml-auto flex items-center gap-2">
                    <button onClick={openDrawer} className="rounded bg-white/20 px-3 py-1" title="Kirim pulsa buka laci ke printer">Buka laci</button>
                    <button onClick={() => window.open(route('sales.pos.display'), 'pos-display', 'width=900,height=600')} className="rounded bg-white/20 px-3 py-1">Layar pelanggan</button>
                    <label className="flex items-center gap-1 text-xs" title="Cetak ESC/POS otomatis setelah bayar (printer harus tersambung)">
                        <input type="checkbox" defaultChecked={localStorage.getItem('printer.auto') === '1'} onChange={(e) => localStorage.setItem('printer.auto', e.target.checked ? '1' : '0')} />
                        Cetak otomatis
                    </label>
                    <button onClick={hold} className="rounded bg-white/20 px-3 py-1">Tunda (F5)</button>
                    <button onClick={openHeld} className="rounded bg-white/20 px-3 py-1">Tertunda ({heldTotal})</button>
                    <Link href={route('sales.pos.history')} className="rounded bg-white/20 px-3 py-1">Riwayat</Link>
                    <Link href={route('dashboard')} className="rounded bg-white/20 px-3 py-1">Keluar</Link>
                </div>
            </header>

            <div className="grid min-h-0 flex-1 grid-cols-1 gap-3 p-3 lg:grid-cols-[1fr_20rem]">
                <section className="flex min-h-0 flex-col rounded bg-white shadow-sm">
                    <div className="relative border-b p-3">
                        <input
                            ref={scanRef}
                            value={scan}
                            onChange={(e) => setScan(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), onScan())}
                            placeholder="Scan barcode / ketik kode atau nama item, lalu Enter"
                            className="w-full rounded border-gray-300 text-lg"
                            autoFocus
                        />
                        {results.length > 0 && (
                            <ul className="absolute left-3 right-3 z-10 mt-1 max-h-64 overflow-y-auto rounded border bg-white text-sm shadow">
                                {results.map((r) => (
                                    <li key={r.id}>
                                        <button className="w-full px-3 py-2 text-left hover:bg-gray-100" onClick={() => addFound(r)}>
                                            {r.code} - {r.name}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {error && <p className="mt-2 text-sm text-red-600">{error}</p>}
                    </div>

                    <div className="min-h-0 flex-1 overflow-y-auto">
                        <table className="min-w-full text-sm">
                            <thead className="sticky top-0 bg-gray-50 text-left text-gray-600">
                                <tr>
                                    <th className="px-3 py-2">Item</th>
                                    <th className="px-3 py-2">Satuan</th>
                                    <th className="px-3 py-2">Jumlah</th>
                                    <th className="px-3 py-2 text-right">Harga</th>
                                    <th className="px-3 py-2 text-right">Jumlah (perkiraan)</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {lines.map((l) => (
                                    <Fragment key={l.uid}><tr className="border-t">
                                        <td className="px-3 py-2">
                                            {l.label}
                                            {l.stock !== null && <span className="ml-2 text-xs text-gray-500">stok {l.stock}</span>}
                                        </td>
                                        <td className="px-3 py-2">
                                            <select className="rounded border-gray-300 text-sm" value={l.unit_id}
                                                onChange={(e) => {
                                                    patchLine(l.uid, { unit_id: e.target.value });
                                                    requote({ ...l, unit_id: e.target.value });
                                                }}>
                                                {l.units.map((u) => (
                                                    <option key={u.unit_id} value={u.unit_id}>{u.name}</option>
                                                ))}
                                            </select>
                                        </td>
                                        <td className="px-3 py-2">
                                            <input type="number" step="any" min="0" className="w-24 rounded border-gray-300 text-sm" value={l.qty}
                                                onChange={(e) => patchLine(l.uid, { qty: e.target.value })}
                                                onBlur={() => requote(l)} />
                                        </td>
                                        <td className="px-3 py-2 text-right">{money(l.price)}</td>
                                        <td className="px-3 py-2 text-right">{money(lineTotal(l))}</td>
                                        <td className="px-3 py-2 text-right">
                                            <button className="text-red-600" onClick={() => setLines((prev) => prev.filter((x) => x.uid !== l.uid))}>Hapus</button>
                                        </td>
                                    </tr>
                                    {l.track_serial && <SerialRow colSpan={6} itemId={l.item_id} mode="stock" departmentId={departmentId} value={l.serials ?? []} onChange={(v) => patchLine(l.uid, { serials: v })} />}
                                    </Fragment>
                                ))}
                                {lines.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-3 py-10 text-center text-gray-400">Keranjang kosong.</td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>

                <aside className="flex flex-col justify-between rounded bg-white p-4 shadow-sm">
                    <div>
                        <div className="text-sm text-gray-500">Total (perkiraan)</div>
                        <div className="text-4xl font-bold">{money(estimate)}</div>
                        <div className="mt-1 text-xs text-gray-500">{lines.length} baris</div>
                    </div>
                    <button
                        onClick={openPay}
                        disabled={lines.length === 0 || busy}
                        className="mt-6 rounded bg-green-600 py-4 text-xl font-semibold text-white disabled:opacity-50"
                    >
                        Bayar (F8)
                    </button>
                </aside>
            </div>

            {pay && (
                <div className="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-lg space-y-3 rounded bg-white p-5 shadow">
                        <div className="flex items-baseline justify-between">
                            <h3 className="font-semibold">Pembayaran</h3>
                            <div className="text-2xl font-bold">{money(pay.total)}</div>
                        </div>

                        {pay.error && <p className="rounded bg-red-50 p-2 text-sm text-red-700">{pay.error}</p>}

                        {pay.payments.map((p, i) => (
                            <div key={i} className="flex flex-wrap items-center gap-2">
                                <select className="rounded border-gray-300 text-sm" value={p.method} onChange={(e) => setPayment(i, { method: e.target.value })}>
                                    {methods.map((m) => (
                                        <option key={m.value} value={m.value}>{m.label}</option>
                                    ))}
                                </select>
                                {(p.method === 'debit' || p.method === 'credit_card') && (
                                    <select className="rounded border-gray-300 text-sm" value={p.bank_id} onChange={(e) => setPayment(i, { bank_id: e.target.value })}>
                                        <option value="">Bank...</option>
                                        {banks.map((b) => (
                                            <option key={b.id} value={b.id}>{b.name}</option>
                                        ))}
                                    </select>
                                )}
                                <input type="number" step="any" className="w-36 rounded border-gray-300 text-sm" value={p.amount}
                                    onChange={(e) => setPayment(i, { amount: e.target.value })} />
                                <button className="rounded bg-gray-100 px-2 py-1 text-xs"
                                    onClick={() => setPayment(i, { amount: String(Math.max(0, num(pay.total) - (paid - num(p.amount)))) })}>Isi sisa</button>
                                {pay.payments.length > 1 && (
                                    <button className="text-xs text-red-600" onClick={() => setPay({ ...pay, payments: pay.payments.filter((_, x) => x !== i) })}>Hapus</button>
                                )}
                            </div>
                        ))}
                        <button className="rounded bg-gray-100 px-2 py-1 text-xs"
                            onClick={() => setPay({ ...pay, payments: [...pay.payments, { method: 'debit', bank_id: '', amount: '' }] })}>+ Metode</button>

                        {cashPaid > 0 && (
                            <label className="block text-sm font-medium text-gray-700">
                                Uang diterima (tunai)
                                <input type="number" step="any" className="mt-1 w-full rounded border-gray-300 text-lg" value={pay.tendered}
                                    onChange={(e) => setPay({ ...pay, tendered: e.target.value })} />
                            </label>
                        )}

                        <div className="flex justify-between text-sm">
                            <span className={Math.round(paid) === Math.round(num(pay.total)) ? 'text-green-700' : 'text-red-600'}>
                                Dibayar {money(paid)} / {money(pay.total)}
                            </span>
                            {cashPaid > 0 && <span className="text-lg font-bold">Kembali {money(change)}</span>}
                        </div>

                        <div className="flex justify-end gap-2 pt-2">
                            <button onClick={() => setPay(null)} className="rounded px-3 py-2 text-sm text-gray-600">Batal (Esc)</button>
                            <button onClick={checkout} disabled={busy || Math.round(paid) !== Math.round(num(pay.total)) || (cashPaid > 0 && num(pay.tendered) < cashPaid)}
                                className="rounded bg-green-600 px-5 py-2 text-sm font-semibold text-white disabled:opacity-50">
                                Selesai
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {held && (
                <div className="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-lg space-y-3 rounded bg-white p-5 shadow">
                        <h3 className="font-semibold">Keranjang tertunda</h3>
                        {held.length === 0 && <p className="text-sm text-gray-500">Tidak ada keranjang tertunda.</p>}
                        {held.map((h) => (
                            <div key={h.id} className="flex items-center justify-between rounded border p-2 text-sm">
                                <div>
                                    <div className="font-medium">{h.note || '(tanpa keterangan)'}</div>
                                    <div className="text-xs text-gray-500">{h.created} · {h.cashier ?? '-'} · {h.lines} baris</div>
                                </div>
                                <div className="space-x-2">
                                    <button className="rounded bg-indigo-600 px-3 py-1 text-white" onClick={() => resume(h.id)}>Lanjutkan</button>
                                    <button className="text-red-600" onClick={() => discard(h.id)}>Hapus</button>
                                </div>
                            </div>
                        ))}
                        <div className="flex justify-end">
                            <button onClick={() => setHeld(null)} className="rounded px-3 py-2 text-sm text-gray-600">Tutup (Esc)</button>
                        </div>
                    </div>
                </div>
            )}

            {receipt && (
                <Receipt
                    data={receipt.data}
                    width={width}
                    onWidth={(w) => {
                        setWidth(w);
                        localStorage.setItem('pos.width', String(w));
                    }}
                    tendered={receipt.tendered}
                    change={receipt.change}
                    onClose={() => setReceipt(null)}
                />
            )}
        </div>
    );
}