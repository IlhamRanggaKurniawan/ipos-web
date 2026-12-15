import MasterTabs, { Tab } from '@/Components/MasterTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent, ReactNode, useEffect, useState } from 'react';

type Opt = { id: number; name: string };
type UnitRow = { unit_id: string; conversion: string; barcode: string; cost_price: string; sell_price: string };
type TierRow = { unit_id: string; up_to_qty: string; price: string };
type LevelRow = { unit_id: string; level: string; price: string };
type CompRow = {
    component_item_id: string;
    label: string;
    unit_id: string;
    qty: string;
    units: { unit_id: number; name: string }[];
};
type ItemData = {
    id?: number;
    has_image?: boolean;
    code: string;
    name: string;
    type: string;
    category_id: string;
    brand_id: string;
    base_unit_id: string;
    cost_price: string;
    sell_status: string;
    price_mode: string;
    disc1: string;
    disc2: string;
    disc3: string;
    min_stock: string;
    track_serial: boolean;
    units: UnitRow[];
    tiers: TierRow[];
    level_prices: LevelRow[];
    components: CompRow[];
};
type LookupItem = { id: number; code: string; name: string; base_unit_id: number; units: { unit_id: number; name: string }[] };
type Props = { item: ItemData | null; lookups: { categories: Opt[]; brands: Opt[]; units: Opt[] }; entities: Tab[] };

const inp = 'mt-1 w-full rounded border-gray-300 text-sm';
const small = 'rounded bg-gray-100 px-2 py-1 text-xs text-gray-700';
const TYPES = [['goods', 'Barang'], ['service', 'Jasa'], ['non_inventory', 'Non-inventory'], ['assembly', 'Rakitan']];
const MODES = [
    ['single', 'Satu harga (satuan dasar)'],
    ['unit', 'Harga per satuan'],
    ['qty_tier', 'Bertingkat per jumlah'],
    ['level', 'Per level pelanggan'],
];

function L({ label, children }: { label: string; children: ReactNode }) {
    return (
        <label className="block text-sm font-medium text-gray-700">
            {label}
            {children}
        </label>
    );
}

function patch<T>(list: T[], i: number, p: Partial<T>): T[] {
    return list.map((r, idx) => (idx === i ? { ...r, ...p } : r));
}

export default function Form({ item, lookups, entities }: Props) {
    const firstUnit = String(lookups.units[0]?.id ?? '');
    const form = useForm<ItemData>(
        item ?? {
            code: '',
            name: '',
            type: 'goods',
            category_id: '',
            brand_id: '',
            base_unit_id: firstUnit,
            cost_price: '0',
            sell_status: 'active',
            price_mode: 'single',
            disc1: '0',
            disc2: '0',
            disc3: '0',
            min_stock: '0',
            track_serial: false,
            units: [{ unit_id: firstUnit, conversion: '1', barcode: '', cost_price: '', sell_price: '' }],
            tiers: [],
            level_prices: [],
            components: [],
        },
    );
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const set = <K extends keyof ItemData>(k: K, v: ItemData[K]) => form.setData(k, v as never);
    const unitName = (id: string) => lookups.units.find((u) => String(u.id) === id)?.name ?? '(pilih satuan)';

    // ---- satuan ----
    const changeUnit = (i: number, id: string) =>
        form.setData((d) => {
            const from = d.units[i].unit_id;
            return {
                ...d,
                base_unit_id: i === 0 ? id : d.base_unit_id,
                units: patch(d.units, i, { unit_id: id, ...(i === 0 ? { conversion: '1' } : {}) }),
                tiers: d.tiers.map((t) => (t.unit_id === from ? { ...t, unit_id: id } : t)),
                level_prices: d.level_prices.map((l) => (l.unit_id === from ? { ...l, unit_id: id } : l)),
            };
        });

    const addUnit = () =>
        set('units', [...data.units, { unit_id: '', conversion: '1', barcode: '', cost_price: '', sell_price: '' }]);

    const removeUnit = (i: number) =>
        form.setData((d) => {
            const gone = d.units[i].unit_id;
            return {
                ...d,
                units: d.units.filter((_, x) => x !== i),
                tiers: d.tiers.filter((t) => t.unit_id !== gone),
                level_prices: d.level_prices.filter((l) => l.unit_id !== gone),
            };
        });

    // ---- komponen rakitan ----
    const [q, setQ] = useState('');
    const [results, setResults] = useState<LookupItem[]>([]);

    useEffect(() => {
        if (data.type !== 'assembly' || q.trim().length < 2) {
            setResults([]);
            return;
        }
        const t = setTimeout(() => {
            axios.get(route('master.items.lookup'), { params: { q, type: 'goods' } }).then((r) => setResults(r.data));
        }, 300);
        return () => clearTimeout(t);
    }, [q, data.type]);

    const addComponent = (it: LookupItem) => {
        if (it.id === item?.id || data.components.some((c) => c.component_item_id === String(it.id))) return;
        set('components', [
            ...data.components,
            { component_item_id: String(it.id), label: `${it.code} - ${it.name}`, unit_id: String(it.base_unit_id), qty: '1', units: it.units },
        ]);
        setQ('');
        setResults([]);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            tiers: d.price_mode === 'qty_tier' ? d.tiers : [],
            level_prices: d.price_mode === 'level' ? d.level_prices : [],
            components: d.type === 'assembly' ? d.components : [],
        }));
        if (item?.id) form.put(route('master.items.update', item.id));
        else form.post(route('master.items.store'));
    };

    const priced = data.price_mode === 'single' || data.price_mode === 'unit';

    return (
        <AuthenticatedLayout header={<h2 className="text-xl font-semibold text-gray-800">Master Data</h2>}>
            <Head title={item ? 'Ubah item' : 'Tambah item'} />
            <form onSubmit={submit} className="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
                <MasterTabs entities={entities} active="items" />

                {item?.id && (
                    <section className="flex items-center gap-4 rounded bg-white p-4 shadow-sm">
                        {item.has_image ? <img src={route('master.items.image', item.id)} alt="" className="h-24 w-24 rounded border object-cover" /> : <div className="flex h-24 w-24 items-center justify-center rounded border text-xs text-gray-400">Tanpa gambar</div>}
                        <div className="space-y-2 text-sm">
                            <label className="block">Gambar item (JPG/PNG/WebP, maks. 2 MB)
                                <input type="file" accept="image/jpeg,image/png,image/webp" className="mt-1 block text-sm"
                                    onChange={(e) => { const f = e.target.files?.[0]; if (f) router.post(route('master.items.image.store', item.id), { image: f }, { forceFormData: true, preserveScroll: true }); }} />
                            </label>
                            {item.has_image && <button type="button" className="text-red-600" onClick={() => router.delete(route('master.items.image.destroy', item.id!), { preserveScroll: true })}>Hapus gambar</button>}
                        </div>
                    </section>
                )}

                {Object.keys(errors).length > 0 && (
                    <ul className="list-disc rounded bg-red-50 p-3 pl-6 text-sm text-red-700">
                        {Object.entries(errors).map(([k, v]) => (
                            <li key={k}>{v}</li>
                        ))}
                    </ul>
                )}

                <section className="grid grid-cols-1 gap-3 rounded bg-white p-4 shadow-sm md:grid-cols-3">
                    <L label="Kode *">
                        <input className={inp} value={data.code} onChange={(e) => set('code', e.target.value)} />
                    </L>
                    <div className="md:col-span-2">
                        <L label="Nama *">
                            <input className={inp} value={data.name} onChange={(e) => set('name', e.target.value)} />
                        </L>
                    </div>
                    <L label="Tipe *">
                        <select className={inp} value={data.type} onChange={(e) => set('type', e.target.value)}>
                            {TYPES.map(([v, t]) => (
                                <option key={v} value={v}>{t}</option>
                            ))}
                        </select>
                    </L>
                    <L label="Jenis">
                        <select className={inp} value={data.category_id} onChange={(e) => set('category_id', e.target.value)}>
                            <option value="">-</option>
                            {lookups.categories.map((c) => (
                                <option key={c.id} value={c.id}>{c.name}</option>
                            ))}
                        </select>
                    </L>
                    <L label="Merek">
                        <select className={inp} value={data.brand_id} onChange={(e) => set('brand_id', e.target.value)}>
                            <option value="">-</option>
                            {lookups.brands.map((b) => (
                                <option key={b.id} value={b.id}>{b.name}</option>
                            ))}
                        </select>
                    </L>
                    <L label="Status jual">
                        <select className={inp} value={data.sell_status} onChange={(e) => set('sell_status', e.target.value)}>
                            <option value="active">Dijual</option>
                            <option value="inactive">Tidak dijual</option>
                        </select>
                    </L>
                    <L label="Harga beli / pokok (satuan dasar)">
                        <input type="number" step="any" className={inp} value={data.cost_price} onChange={(e) => set('cost_price', e.target.value)} />
                    </L>
                    {data.type === 'goods' && (
                        <label className="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" checked={data.track_serial} onChange={(e) => set('track_serial', e.target.checked)} />
                            Lacak nomor serial (tiap unit wajib diinput saat beli/jual)
                        </label>
                    )}
                    {data.type === 'goods' && (
                        <L label="Stok minimum (satuan dasar)">
                            <input type="number" step="any" className={inp} value={data.min_stock} onChange={(e) => set('min_stock', e.target.value)} />
                        </L>
                    )}
                    <div className="grid grid-cols-3 gap-2 md:col-span-3">
                        {(['disc1', 'disc2', 'disc3'] as const).map((k, i) => (
                            <L key={k} label={`Diskon ${i + 1} (%)`}>
                                <input type="number" step="any" className={inp} value={data[k]} onChange={(e) => set(k, e.target.value)} />
                            </L>
                        ))}
                    </div>
                </section>

                <section className="rounded bg-white p-4 shadow-sm">
                    <div className="mb-2 flex items-center justify-between">
                        <h3 className="font-semibold">Satuan dan harga jual</h3>
                        <select className="rounded border-gray-300 text-sm" value={data.price_mode} onChange={(e) => set('price_mode', e.target.value)}>
                            {MODES.map(([v, t]) => (
                                <option key={v} value={v}>{t}</option>
                            ))}
                        </select>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-gray-600">
                                <tr>
                                    <th className="pr-2">Satuan</th>
                                    <th className="pr-2">Isi (satuan dasar)</th>
                                    <th className="pr-2">Barcode</th>
                                    <th className="pr-2">Harga beli</th>
                                    {priced && <th className="pr-2">Harga jual</th>}
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {data.units.map((u, i) => (
                                    <tr key={i}>
                                        <td className="pr-2">
                                            <select className={inp} value={u.unit_id} onChange={(e) => changeUnit(i, e.target.value)}>
                                                <option value="">Pilih...</option>
                                                {lookups.units.map((x) => (
                                                    <option key={x.id} value={x.id}>{x.name}</option>
                                                ))}
                                            </select>
                                        </td>
                                        <td className="pr-2">
                                            {i === 0 ? (
                                                <span className="text-gray-500">1 (satuan dasar)</span>
                                            ) : (
                                                <input type="number" step="any" className={inp} value={u.conversion}
                                                    onChange={(e) => set('units', patch(data.units, i, { conversion: e.target.value }))} />
                                            )}
                                        </td>
                                        <td className="pr-2">
                                            <input className={inp} value={u.barcode}
                                                onChange={(e) => set('units', patch(data.units, i, { barcode: e.target.value }))} />
                                        </td>
                                        <td className="pr-2">
                                            <input type="number" step="any" className={inp} value={u.cost_price}
                                                onChange={(e) => set('units', patch(data.units, i, { cost_price: e.target.value }))} />
                                        </td>
                                        {priced && (
                                            <td className="pr-2">
                                                {data.price_mode === 'single' && i > 0 ? (
                                                    <span className="text-gray-500">harga dasar x isi</span>
                                                ) : (
                                                    <input type="number" step="any" className={inp} value={u.sell_price}
                                                        onChange={(e) => set('units', patch(data.units, i, { sell_price: e.target.value }))} />
                                                )}
                                            </td>
                                        )}
                                        <td>
                                            {i > 0 && (
                                                <button type="button" className={small} onClick={() => removeUnit(i)}>Hapus</button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <button type="button" className={`${small} mt-2`} onClick={addUnit}>+ Satuan</button>
                </section>

                {data.price_mode === 'qty_tier' && (
                    <section className="rounded bg-white p-4 shadow-sm">
                        <h3 className="mb-2 font-semibold">Harga bertingkat per jumlah</h3>
                        <p className="mb-2 text-xs text-gray-500">
                            Kosongkan "sampai jumlah" pada satu tangga terakhir untuk "ke atas". Jumlah penentu = jumlah pada baris transaksi.
                        </p>
                        {data.units.filter((u) => u.unit_id).map((u) => (
                            <div key={u.unit_id} className="mb-3">
                                <div className="text-sm font-medium">{unitName(u.unit_id)}</div>
                                {data.tiers.map((t, gi) =>
                                    t.unit_id !== u.unit_id ? null : (
                                        <div key={gi} className="mt-1 flex gap-2">
                                            <input type="number" step="any" placeholder="Sampai jumlah (kosong = ke atas)" className={inp} value={t.up_to_qty}
                                                onChange={(e) => set('tiers', patch(data.tiers, gi, { up_to_qty: e.target.value }))} />
                                            <input type="number" step="any" placeholder="Harga" className={inp} value={t.price}
                                                onChange={(e) => set('tiers', patch(data.tiers, gi, { price: e.target.value }))} />
                                            <button type="button" className={small}
                                                onClick={() => set('tiers', data.tiers.filter((_, x) => x !== gi))}>Hapus</button>
                                        </div>
                                    ),
                                )}
                                <button type="button" className={`${small} mt-1`}
                                    onClick={() => set('tiers', [...data.tiers, { unit_id: u.unit_id, up_to_qty: '', price: '' }])}>
                                    + Tangga
                                </button>
                            </div>
                        ))}
                    </section>
                )}

                {data.price_mode === 'level' && (
                    <section className="rounded bg-white p-4 shadow-sm">
                        <h3 className="mb-2 font-semibold">Harga per level pelanggan</h3>
                        <p className="mb-2 text-xs text-gray-500">Level 1 wajib ada; dipakai bila level pelanggan tidak punya harga.</p>
                        {data.units.filter((u) => u.unit_id).map((u) => (
                            <div key={u.unit_id} className="mb-3">
                                <div className="text-sm font-medium">{unitName(u.unit_id)}</div>
                                {data.level_prices.map((l, gi) =>
                                    l.unit_id !== u.unit_id ? null : (
                                        <div key={gi} className="mt-1 flex gap-2">
                                            <input type="number" placeholder="Level" className={inp} value={l.level}
                                                onChange={(e) => set('level_prices', patch(data.level_prices, gi, { level: e.target.value }))} />
                                            <input type="number" step="any" placeholder="Harga" className={inp} value={l.price}
                                                onChange={(e) => set('level_prices', patch(data.level_prices, gi, { price: e.target.value }))} />
                                            <button type="button" className={small}
                                                onClick={() => set('level_prices', data.level_prices.filter((_, x) => x !== gi))}>Hapus</button>
                                        </div>
                                    ),
                                )}
                                <button type="button" className={`${small} mt-1`}
                                    onClick={() => set('level_prices', [...data.level_prices, { unit_id: u.unit_id, level: '', price: '' }])}>
                                    + Level
                                </button>
                            </div>
                        ))}
                    </section>
                )}

                {data.type === 'assembly' && (
                    <section className="rounded bg-white p-4 shadow-sm">
                        <h3 className="mb-2 font-semibold">Komponen rakitan</h3>
                        <p className="mb-2 text-xs text-gray-500">Saat rakitan dijual, komponen keluar dari stok. Komponen harus bertipe Barang.</p>
                        {data.components.map((c, i) => (
                            <div key={c.component_item_id} className="mt-1 flex items-center gap-2">
                                <span className="w-64 truncate text-sm">{c.label}</span>
                                <input type="number" step="any" className="w-24 rounded border-gray-300 text-sm" value={c.qty}
                                    onChange={(e) => set('components', patch(data.components, i, { qty: e.target.value }))} />
                                <select className="rounded border-gray-300 text-sm" value={c.unit_id}
                                    onChange={(e) => set('components', patch(data.components, i, { unit_id: e.target.value }))}>
                                    {c.units.map((u) => (
                                        <option key={u.unit_id} value={u.unit_id}>{u.name}</option>
                                    ))}
                                </select>
                                <button type="button" className={small}
                                    onClick={() => set('components', data.components.filter((_, x) => x !== i))}>Hapus</button>
                            </div>
                        ))}
                        <div className="relative mt-3">
                            <input className={inp} placeholder="Cari komponen (kode, nama, barcode)..." value={q} onChange={(e) => setQ(e.target.value)} />
                            {results.length > 0 && (
                                <ul className="absolute z-10 mt-1 max-h-56 w-full overflow-y-auto rounded border bg-white text-sm shadow">
                                    {results.map((r) => (
                                        <li key={r.id}>
                                            <button type="button" className="w-full px-3 py-1 text-left hover:bg-gray-100" onClick={() => addComponent(r)}>
                                                {r.code} - {r.name}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>
                )}

                <div className="flex justify-end gap-2">
                    <Link href={route('master.items.index')} className="rounded px-3 py-1 text-sm text-gray-600">Batal</Link>
                    <button disabled={form.processing} className="rounded bg-indigo-600 px-4 py-1 text-sm text-white">Simpan</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}