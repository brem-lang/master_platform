import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    DeleteClient,
    DeleteClients,
    EditClient,
} from '@/components/client-actions';
import { DataTable } from '@/components/data-table';
import type { Column } from '@/components/data-table';
import Heading from '@/components/heading';
import { hasFilters, ListFilters } from '@/components/list-filters';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { formatDateTime, formatLabel, formatMoney } from '@/lib/format';
import { index, restore, show } from '@/routes/trading/clients';
import type {
    ListFilterValues,
    Paginated,
    TradingClientSummary,
} from '@/types';

const columns: Column<TradingClientSummary>[] = [
    {
        header: 'Name',
        cell: (client) => (
            <Link
                href={show(client.user_id)}
                className="font-medium underline-offset-4 hover:underline"
            >
                {client.full_name ?? client.email ?? client.user_id}
            </Link>
        ),
    },
    { header: 'Platform', cell: (client) => client.platform.name },
    { header: 'Client ID', cell: (client) => client.client_id ?? '—' },
    { header: 'Email', cell: (client) => client.email ?? '—' },
    { header: 'Country', cell: (client) => client.country ?? '—' },
    { header: 'Status', cell: (client) => formatLabel(client.account_status) },
    { header: 'KYC', cell: (client) => formatLabel(client.kyc_status) },
    {
        header: 'Balance',
        // Money columns default to 0 until the client's first sync.
        cell: (client) =>
            formatMoney(client.synced_at === null ? null : client.balance),
        numeric: true,
    },
    {
        header: 'Equity',
        cell: (client) =>
            formatMoney(client.synced_at === null ? null : client.equity),
        numeric: true,
    },
    {
        header: 'Last synced',
        cell: (client) =>
            client.synced_at === null
                ? 'Not yet'
                : formatDateTime(client.synced_at),
    },
];

const deletedColumns: Column<TradingClientSummary>[] = [
    // Deleted clients have no page to link to.
    {
        header: 'Name',
        cell: (client) => client.full_name ?? client.email ?? client.user_id,
    },
    ...columns.slice(1),
    {
        header: 'Actions',
        pinned: true,
        cell: (client) => (
            <Form
                {...restore.form(client.user_id)}
                options={{ preserveScroll: true }}
            >
                {({ processing }) => (
                    <Button size="sm" variant="outline" disabled={processing}>
                        Restore
                    </Button>
                )}
            </Form>
        ),
    },
];

export default function TradingClients({
    clients,
    filters,
    options,
    deleted,
}: {
    deleted: boolean;
    clients: Paginated<TradingClientSummary>;
    filters: ListFilterValues;
    options: Record<string, string[]>;
}) {
    const perPage = clients.per_page;
    const listState = { ...filters, per_page: String(perPage) };
    const [picked, setPicked] = useState<string[]>([]);
    // Only rows on screen count, so nothing out of sight is ever deleted.
    const selected = clients.data
        .map((client) => client.user_id)
        .filter((id) => picked.includes(id));

    const selectColumn: Column<TradingClientSummary> = {
        header: 'Select',
        headerCell: (
            <Checkbox
                aria-label="Select all clients on this page"
                checked={
                    selected.length === clients.data.length ||
                    (selected.length > 0 && 'indeterminate')
                }
                onCheckedChange={(checked) =>
                    setPicked(
                        checked === true
                            ? clients.data.map((client) => client.user_id)
                            : [],
                    )
                }
            />
        ),
        cell: (client) => (
            <Checkbox
                aria-label={`Select ${client.full_name ?? client.email ?? client.user_id}`}
                checked={selected.includes(client.user_id)}
                onCheckedChange={(checked) =>
                    setPicked(
                        checked === true
                            ? [...selected, client.user_id]
                            : selected.filter((id) => id !== client.user_id),
                    )
                }
            />
        ),
    };

    const actionsColumn: Column<TradingClientSummary> = {
        header: 'Actions',
        pinned: true,
        cell: (client) => (
            <div className="flex gap-2">
                <EditClient client={client} />
                <DeleteClient client={client} filters={listState} />
            </div>
        ),
    };

    return (
        <>
            <Head title="Trading clients" />
            <div className="flex flex-col gap-4 p-4">
                <Heading
                    title={
                        deleted ? 'Deleted trading clients' : 'Trading clients'
                    }
                    description={
                        deleted
                            ? 'Hidden in this app and not synced until restored'
                            : 'Synced about every 30 minutes, and demo clients once a day'
                    }
                />

                <ListFilters
                    key={String(deleted)}
                    form={index.form()}
                    clearHref={index({
                        query: {
                            deleted: deleted ? 1 : null,
                            per_page: perPage,
                        },
                    })}
                    filters={filters}
                    options={options}
                    placeholder="Name, email or client ID"
                    dateLabel="Created"
                    perPage={perPage}
                >
                    {deleted && (
                        <input type="hidden" name="deleted" value="1" />
                    )}
                    <Button variant="outline" asChild>
                        <Link
                            href={index({
                                query: {
                                    deleted: deleted ? null : 1,
                                    per_page: perPage,
                                },
                            })}
                        >
                            {deleted ? 'Back to clients' : 'Deleted'}
                        </Link>
                    </Button>
                </ListFilters>

                {!deleted && selected.length > 0 && (
                    <div className="flex items-center gap-3 text-sm">
                        <span>{selected.length} selected</span>
                        <DeleteClients
                            ids={selected}
                            filters={listState}
                            onDeleted={() => setPicked([])}
                        />
                    </div>
                )}

                <DataTable
                    columns={
                        deleted
                            ? deletedColumns
                            : [selectColumn, ...columns, actionsColumn]
                    }
                    rows={clients.data}
                    rowKey={(client) => client.user_id}
                    empty={
                        hasFilters(filters)
                            ? 'No clients match your filters.'
                            : deleted
                              ? 'No deleted clients.'
                              : 'No clients have been synced yet.'
                    }
                />

                <Pagination page={clients} />
            </div>
        </>
    );
}

TradingClients.layout = {
    breadcrumbs: [{ title: 'Trading clients', href: index() }],
};
