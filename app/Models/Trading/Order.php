<?php

namespace App\Models\Trading;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends TradingModel
{
    protected $table = 'trading_orders';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'remote_created_at' => 'datetime',
            'remote_updated_at' => 'datetime',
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
