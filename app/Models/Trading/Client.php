<?php

namespace App\Models\Trading;

use Database\Factories\Trading\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The user_id is our own id; the platform knows this client by remote_id.
 * Deleted clients stay in the table, so the sync knows not to add them again.
 *
 * @property array<string, string|null>|null $edits values edited here, which the sync must keep
 */
class Client extends TradingModel
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'trading_clients';

    protected $primaryKey = 'user_id';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'edits' => 'array',
            'is_client' => 'boolean',
            'is_active' => 'boolean',
            'balance' => 'decimal:2',
            'equity' => 'decimal:2',
            'withdrawable' => 'decimal:2',
            'bonus_total' => 'decimal:2',
            'remote_created_at' => 'datetime',
            'remote_updated_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Platform, $this>
     */
    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class, 'user_id');
    }

    /**
     * @return HasMany<Position, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class, 'user_id');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'user_id');
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'user_id');
    }
}
