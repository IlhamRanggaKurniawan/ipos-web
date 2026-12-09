import { Link } from '@inertiajs/react';

export type Tab = { slug: string; title: string; href: string };

export default function MasterTabs({ entities, active }: { entities: Tab[]; active: string }) {
    return (
        <div className="flex flex-wrap gap-2">
            {entities.map((e) => (
                <Link
                    key={e.slug}
                    href={e.href}
                    className={`rounded px-3 py-1 text-sm ${
                        e.slug === active ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm'
                    }`}
                >
                    {e.title}
                </Link>
            ))}
        </div>
    );
}