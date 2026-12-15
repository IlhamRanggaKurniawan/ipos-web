import axios from 'axios';
import { useEffect, useState } from 'react';

type Props = {
    colSpan: number;
    itemId: string;
    value: string[];
    onChange: (v: string[]) => void;
    /** Jumlah serial yang dibutuhkan (satuan dasar); hanya untuk penanda. */
    need?: number;
    /** 'free' = ketik bebas (pembelian); 'stock' = pilih dari stok gudang; 'list' = pilih dari daftar `options` (retur jual). */
    mode: 'free' | 'stock' | 'list';
    departmentId?: string;
    options?: string[];
};

/** Baris isian nomor serial di bawah baris item ber-serial. Satu serial per baris teks. */
export default function SerialRow({ colSpan, itemId, value, onChange, need, mode, departmentId, options = [] }: Props) {
    const [avail, setAvail] = useState<string[]>([]);

    useEffect(() => {
        if (mode !== 'stock' || !departmentId) return;
        axios.get(route('master.items.serials', itemId), { params: { department_id: departmentId } }).then((r) => setAvail(r.data)).catch(() => setAvail([]));
    }, [mode, itemId, departmentId]);

    const list = mode === 'list' ? options : avail;
    const toggle = (s: string) => onChange(value.includes(s) ? value.filter((x) => x !== s) : [...value, s]);
    const ok = need === undefined || value.length === need;

    return (
        <tr>
            <td colSpan={colSpan} className="pb-3 pr-2">
                <div className="rounded border border-dashed bg-gray-50 p-2 text-sm">
                    <div className={`mb-1 text-xs ${ok ? 'text-gray-600' : 'text-red-600'}`}>
                        Nomor serial: {value.length}{need !== undefined ? ` dari ${need}` : ''}
                    </div>
                    {mode === 'free' && (
                        <textarea className="w-full rounded border-gray-300 text-sm" rows={Math.min(6, Math.max(2, value.length + 1))} placeholder="Satu nomor serial per baris"
                            value={value.join('\n')} onChange={(e) => onChange(e.target.value.split('\n'))}
                            onBlur={(e) => onChange(e.target.value.split('\n').map((s) => s.trim()).filter(Boolean))} />
                    )}
                    {mode !== 'free' && (
                        <div className="flex flex-wrap gap-1">
                            {list.length === 0 && <span className="text-xs text-gray-500">Tidak ada serial tersedia.</span>}
                            {list.map((s) => (
                                <button key={s} type="button" onClick={() => toggle(s)}
                                    className={`rounded px-2 py-0.5 text-xs ${value.includes(s) ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm'}`}>{s}</button>
                            ))}
                        </div>
                    )}
                    {mode === 'stock' && (
                        <input className="mt-2 w-full rounded border-gray-300 text-xs" placeholder="Atau ketik/scan serial lalu Enter"
                            onKeyDown={(e) => {
                                if (e.key !== 'Enter') return;
                                e.preventDefault();
                                const v = (e.target as HTMLInputElement).value.trim();
                                if (v && !value.includes(v)) onChange([...value, v]);
                                (e.target as HTMLInputElement).value = '';
                            }} />
                    )}
                </div>
            </td>
        </tr>
    );
}
