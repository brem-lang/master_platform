<?php

namespace App\Models\Trading;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Position extends TradingModel
{
    protected $table = 'trading_positions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'profit' => 'decimal:2',
            'commission' => 'decimal:2',
            'swap' => 'decimal:2',
            'settled_profit' => 'decimal:2',
            'is_closed' => 'boolean',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'user_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
