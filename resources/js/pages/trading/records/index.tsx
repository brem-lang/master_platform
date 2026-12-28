import { Head, Link } from '@inertiajs/react';
import { DataTable } from '@/components/data-table';
import type { Column } from '@/components/data-table';
import Heading from '@/components/heading';
import { hasFilters, ListFilters } from '@/components/list-filters';
import { Pagination } from '@/components/pagination';
import {
    clientName,
    formatField,
    isNumeric,
    sections,
} from '@/lib/trading-sections';
import { show as showClient } from '@/routes/trading/clients';
import { index, show } from '@/routes/trading/records';
import type {
    ListFilterValues,
    Paginated,
    TradingRecord,
    TradingSection,
} from '@/types';

type Props = {
    section: TradingSection;
    records: Paginated<TradingRecord>;
    filters: ListFilterValues;
    options: Record<string, string[]>;
};

export default function TradingRecords({
    section,
    records,
    filters,
    options,
}: Props) {
    const { title, fields } = sections[section];
    const columns: Column<TradingRecord>[] = [
        {
            header: 'Details',
            cell: (record) => (
                <Link
                    href={show({ section, id: record.id })}
                    className="font-medium underline underline-offset-4"
                >
                    View
                </Link>
            ),
        },
        {
            header: 'Client',
            cell: (record) => (
                <Link
                    href={showClient(record.user_id)}
                    className="underline-offset-4 hover:underline"
                >
                    {clientName(record)}
                </Link>
            ),
        },
        {
            header: 'Platform',
            cell: (record) => record.client?.platform.name ?? '—',
        },
        ...fields
            .filter((field) => field.list)
            .map((field) => ({
                header: field.label,
                cell: (record: TradingRecord) => formatField(record, field),
                numeric: isNumeric(field),
            })),
    ];

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-4 p-4">
                <Heading
                    title={title}
                    description="Synced about every 30 minutes, and for demo clients once a day"
                />

                <ListFilters
                    key={section}
                    form={index.form(section)}
                    clearHref={index(section, {
                        query: { per_page: records.per_page },
                    })}
                    filters={filters}
                    options={options}
                    dateLabel={section === 'positions' ? 'Opened' : 'Created'}
                    perPage={records.per_page}
                />

                <DataTable
                    columns={columns}
                    rows={records.data}
                    rowKey={(record) => record.id}
                    empty={
                        hasFilters(filters)
                            ? `No ${title.toLowerCase()} match your filters.`
                            : `No ${title.toLowerCase()} have been synced yet.`
                    }
                />

                <Pagination page={records} />
            </div>
        </>
    );
}

TradingRecords.layout = ({ section }: Props) => ({
    breadcrumbs: [{ title: sections[section].title, href: index(section) }],
});
