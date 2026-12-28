<?php

namespace App\Rules;

use App\Services\Trading\HostResolver;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An https address on the public internet, so the server can't be made to call
 * itself or its own network. A host that later moves to a private address still
 * fails, because it would have to present a valid certificate for its name.
 */
class PublicHttpsUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = is_string($value) && filter_var($value, FILTER_VALIDATE_URL) ? parse_url($value) : false;

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])) {
            $fail('Enter an address that starts with https://.');

            return;
        }

        if (array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment'])) !== []) {
            $fail('The address can\'t contain login details, "?" or "#".');

            return;
        }

        $addresses = app(HostResolver::class)->resolve($parts['host']);

        if ($addresses === []) {
            $fail('This address could not be found.');

            return;
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                $fail('The address can\'t point to a local or private network.');

                return;
            }
        }
    }
}
