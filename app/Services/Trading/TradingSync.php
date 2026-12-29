<?php

namespace App\Services\Trading;

use App\Exceptions\Trading\TradingClientNotFound;
use App\Models\Trading\Account;
use App\Models\Trading\Client;
use App\Models\Trading\Order;
use App\Models\Trading\Platform;
use App\Models\Trading\Position;
use App\Models\Trading\Ticket;
use App\Models\Trading\TicketMessage;
use App\Models\Trading\TradingModel;
use App\Models\Trading\Transaction;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class TradingSync
{
    private const CHUNK = 500;

    /**
     * Sync a platform's client list, optionally only clients changed since a moment.
     */
    public function syncClientList(Platform $platform, ?string $since = null): int
    {
        $rows = TradingApi::for($platform)->all('/clients', array_filter(['updated_since' => $since]));

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::transaction(function () use ($platform, $chunk): void {
                Client::query()->upsert(array_map(fn (array $c): array => [
                    'user_id' => $platform->localId($c['user_id']),
                    'platform_id' => $platform->id,
                    'remote_id' => $c['user_id'],
                    'client_id' => $c['client_id'] ?? null,
                    'full_name' => $c['full_name'] ?? null,
                    'email' => $c['email'] ?? null,
                    'country' => $c['country'] ?? null,
                    'is_client' => $c['is_client'] ?? false,
                    'is_active' => $c['is_active'] ?? true,
                    'remote_created_at' => $this->date($c['created_at'] ?? null),
                    'remote_updated_at' => $this->date($c['updated_at'] ?? null),
                ], $chunk), ['user_id'], [
                    'client_id', 'full_name', 'email', 'country', 'is_client', 'is_active', 'remote_updated_at',
                ]);

                $this->reapplyEdits(array_map($platform->localId(...), array_column($chunk, 'user_id')));
            });
        }

        return count($rows);
    }

    /**
     * Sync everything we keep about one client.
     *
     * @throws TradingClientNotFound
     */
    public function syncClient(Client $client): void
    {
        $platform = $client->platform;
        $api = TradingApi::for($platform);
        $userId = $client->user_id;
        $remoteId = $client->remote_id;

        // Download everything first, so no request runs inside the transaction
        // and a failed download never leaves half-written data.
        $me = $this->profile($api, $remoteId);
        $wallet = $api->forClient('/wallet', $remoteId);
        $kyc = $api->forClient('/kyc', $remoteId);
        $positions = [
            ...$api->all('/positions', ['user_id' => $remoteId, 'status' => 'open']),
            ...$api->all('/positions', ['user_id' => $remoteId, 'status' => 'closed']),
        ];
        $orders = $api->all('/orders', ['user_id' => $remoteId]);
        $transactions = $api->all('/transactions', ['user_id' => $remoteId]);
        $tickets = $api->all('/support', ['user_id' => $remoteId]);
        $threads = $this->changedThreads($api, $client, $tickets);

        DB::transaction(function () use ($platform, $userId, $me, $wallet, $kyc, $positions, $orders, $transactions, $tickets, $threads): void {
            // The platform may have been deleted during the download.
            if (Client::withTrashed()->whereKey($userId)->lockForUpdate()->first(['user_id']) === null) {
                return;
            }

            Client::withTrashed()->whereKey($userId)->update([
                'client_id' => $me['client_id'] ?? null,
                'full_name' => $me['full_name'] ?? null,
                'email' => $me['email'] ?? null,
                'phone' => $me['phone'] ?? null,
                'country' => $me['country'] ?? null,
                'account_status' => $me['account_status'] ?? null,
                'kyc_status' => $kyc['status'] ?? null,
                'balance' => $wallet['balance'],
                'equity' => $wallet['equity'],
                'withdrawable' => $wallet['withdrawable'],
                'bonus_total' => $wallet['bonus_total'],
                'synced_at' => now(),
            ]);
            $this->reapplyEdits([$userId]);

            $this->mirror(Account::class, $platform, $userId, $wallet['accounts'], fn (array $a): array => [
                'account_number' => $a['account_number'],
                'account_type' => $a['account_type'] ?? null,
                'balance' => $a['balance'] ?? 0,
                'equity' => $a['equity'] ?? 0,
                'margin' => $a['margin'] ?? 0,
                'free_margin' => $a['free_margin'] ?? 0,
                'bonus_credit' => $a['bonus_credit'] ?? 0,
                'leverage' => $a['leverage'] ?? null,
                'currency' => $a['currency'] ?? null,
                'is_active' => $a['is_active'] ?? true,
                'remote_created_at' => $this->date($a['created_at'] ?? null),
            ]);

            $this->mirror(Position::class, $platform, $userId, $positions, fn (array $p): array => [
                'account_id' => $platform->localId($p['account_id']),
                'ticket' => $p['ticket'] ?? null,
                'symbol' => $p['symbol'],
                'side' => $p['side'],
                'volume' => $p['volume'],
                'open_price' => $p['open_price'] ?? null,
                'current_price' => $p['current_price'] ?? null,
                'stop_loss' => $p['stop_loss'] ?? null,
                'take_profit' => $p['take_profit'] ?? null,
                'profit' => $p['profit'] ?? 0,
                'commission' => $p['commission'] ?? 0,
                'swap' => $p['swap'] ?? 0,
                'settled_profit' => $p['settled_profit'] ?? null,
                'is_closed' => $p['is_closed'],
                'opened_at' => $this->date($p['opened_at'] ?? null),
                'closed_at' => $this->date($p['closed_at'] ?? null),
            ]);

            $this->mirror(Order::class, $platform, $userId, $orders, fn (array $o): array => [
                'account_id' => $platform->localId($o['account_id']),
                'symbol' => $o['symbol'],
                'order_type' => $o['order_type'],
                'side' => $o['side'],
                'volume' => $o['volume'],
                'price' => $o['price'] ?? null,
                'stop_loss' => $o['stop_loss'] ?? null,
                'take_profit' => $o['take_profit'] ?? null,
                'filled_price' => $o['filled_price'] ?? null,
                'filled_volume' => $o['filled_volume'] ?? null,
                'status' => $o['status'],
                'expires_at' => $this->date($o['expires_at'] ?? null),
                'remote_created_at' => $this->date($o['created_at'] ?? null),
                'remote_updated_at' => $this->date($o['updated_at'] ?? null),
            ]);

            $this->mirror(Transaction::class, $platform, $userId, $transactions, fn (array $t): array => [
                'account_id' => isset($t['account_id']) ? $platform->localId($t['account_id']) : null,
                'type' => $t['type'],
                'amount' => $t['amount'],
                'currency' => $t['currency'] ?? null,
                'status' => $t['status'],
                'payment_method' => $t['payment_method'] ?? null,
                'reference' => $t['reference'] ?? null,
                'remote_created_at' => $this->date($t['created_at'] ?? null),
                'processed_at' => $this->date($t['processed_at'] ?? null),
            ]);

            $removedTickets = $this->mirror(Ticket::class, $platform, $userId, $tickets, fn (array $t): array => [
                'ticket_number' => $t['ticket_number'] ?? null,
                'subject' => $t['subject'] ?? null,
                'description' => $t['description'] ?? null,
                'category' => $t['category'] ?? null,
                'priority' => $t['priority'] ?? null,
                'status' => $t['status'],
                'unread_for_trader' => $t['unread_for_trader'] ?? false,
                'resolved_at' => $this->date($t['resolved_at'] ?? null),
                'remote_created_at' => $this->date($t['created_at'] ?? null),
                'remote_updated_at' => $this->date($t['updated_at'] ?? null),
            ]);

            $this->replaceThreads($platform, $threads, $removedTickets);
        });
    }

    /**
     * Put back the values edited here, after platform values were written.
     *
     * @param  array<array-key, mixed>  $userIds
     */
    private function reapplyEdits(array $userIds): void
    {
        // The lock also makes sure an edit saved moments ago is seen.
        Client::withTrashed()
            ->whereIn('user_id', $userIds)
            ->whereNotNull('edits')
            ->lockForUpdate()
            ->get()
            ->each(fn (Client $client) => $client->fill($client->edits ?? [])->save());
    }

    /**
     * @return array<array-key, mixed>
     */
    private function profile(TradingApi $api, string $remoteId): array
    {
        try {
            return $api->forClient('/me', $remoteId);
        } catch (RequestException $e) {
            // Any other 404, such as a wrong API URL, must not deactivate clients.
            if ($e->response->notFound() && str_contains($e->response->body(), 'client_not_found')) {
                throw new TradingClientNotFound('Trading client not found.', previous: $e);
            }

            throw $e;
        }
    }

    /**
     * Upsert this client's rows, then delete the local rows the API no longer returns.
     *
     * @param  class-string<TradingModel>  $model
     * @param  array<array-key, array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): array<string, mixed>  $map
     * @return list<string> the deleted ids
     */
    private function mirror(string $model, Platform $platform, string $userId, array $rows, callable $map): array
    {
        // Keyed by id: a row can appear twice when it changes while we page.
        $data = [];
        foreach ($rows as $row) {
            $id = $platform->localId($row['id']);
            $data[$id] = ['id' => $id, 'remote_id' => $row['id'], 'user_id' => $userId, ...$map($row)];
        }

        foreach (array_chunk($data, self::CHUNK) as $chunk) {
            $model::query()->upsert($chunk, ['id'], array_keys(Arr::except($chunk[0], ['id'])));
        }

        $removed = [];
        foreach ($model::query()->where('user_id', $userId)->pluck('id') as $id) {
            if (is_string($id) && ! isset($data[$id])) {
                $removed[] = $id;
            }
        }

        foreach (array_chunk($removed, self::CHUNK) as $ids) {
            $model::query()->whereIn('id', $ids)->delete();
        }

        return $removed;
    }

    /**
     * Download the message threads of tickets that are new or changed, keyed
     * by the ticket's local id.
     *
     * @param  list<array<string, mixed>>  $tickets
     * @return array<string, array<array-key, array<string, mixed>>>
     */
    private function changedThreads(TradingApi $api, Client $client, array $tickets): array
    {
        // toBase() keeps the stored strings, which compare directly with date().
        $known = Ticket::query()->where('user_id', $client->user_id)->toBase()->pluck('remote_updated_at', 'id');
        $threads = [];

        foreach ($tickets as $ticket) {
            $id = $client->platform->localId($ticket['id']);
            $updatedAt = $this->date($ticket['updated_at'] ?? null);

            if ($updatedAt !== null && $known->get($id) === $updatedAt) {
                continue;
            }

            $path = '/support/'.rawurlencode($ticket['id']);
            $threads[$id] = $api->forClient($path, $client->remote_id)['messages'];
        }

        return $threads;
    }

    /**
     * @param  array<string, array<array-key, array<string, mixed>>>  $threads
     * @param  list<string>  $removedTickets
     */
    private function replaceThreads(Platform $platform, array $threads, array $removedTickets): void
    {
        foreach (array_chunk([...array_keys($threads), ...$removedTickets], self::CHUNK) as $ids) {
            TicketMessage::query()->whereIn('ticket_id', $ids)->delete();
        }

        $now = now();

        foreach ($threads as $ticketId => $messages) {
            $rows = array_map(fn (array $m): array => [
                'id' => $platform->localId($m['id']),
                'remote_id' => $m['id'],
                'ticket_id' => $ticketId,
                'sender_type' => $m['sender_type'],
                'sender_name' => $m['sender_name'] ?? null,
                'message' => $m['message'] ?? null,
                'attachment_name' => $m['attachment_name'] ?? null,
                'attachment_url' => $m['attachment_url'] ?? null,
                'remote_created_at' => $this->date($m['created_at'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ], $messages);

            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                TicketMessage::query()->insert($chunk);
            }
        }
    }

    /**
     * Convert an ISO-8601 date with offset to the UTC format the database stores.
     */
    private function date(?string $value): ?string
    {
        return $value ? Date::parse($value)->utc()->format('Y-m-d H:i:s') : null;
    }
}
