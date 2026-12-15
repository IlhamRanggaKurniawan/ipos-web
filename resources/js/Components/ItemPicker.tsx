import axios from 'axios';
import { useEffect, useState } from 'react';

export type LookupItem = {
    id: number;
    code: string;
    name: string;
    has_image?: boolean;
    track_serial?: boolean;
    base_unit_id: number;
    units: { unit_id: number; name: string }[];
};

type Props = { onPick: (item: LookupItem) => void; type?: string; placeholder?: string };

export default function ItemPicker({ onPick, type = 'goods', placeholder = 'Cari kode, nama, atau barcode...' }: Props) {
    const [q, setQ] = useState('');
    const [results, setResults] = useState<LookupItem[]>([]);

    useEffect(() => {
        if (q.trim().length < 2) {
            setResults([]);
            return;
        }
        const t = setTimeout(() => {
            axios.get(route('master.items.lookup'), { params: { q, type } }).then((r) => setResults(r.data));
        }, 300);
        return () => clearTimeout(t);
    }, [q, type]);

    return (
        <div className="relative">
            <input
                className="w-full rounded border-gray-300 text-sm"
                placeholder={placeholder}
                value={q}
                onChange={(e) => setQ(e.target.value)}
            />
            {results.length > 0 && (
                <ul className="absolute z-10 mt-1 max-h-56 w-full overflow-y-auto rounded border bg-white text-sm shadow">
                    {results.map((r) => (
                        <li key={r.id}>
                            <button
                                type="button"
                                className="w-full px-3 py-1 text-left hover:bg-gray-100"
                                onClick={() => {
                                    onPick(r);
                                    setQ('');
                                    setResults([]);
                                }}
                            >
                                <span className="flex items-center gap-2">
                                    {r.has_image && <img src={route('master.items.image', r.id)} alt="" className="h-6 w-6 rounded object-cover" />}
                                    {r.code} - {r.name}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}