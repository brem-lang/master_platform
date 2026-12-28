import { Head, Link, router } from '@inertiajs/react';
import { DataTable } from '@/components/data-table';
import type { Column } from '@/components/data-table';
import Heading from '@/components/heading';
import {
    formatDateTime,
    formatLabel,
    formatMoney,
    formatNumber,
} from '@/lib/format';
import { dashboard } from '@/routes';
import { show } from '@/routes/trading/clients';
import type { TradingCurrencyTotal, TradingOverview } from '@/types';

const totalColumns: Column<TradingCurrencyTotal>[] = [
    { header: 'Currency', cell: (row) => row.currency ?? 'Not set' },
    {
        header: 'Accounts',
        cell: (row) => formatNumber(row.accounts),
        numeric: true,
    },
    {
        header: 'Balance',
        cell: (row) => formatMoney(row.balance),
        numeric: true,
    },
    { header: 'Equity', cell: (row) => formatMoney(row.equity), numeric: true },
];

const transactionColumns: Column<TradingOverview['transactions'][number]>[] = [
    {
        header: 'Client',
        cell: (row) => (
            <Link
                href={show(row.user_id)}
                className="font-medium underline-offset-4 hover:underline"
            >
                {row.client?.full_name ?? row.client?.email ?? row.user_id}
            </Link>
        ),
    },
    { header: 'Platform', cell: (row) => row.client?.platform.name ?? '—' },
    { header: 'Type', cell: (row) => formatLabel(row.type) },
    { header: 'Amount', cell: (row) => formatMoney(row.amount), numeric: true },
    { header: 'Currency', cell: (row) => row.currency ?? '—' },
    { header: 'Status', cell: (row) => formatLabel(row.status) },
    { header: 'Created', cell: (row) => formatDateTime(row.remote_created_at) },
];

export default function Dashboard({
    overview,
}: {
    overview: TradingOverview | null;
}) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-8 p-4">
                {overview ? (
                    <Overview overview={overview} />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Nothing to show yet. Ask an admin if you need access to
                        trading data.
                    </p>
                )}
            </div>
        </>
    );
}

function Overview({ overview }: { overview: TradingOverview }) {
    return (
        <>
            <section>
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Trading overview"
                        description={
                            overview.last_synced_at === null
                                ? 'No client has been synced yet'
                                : `Active clients, excluding demo. Last sync ${formatDateTime(overview.last_synced_at)}`
                        }
                    />
                    {overview.platforms.length > 1 && (
                        <select
                            aria-label="Platform"
                            value={overview.platform}
                            onChange={(event) =>
                                router.visit(
                                    dashboard({
                                        query: {
                                            platform:
                                                event.target.value || null,
                                        },
                                    }),
                                    { preserveScroll: true },
                                )
                            }
                            className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option value="">All platforms</option>
                            {overview.platforms.map((name) => (
                                <option key={name} value={name}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    )}
                </div>
                <dl className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <Stat label="Active clients" value={overview.clients} />
                    <Stat
                        label="Clients synced"
                        value={overview.synced_clients}
                    />
                    <Stat label="Pending KYC" value={overview.pending_kyc} />
                    <Stat
                        label="Open positions"
                        value={overview.open_positions}
                    />
                </dl>
            </section>

            <section className="space-y-3">
                <Heading
                    variant="small"
                    title="Balance and equity"
                    description="Totals of active accounts, by currency"
                />
                <DataTable
                    columns={totalColumns}
                    rows={overview.totals}
                    rowKey={(row) => row.currency ?? ''}
                    empty="No accounts have been synced yet."
                />
            </section>

            <section className="space-y-3">
                <Heading variant="small" title="Recent transactions" />
                <DataTable
                    columns={transactionColumns}
                    rows={overview.transactions}
                    rowKey={(row) => row.id}
                    empty="No transactions have been synced yet."
                />
            </section>
        </>
    );
}

function Stat({ label, value }: { label: string; value: number }) {
    return (
        <div className="rounded-xl border bg-card p-4 text-card-foreground">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-2xl font-semibold">
                {formatNumber(value)}
            </dd>
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
