import { Form, Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTable } from '@/components/data-table';
import type { Column } from '@/components/data-table';
import Heading from '@/components/heading';
import { DeleteClient, EditClient } from '@/components/client-actions';
import { TicketMessages } from '@/components/ticket-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    formatDateTime,
    formatLabel,
    formatMoney,
    formatNumber,
} from '@/lib/format';
import { index, refresh } from '@/routes/trading/clients';
import type {
    TradingAccount,
    TradingClient,
    TradingOrder,
    TradingPosition,
    TradingTicket,
    TradingTransaction,
} from '@/types';

const accountColumns: Column<TradingAccount>[] = [
    { header: 'Account', cell: (row) => row.account_number },
    { header: 'Type', cell: (row) => formatLabel(row.account_type) },
    { header: 'Currency', cell: (row) => row.currency ?? '—' },
    {
        header: 'Leverage',
        cell: (row) => (row.leverage === null ? '—' : `1:${row.leverage}`),
        numeric: true,
    },
    {
        header: 'Balance',
        cell: (row) => formatMoney(row.balance),
        numeric: true,
    },
    { header: 'Equity', cell: (row) => formatMoney(row.equity), numeric: true },
    {
        header: 'Free margin',
        cell: (row) => formatMoney(row.free_margin),
        numeric: true,
    },
    {
        header: 'Status',
        cell: (row) => (row.is_active ? 'Active' : 'Inactive'),
    },
];

const positionColumns: Column<TradingPosition>[] = [
    { header: 'Symbol', cell: (row) => row.symbol },
    { header: 'Side', cell: (row) => row.side },
    {
        header: 'Volume',
        cell: (row) => formatNumber(row.volume),
        numeric: true,
    },
    {
        header: 'Open price',
        cell: (row) => formatNumber(row.open_price),
        numeric: true,
    },
    {
        header: 'Current price',
        cell: (row) => formatNumber(row.current_price),
        numeric: true,
    },
    { header: 'Profit', cell: (row) => formatMoney(row.profit), numeric: true },
    { header: 'Status', cell: (row) => (row.is_closed ? 'Closed' : 'Open') },
    { header: 'Opened', cell: (row) => formatDateTime(row.opened_at) },
    { header: 'Closed', cell: (row) => formatDateTime(row.closed_at) },
];

const orderColumns: Column<TradingOrder>[] = [
    { header: 'Symbol', cell: (row) => row.symbol },
    { header: 'Type', cell: (row) => formatLabel(row.order_type) },
    { header: 'Side', cell: (row) => row.side },
    {
        header: 'Volume',
        cell: (row) => formatNumber(row.volume),
        numeric: true,
    },
    { header: 'Price', cell: (row) => formatNumber(row.price), numeric: true },
    { header: 'Status', cell: (row) => formatLabel(row.status) },
    { header: 'Created', cell: (row) => formatDateTime(row.remote_created_at) },
];

const transactionColumns: Column<TradingTransaction>[] = [
    { header: 'Type', cell: (row) => formatLabel(row.type) },
    { header: 'Amount', cell: (row) => formatMoney(row.amount), numeric: true },
    { header: 'Currency', cell: (row) => row.currency ?? '—' },
    { header: 'Status', cell: (row) => formatLabel(row.status) },
    { header: 'Method', cell: (row) => formatLabel(row.payment_method) },
    { header: 'Reference', cell: (row) => row.reference ?? '—' },
    { header: 'Created', cell: (row) => formatDateTime(row.remote_created_at) },
];

export default function TradingClientDetail({
    client,
    accounts,
    positions,
    orders,
    transactions,
    tickets,
}: {
    client: TradingClient;
    accounts: TradingAccount[];
    positions: TradingPosition[];
    orders: TradingOrder[];
    transactions: TradingTransaction[];
    tickets: TradingTicket[];
}) {
    const name = client.full_name ?? client.email ?? client.user_id;
    const synced = client.synced_at !== null;

    return (
        <>
            <Head title={name} />
            <div className="flex flex-col gap-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-semibold tracking-tight">
                            {name}
                            {!client.is_active && (
                                <Badge variant="secondary">Inactive</Badge>
                            )}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {synced
                                ? `Last synced ${formatDateTime(client.synced_at)}`
                                : 'Not synced yet'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Form
                            {...refresh.form(client.user_id)}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={processing}
                                >
                                    Refresh
                                </Button>
                            )}
                        </Form>
                        <EditClient client={client} />
                        <DeleteClient client={client} />
                    </div>
                </div>

                <dl className="grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                    <Fact label="Platform" value={client.platform.name} />
                    <Fact label="Client ID" value={client.client_id} />
                    <Fact label="Email" value={client.email} />
                    <Fact label="Phone" value={client.phone} />
                    <Fact label="Country" value={client.country} />
                    <Fact
                        label="Account status"
                        value={formatLabel(client.account_status)}
                    />
                    <Fact label="KYC" value={formatLabel(client.kyc_status)} />
                    <Fact
                        label="Balance"
                        value={synced ? formatMoney(client.balance) : null}
                    />
                    <Fact
                        label="Equity"
                        value={synced ? formatMoney(client.equity) : null}
                    />
                    <Fact
                        label="Withdrawable"
                        value={synced ? formatMoney(client.withdrawable) : null}
                    />
                    <Fact
                        label="Bonus"
                        value={synced ? formatMoney(client.bonus_total) : null}
                    />
                </dl>

                <Section title="Accounts">
                    <DataTable
                        columns={accountColumns}
                        rows={accounts}
                        rowKey={(row) => row.id}
                        empty="No accounts."
                    />
                </Section>

                <Section
                    title="Positions"
                    shown={positions.length}
                    total={client.positions_count}
                >
                    <DataTable
                        columns={positionColumns}
                        rows={positions}
                        rowKey={(row) => row.id}
                        empty="No positions."
                    />
                </Section>

                <Section
                    title="Orders"
                    shown={orders.length}
                    total={client.orders_count}
                >
                    <DataTable
                        columns={orderColumns}
                        rows={orders}
                        rowKey={(row) => row.id}
                        empty="No orders."
                    />
                </Section>

                <Section
                    title="Transactions"
                    shown={transactions.length}
                    total={client.transactions_count}
                >
                    <DataTable
                        columns={transactionColumns}
                        rows={transactions}
                        rowKey={(row) => row.id}
                        empty="No transactions."
                    />
                </Section>

                <Section
                    title="Support tickets"
                    shown={tickets.length}
                    total={client.tickets_count}
                >
                    {tickets.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No tickets.
                        </p>
                    ) : (
                        <div className="space-y-2">
                            {tickets.map((ticket) => (
                                <Ticket key={ticket.id} ticket={ticket} />
                            ))}
                        </div>
                    )}
                </Section>
            </div>
        </>
    );
}

function Fact({ label, value }: { label: string; value: string | null }) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{value ?? '—'}</dd>
        </div>
    );
}

function Section({
    title,
    shown = 0,
    total = 0,
    children,
}: {
    title: string;
    shown?: number;
    total?: number;
    children: ReactNode;
}) {
    return (
        <section className="space-y-3">
            <Heading
                variant="small"
                title={title}
                description={
                    total > shown ? `Showing ${shown} of ${total}` : undefined
                }
            />
            {children}
        </section>
    );
}

function Ticket({ ticket }: { ticket: TradingTicket }) {
    return (
        <details className="rounded-lg border p-3 text-sm">
            <summary className="cursor-pointer font-medium">
                {ticket.ticket_number} {ticket.subject ?? 'No subject'}{' '}
                <Badge variant="secondary">{formatLabel(ticket.status)}</Badge>
            </summary>
            <div className="mt-3 space-y-3">
                {ticket.description && (
                    <p className="whitespace-pre-wrap">{ticket.description}</p>
                )}
                <TicketMessages messages={ticket.messages} />
            </div>
        </details>
    );
}

TradingClientDetail.layout = {
    breadcrumbs: [{ title: 'Trading clients', href: index() }],
};
