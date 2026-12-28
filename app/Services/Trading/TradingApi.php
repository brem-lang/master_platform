<?php

namespace App\Services\Trading;

use App\Exceptions\Trading\UnexpectedTradingResponse;
use App\Models\Trading\Platform;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;
use Throwable;

class TradingApi
{
    /**
     * @param  string  $url  the https base address of the platform's API
     */
    public function __construct(private readonly string $url, #[SensitiveParameter] private readonly string $secret) {}

    private const PAGE_SIZE = 200;

    private const MAX_PAGES = 1000;

    public static function for(Platform $platform): self
    {
        return new self($platform->url, $platform->secret);
    }

    /**
     * Why this address and secret can't be used, or null when they work.
     */
    public function problem(): ?string
    {
        try {
            $body = $this->http()->timeout(10)->retry(1)
                ->get('/clients', ['page' => 1, 'limit' => 1])->throw()->json();
        } catch (ConnectionException) {
            return 'The platform could not be reached.';
        } catch (RequestException $e) {
            return in_array($e->response->status(), [401, 403], true)
                ? 'The platform did not accept the secret.'
                : "The platform answered with an error ({$e->response->status()}). Check the address.";
        }

        return is_array($body) && is_array($body['data'] ?? null) && array_is_list($body['data'])
            ? null
            : 'The address answered, but not like a trading platform API.';
    }

    /**
     * Fetch the "data" of a single-record route for one client.
     *
     * @return array<array-key, mixed>
     */
    public function forClient(string $path, string $userId): array
    {
        return $this->get($path, ['user_id' => $userId])['data'];
    }

    /**
     * Fetch every page of a list route.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function all(string $path, array $query = []): array
    {
        $rows = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $response = $this->get($path, [...$query, 'page' => $page, 'limit' => self::PAGE_SIZE]);
            $data = $response['data'];

            if (! array_is_list($data)) {
                throw new UnexpectedTradingResponse("Trading API returned no list for {$path}.");
            }

            array_push($rows, ...$data);

            $hasMore = $response['meta']['has_more'] ?? null;

            // A full page without paging info may be truncated. Syncing from it
            // would delete the local rows that are missing from it.
            if ($hasMore === null && count($data) >= self::PAGE_SIZE) {
                throw new UnexpectedTradingResponse("Trading API returned no paging info for {$path}.");
            }

            if (! $hasMore) {
                return $rows;
            }
        }

        throw new UnexpectedTradingResponse("Trading API returned too many pages for {$path}.");
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{data: array<array-key, mixed>, meta?: array<string, mixed>}
     */
    private function get(string $path, array $query): array
    {
        $body = $this->http()->get($path, $query)->throw()->json();

        if (! is_array($body) || ! is_array($body['data'] ?? null)) {
            throw new UnexpectedTradingResponse("Trading API returned no data for {$path}.");
        }

        return $body;
    }

    private function http(): PendingRequest
    {
        if ($this->secret === '' || ! str_starts_with($this->url, 'https://')) {
            throw new RuntimeException('A trading platform needs an https address and a secret.');
        }

        // Redirects are not followed, so the secret never reaches another host.
        return Http::baseUrl($this->url)
            ->withHeaders(['X-Api-Secret' => $this->secret])
            ->withoutRedirecting()
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(30)
            ->retry(3, 500, fn (Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()));
    }
}
