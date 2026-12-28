export type TradingPlatformName = { id: number; name: string };

export type TradingPlatform = TradingPlatformName & {
    url: string;
    is_active: boolean;
    clients: number;
    last_synced_at: string | null;
    updated_by: string | null;
    updated_at: string | null;
};

export type TradingClientName = {
    full_name: string | null;
    email: string | null;
    platform: TradingPlatformName;
};

export type TradingClientSummary = {
    user_id: string;
    platform: TradingPlatformName;
    client_id: string | null;
    full_name: string | null;
    email: string | null;
    phone: string | null;
    country: string | null;
    account_status: string | null;
    kyc_status: string | null;
    balance: string;
    equity: string;
    synced_at: string | null;
    edits: Record<string, string | null> | null;
};

export type TradingClient = TradingClientSummary & {
    is_active: boolean;
    withdrawable: string;
    bonus_total: string;
    positions_count: number;
    orders_count: number;
    transactions_count: number;
    tickets_count: number;
};

export type TradingAccount = {
    id: string;
    account_number: string;
    account_type: string | null;
    balance: string;
    equity: string;
    free_margin: string;
    leverage: number | null;
    currency: string | null;
    is_active: boolean;
};

export type TradingPosition = {
    id: string;
    symbol: string;
    side: string;
    volume: string;
    open_price: string | null;
    current_price: string | null;
    profit: string;
    is_closed: boolean;
    opened_at: string | null;
    closed_at: string | null;
};

export type TradingOrder = {
    id: string;
    symbol: string;
    order_type: string;
    side: string;
    volume: string;
    price: string | null;
    status: string;
    remote_created_at: string | null;
};

export type TradingTransaction = {
    id: string;
    type: string;
    amount: string;
    currency: string | null;
    status: string;
    payment_method: string | null;
    reference: string | null;
    remote_created_at: string | null;
};

export type TradingTicketMessage = {
    id: string;
    sender_type: string;
    sender_name: string | null;
    message: string | null;
    attachment_name: string | null;
    attachment_url: string | null;
    remote_created_at: string | null;
};

export type TradingTicket = {
    id: string;
    ticket_number: string | null;
    subject: string | null;
    description: string | null;
    status: string;
    priority: string | null;
    messages: TradingTicketMessage[];
};

export type Paginated<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    per_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type TradingCurrencyTotal = {
    currency: string | null;
    accounts: number;
    balance: string | number;
    equity: string | number;
};

export type TradingOverview = {
    /** The chosen platform's name, or empty for all of them. */
    platform: string;
    platforms: string[];
    clients: number;
    synced_clients: number;
    pending_kyc: number;
    open_positions: number;
    last_synced_at: string | null;
    totals: TradingCurrencyTotal[];
    transactions: (Omit<TradingTransaction, 'payment_method' | 'reference'> & {
        user_id: string;
        client: TradingClientName | null;
    })[];
};

export type TradingSection =
    | 'accounts'
    | 'positions'
    | 'orders'
    | 'transactions'
    | 'tickets';

export type TradingRecord = {
    id: string;
    user_id: string;
    client: TradingClientName | null;
    account?: { id: string; account_number: string } | null;
    messages?: TradingTicketMessage[];
    [field: string]: unknown;
};

/** Filter values by name; an empty string means the filter is not used. */
export type ListFilterValues = {
    search: string;
    from: string;
    to: string;
    [name: string]: string;
};
