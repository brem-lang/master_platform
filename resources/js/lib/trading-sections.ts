import {
    formatDateTime,
    formatLabel,
    formatMoney,
    formatNumber,
} from '@/lib/format';
import type { TradingRecord, TradingSection } from '@/types';

type Kind = 'text' | 'label' | 'money' | 'number' | 'date' | 'yesno' | 'closed';

export type Field = {
    key: string;
    label: string;
    kind: Kind;
    /** Shown on the list page too, not only on the view page. */
    list?: boolean;
};

export const sections: Record<
    TradingSection,
    { title: string; singular: string; fields: Field[] }
> = {
    accounts: {
        title: 'Accounts',
        singular: 'Account',
        fields: [
            {
                key: 'account_number',
                label: 'Account',
                kind: 'text',
                list: true,
            },
            { key: 'account_type', label: 'Type', kind: 'label', list: true },
            { key: 'currency', label: 'Currency', kind: 'text', list: true },
            { key: 'balance', label: 'Balance', kind: 'money', list: true },
            { key: 'equity', label: 'Equity', kind: 'money', list: true },
            { key: 'margin', label: 'Margin', kind: 'money' },
            { key: 'free_margin', label: 'Free margin', kind: 'money' },
            { key: 'bonus_credit', label: 'Bonus credit', kind: 'money' },
            { key: 'leverage', label: 'Leverage', kind: 'number' },
            { key: 'is_active', label: 'Active', kind: 'yesno', list: true },
            { key: 'remote_created_at', label: 'Created', kind: 'date' },
        ],
    },
    positions: {
        title: 'Positions',
        singular: 'Position',
        fields: [
            { key: 'symbol', label: 'Symbol', kind: 'text', list: true },
            { key: 'ticket', label: 'Ticket', kind: 'text' },
            { key: 'side', label: 'Side', kind: 'label', list: true },
            { key: 'volume', label: 'Volume', kind: 'number', list: true },
            {
                key: 'open_price',
                label: 'Open price',
                kind: 'number',
                list: true,
            },
            { key: 'current_price', label: 'Current price', kind: 'number' },
            { key: 'stop_loss', label: 'Stop loss', kind: 'number' },
            { key: 'take_profit', label: 'Take profit', kind: 'number' },
            { key: 'profit', label: 'Profit', kind: 'money', list: true },
            { key: 'commission', label: 'Commission', kind: 'money' },
            { key: 'swap', label: 'Swap', kind: 'money' },
            { key: 'settled_profit', label: 'Settled profit', kind: 'money' },
            { key: 'is_closed', label: 'Status', kind: 'closed', list: true },
            { key: 'opened_at', label: 'Opened', kind: 'date', list: true },
            { key: 'closed_at', label: 'Closed', kind: 'date' },
        ],
    },
    orders: {
        title: 'Orders',
        singular: 'Order',
        fields: [
            { key: 'symbol', label: 'Symbol', kind: 'text', list: true },
            { key: 'order_type', label: 'Type', kind: 'label', list: true },
            { key: 'side', label: 'Side', kind: 'label', list: true },
            { key: 'volume', label: 'Volume', kind: 'number', list: true },
            { key: 'price', label: 'Price', kind: 'number', list: true },
            { key: 'stop_loss', label: 'Stop loss', kind: 'number' },
            { key: 'take_profit', label: 'Take profit', kind: 'number' },
            { key: 'filled_price', label: 'Filled price', kind: 'number' },
            { key: 'filled_volume', label: 'Filled volume', kind: 'number' },
            { key: 'status', label: 'Status', kind: 'label', list: true },
            { key: 'expires_at', label: 'Expires', kind: 'date' },
            {
                key: 'remote_created_at',
                label: 'Created',
                kind: 'date',
                list: true,
            },
            { key: 'remote_updated_at', label: 'Updated', kind: 'date' },
        ],
    },
    transactions: {
        title: 'Transactions',
        singular: 'Transaction',
        fields: [
            { key: 'type', label: 'Type', kind: 'label', list: true },
            { key: 'amount', label: 'Amount', kind: 'money', list: true },
            { key: 'currency', label: 'Currency', kind: 'text', list: true },
            { key: 'status', label: 'Status', kind: 'label', list: true },
            {
                key: 'payment_method',
                label: 'Method',
                kind: 'label',
                list: true,
            },
            { key: 'reference', label: 'Reference', kind: 'text' },
            {
                key: 'remote_created_at',
                label: 'Created',
                kind: 'date',
                list: true,
            },
            { key: 'processed_at', label: 'Processed', kind: 'date' },
        ],
    },
    tickets: {
        title: 'Support tickets',
        singular: 'Support ticket',
        fields: [
            { key: 'ticket_number', label: 'Ticket', kind: 'text', list: true },
            { key: 'subject', label: 'Subject', kind: 'text', list: true },
            { key: 'category', label: 'Category', kind: 'label' },
            { key: 'priority', label: 'Priority', kind: 'label', list: true },
            { key: 'status', label: 'Status', kind: 'label', list: true },
            {
                key: 'unread_for_trader',
                label: 'Unread by client',
                kind: 'yesno',
            },
            {
                key: 'remote_created_at',
                label: 'Created',
                kind: 'date',
                list: true,
            },
            { key: 'remote_updated_at', label: 'Updated', kind: 'date' },
            { key: 'resolved_at', label: 'Resolved', kind: 'date' },
        ],
    },
};

export function isNumeric(field: Field): boolean {
    return field.kind === 'money' || field.kind === 'number';
}

export function formatField(record: TradingRecord, field: Field): string {
    const value = record[field.key];

    if (typeof value === 'boolean') {
        if (field.kind === 'closed') {
            return value ? 'Closed' : 'Open';
        }

        return value ? 'Yes' : 'No';
    }

    if (typeof value !== 'string' && typeof value !== 'number') {
        return '—';
    }

    const text = String(value);

    switch (field.kind) {
        case 'money':
            return formatMoney(text);
        case 'number':
            return formatNumber(text);
        case 'date':
            return formatDateTime(text);
        case 'label':
            return formatLabel(text);
        default:
            return text;
    }
}

export function clientName(record: TradingRecord): string {
    return record.client?.full_name ?? record.client?.email ?? record.user_id;
}
