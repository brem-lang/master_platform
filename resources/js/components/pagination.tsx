import { Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

/** Keep in step with ListFilters::PER_PAGE. */
const perPageChoices = [10, 25, 50, 100];

function changePerPage(value: string) {
    const url = new URL(window.location.href);
    url.searchParams.delete('page');
    url.searchParams.set('per_page', value);
    router.visit(url, { preserveState: true, preserveScroll: true });
}

export function Pagination({ page }: { page: Paginated<unknown> }) {
    if (page.total === 0) {
        return null;
    }

    return (
        <nav
            aria-label="Pagination"
            className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground"
        >
            <div className="flex flex-wrap items-center gap-4">
                <span>
                    {page.from}–{page.to} of {page.total}
                </span>
                <label className="flex items-center gap-2">
                    Rows per page
                    <select
                        value={page.per_page}
                        onChange={(event) => changePerPage(event.target.value)}
                        className="h-8 rounded-md border border-input bg-background px-2 text-foreground"
                    >
                        {perPageChoices.map((choice) => (
                            <option key={choice} value={choice}>
                                {choice}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <div className="flex gap-2">
                <PageLink href={page.prev_page_url} label="Previous" />
                <PageLink href={page.next_page_url} label="Next" />
            </div>
        </nav>
    );
}

function PageLink({ href, label }: { href: string | null; label: string }) {
    if (href === null) {
        return (
            <Button variant="outline" size="sm" disabled>
                {label}
            </Button>
        );
    }

    return (
        <Button variant="outline" size="sm" asChild>
            <Link href={href}>{label}</Link>
        </Button>
    );
}
