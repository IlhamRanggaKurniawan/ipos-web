import { ACCENTS, setTheme, THEMES } from '@/lib/theme';
import { useState } from 'react';

/** Tema tampilan: tersimpan per perangkat/browser (bukan per akun). */
export default function ThemeForm({ className = '' }: { className?: string }) {
    const [theme, setT] = useState(localStorage.getItem('ui.theme') ?? 'light');
    const [accent, setA] = useState(localStorage.getItem('ui.accent') ?? 'indigo');

    const change = (t: string, a: string) => {
        setT(t);
        setA(a);
        setTheme(t, a);
    };

    return (
        <section className={className}>
            <header>
                <h2 className="text-lg font-medium text-gray-900">Tema tampilan</h2>
                <p className="mt-1 text-sm text-gray-600">Berlaku untuk browser ini saja.</p>
            </header>
            <div className="mt-4 space-y-3 text-sm">
                <div className="flex gap-2">
                    {THEMES.map((x) => (
                        <button key={x.value} type="button" onClick={() => change(x.value, accent)}
                            className={`rounded px-3 py-1 ${theme === x.value ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700'}`}>{x.label}</button>
                    ))}
                </div>
                <div className="flex flex-wrap gap-2">
                    {ACCENTS.map((x) => (
                        <button key={x.value} type="button" onClick={() => change(theme, x.value)}
                            className={`rounded px-3 py-1 ${accent === x.value ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700'}`}>{x.label}</button>
                    ))}
                </div>
            </div>
        </section>
    );
}
