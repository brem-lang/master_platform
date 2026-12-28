<?php

namespace App\Models\Trading;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends TradingModel
{
    protected $table = 'trading_tickets';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unread_for_trader' => 'boolean',
            'resolved_at' => 'datetime',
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
     * @return HasMany<TicketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id');
    }
}
