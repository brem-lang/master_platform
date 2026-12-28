<?php

namespace App\Models\Trading;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketMessage extends TradingModel
{
    protected $table = 'trading_ticket_messages';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'remote_created_at' => 'datetime',
        ];
    }

    /**
     * Only expose https links, since the URL comes from outside and is rendered.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function attachmentUrl(): Attribute
    {
        return Attribute::get(fn (?string $value): ?string => str_starts_with((string) $value, 'https://') ? $value : null);
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }
}
