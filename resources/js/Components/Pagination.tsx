import { Link } from '@inertiajs/react';

export type PageLink = { url: string | null; label: string; active: boolean };

export default function Pagination({ links }: { links: PageLink[] }) {
    return (
        <div className="flex flex-wrap gap-1">
            {links.map((l, i) =>
                l.url ? (
                    <Link
                        key={i}
                        href={l.url}
                        className={`rounded px-3 py-1 text-sm ${l.active ? 'bg-indigo-600 text-white' : 'bg-white shadow-sm'}`}
                        dangerouslySetInnerHTML={{ __html: l.label }}
                    />
                ) : (
                    <span key={i} className="px-3 py-1 text-sm text-gray-400" dangerouslySetInnerHTML={{ __html: l.label }} />
                ),
            )}
        </div>
    );
}