<?php

namespace App\Enums;

use App\Models\Trading\Account;
use App\Models\Trading\Order;
use App\Models\Trading\Position;
use App\Models\Trading\Ticket;
use App\Models\Trading\TradingModel;
use App\Models\Trading\Transaction;

/**
 * The synced record types that have their own list and view pages.
 */
enum TradingSection: string
{
    case Accounts = 'accounts';
    case Positions = 'positions';
    case Orders = 'orders';
    case Transactions = 'transactions';
    case Tickets = 'tickets';

    /**
     * @return class-string<TradingModel>
     */
    public function model(): string
    {
        return match ($this) {
            self::Accounts => Account::class,
            self::Positions => Position::class,
            self::Orders => Order::class,
            self::Transactions => Transaction::class,
            self::Tickets => Ticket::class,
        };
    }

    /**
     * Columns searched besides the client's name, email and client ID.
     *
     * @return list<string>
     */
    public function searchColumns(): array
    {
        return match ($this) {
            self::Accounts => ['account_number'],
            self::Positions => ['symbol', 'ticket'],
            self::Orders => ['symbol'],
            self::Transactions => ['reference', 'type'],
            self::Tickets => ['ticket_number', 'subject'],
        };
    }

    public function dateColumn(): string
    {
        return $this === self::Positions ? 'opened_at' : 'remote_created_at';
    }

    /**
     * Columns with a dropdown filter, keyed by the name used in the URL.
     *
     * @return array<string, string>
     */
    public function filterColumns(): array
    {
        return match ($this) {
            self::Accounts => ['status' => 'is_active', 'type' => 'account_type', 'currency' => 'currency'],
            self::Positions => ['status' => 'is_closed', 'symbol' => 'symbol', 'side' => 'side'],
            self::Orders => ['status' => 'status', 'symbol' => 'symbol', 'type' => 'order_type', 'side' => 'side'],
            self::Transactions => ['status' => 'status', 'type' => 'type', 'currency' => 'currency', 'method' => 'payment_method'],
            self::Tickets => ['status' => 'status', 'priority' => 'priority', 'category' => 'category'],
        };
    }
}
