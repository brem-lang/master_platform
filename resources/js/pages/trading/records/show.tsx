import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import { TicketMessages } from '@/components/ticket-messages';
import { clientName, formatField, sections } from '@/lib/trading-sections';
import { show as showClient } from '@/routes/trading/clients';
import { index, show } from '@/routes/trading/records';
import type { TradingRecord, TradingSection } from '@/types';

type Props = { section: TradingSection; record: TradingRecord };

export default function TradingRecordDetail({ section, record }: Props) {
    const { singular, fields } = sections[section];
    const heading = `${singular} ${formatField(record, fields[0])}`;

    return (
        <>
            <Head title={heading} />
            <div className="flex flex-col gap-8 p-4">
                <h1 className="text-xl font-semibold tracking-tight">
                    {heading}
                </h1>

                <dl className="grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                    <Fact label="Client">
                        <Link
                            href={showClient(record.user_id)}
                            className="underline underline-offset-4"
                        >
                            {clientName(record)}
                        </Link>
                    </Fact>
                    <Fact label="Platform">
                        {record.client?.platform.name ?? '—'}
                    </Fact>
                    {record.account && (
                        <Fact label="Account">
                            <Link
                                href={show({
                                    section: 'accounts',
                                    id: record.account.id,
                                })}
                                className="underline underline-offset-4"
                            >
                                {record.account.account_number}
                            </Link>
                        </Fact>
                    )}
                    {fields.map((field) => (
                        <Fact key={field.key} label={field.label}>
                            {formatField(record, field)}
                        </Fact>
                    ))}
                </dl>

                {section === 'tickets' && (
                    <section className="space-y-3">
                        <Heading variant="small" title="Messages" />
                        {typeof record.description === 'string' && (
                            <p className="text-sm whitespace-pre-wrap">
                                {record.description}
                            </p>
                        )}
                        {record.messages?.length ? (
                            <TicketMessages messages={record.messages} />
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No messages.
                            </p>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{children}</dd>
        </div>
    );
}

TradingRecordDetail.layout = ({ section, record }: Props) => ({
    breadcrumbs: [
        { title: sections[section].title, href: index(section) },
        { title: 'View', href: show({ section, id: record.id }) },
    ],
});
