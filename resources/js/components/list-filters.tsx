import { Form, Link } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatLabel } from '@/lib/format';
import type { ListFilterValues } from '@/types';
import type { RouteFormDefinition } from '@/wayfinder';

/** The text of each dropdown when nothing is chosen, by filter name. */
const anyLabels: Record<string, string> = {
    platform: 'All platforms',
    status: 'All statuses',
    kyc: 'All KYC statuses',
    country: 'All countries',
    type: 'All types',
    currency: 'All currencies',
    side: 'All sides',
    symbol: 'All symbols',
    method: 'All methods',
    priority: 'All priorities',
    category: 'All categories',
};

/** Names and codes are shown as stored; the rest are snake_case labels. */
const verbatim = ['platform', 'country', 'currency', 'symbol'];

export function hasFilters(filters: ListFilterValues): boolean {
    return Object.values(filters).some((value) => value !== '');
}

export function ListFilters({
    form,
    clearHref,
    filters,
    options,
    placeholder = 'Search',
    dateLabel,
    perPage,
    children,
}: {
    form: RouteFormDefinition<'get'>;
    clearHref: ComponentProps<typeof Link>['href'];
    filters: ListFilterValues;
    options: Record<string, string[]>;
    placeholder?: string;
    dateLabel: string;
    /** Carried along, so filtering keeps the table size. */
    perPage: number;
    children?: ReactNode;
}) {
    return (
        <Form
            {...form}
            options={{ preserveState: true, replace: true }}
            className="flex flex-wrap items-center gap-2"
        >
            {({ processing, errors }) => (
                <>
                    <Input
                        type="search"
                        name="search"
                        aria-label="Search"
                        placeholder={placeholder}
                        defaultValue={filters.search}
                        maxLength={100}
                        className="w-64"
                    />
                    {Object.entries(options).map(([name, values]) => (
                        <select
                            key={name}
                            name={name}
                            aria-label={anyLabels[name] ?? name}
                            defaultValue={filters[name]}
                            className="h-9 max-w-48 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option value="">{anyLabels[name] ?? name}</option>
                            {values.map((value) => (
                                <option key={value} value={value}>
                                    {verbatim.includes(name)
                                        ? value
                                        : formatLabel(value)}
                                </option>
                            ))}
                        </select>
                    ))}
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="flex items-center gap-2 text-sm text-muted-foreground">
                            {dateLabel} from
                            <Input
                                type="date"
                                name="from"
                                defaultValue={filters.from}
                                className="w-auto text-foreground"
                            />
                        </label>
                        <label className="flex items-center gap-2 text-sm text-muted-foreground">
                            to
                            <Input
                                type="date"
                                name="to"
                                aria-label={`${dateLabel} to`}
                                defaultValue={filters.to}
                                className="w-auto text-foreground"
                            />
                        </label>
                    </div>
                    <input type="hidden" name="per_page" value={perPage} />
                    <Button disabled={processing}>Apply</Button>
                    {hasFilters(filters) && (
                        <Button variant="ghost" asChild>
                            <Link href={clearHref}>Clear</Link>
                        </Button>
                    )}
                    {children}
                    <InputError
                        message={Object.values(errors)[0]}
                        className="w-full"
                    />
                </>
            )}
        </Form>
    );
}
