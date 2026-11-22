import { router } from '@inertiajs/react';

export default function Pagination({ meta, params = {} }) {
    const pager = meta?.meta ?? meta;

    if (!pager || pager.last_page <= 1) {
        return null;
    }

    const go = (page) => {
        router.get(
            pager.path,
            { ...params, page: page === 1 ? undefined : page },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const pageButton = (number) => (
        <button
            key={number}
            type="button"
            onClick={() => go(number)}
            aria-current={number === pager.current_page ? 'page' : undefined}
            className={`grid size-10 place-items-center rounded-lg border text-sm font-semibold transition cursor-pointer ${
                number === pager.current_page
                    ? 'border-brand-600 bg-brand-600 text-white'
                    : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50'
            }`}
        >
            {number}
        </button>
    );

    const start = Math.max(1, pager.current_page - 2);
    const end = Math.min(pager.last_page, pager.current_page + 2);
    const numbers = [];
    for (let i = start; i <= end; i++) {
        numbers.push(pageButton(i));
    }

    return (
        <nav className="mt-10 flex flex-wrap items-center justify-center gap-1.5" aria-label="Navigasi halaman">
            {pager.current_page > 1 && (
                <button
                    type="button"
                    onClick={() => go(pager.current_page - 1)}
                    className="grid size-10 place-items-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 cursor-pointer"
                    aria-label="Halaman sebelumnya"
                >
                    &larr;
                </button>
            )}

            {start > 1 && (
                <>
                    {pageButton(1)}
                    {start > 2 && <span className="px-1 text-slate-400">&hellip;</span>}
                </>
            )}

            {numbers}

            {end < pager.last_page && (
                <>
                    {end < pager.last_page - 1 && <span className="px-1 text-slate-400">&hellip;</span>}
                    {pageButton(pager.last_page)}
                </>
            )}

            {pager.current_page < pager.last_page && (
                <button
                    type="button"
                    onClick={() => go(pager.current_page + 1)}
                    className="grid size-10 place-items-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 cursor-pointer"
                    aria-label="Halaman berikutnya"
                >
                    &rarr;
                </button>
            )}
        </nav>
    );
}
