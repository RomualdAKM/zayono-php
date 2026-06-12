<?php

declare(strict_types=1);

namespace Zayono\Resources;

/**
 * Normalises the two pagination shapes returned by the Zayono backend.
 *
 *   A) Custom controllers — `{ <key>: [...], pagination: { current_page,
 *      per_page, total, last_page } }` (see CustomerController for an
 *      example).
 *
 *   B) Laravel `paginate()` default — `{ data: [...], meta: { current_page,
 *      last_page, ... }, links: {...} }`.
 *
 * Returns the canonical `{ items: array, last_page: int|null }` shape
 * the PaginatedIterator expects.
 */
final class PaginationNormalizer
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $payload  Already-unwrapped `data` payload.
     * @param string $itemsKey  Expected items key for shape A (e.g. 'customers').
     * @return array{items: array<int, array<string, mixed>>, last_page: int|null}
     */
    public static function normalize(array $payload, string $itemsKey): array
    {
        // Shape A: `{ <itemsKey>: [...], pagination: {...} }`
        if (isset($payload[$itemsKey]) && is_array($payload[$itemsKey])) {
            $lastPage = null;
            if (isset($payload['pagination']['last_page'])) {
                $lastPage = (int) $payload['pagination']['last_page'];
            }
            return [
                'items'     => array_values($payload[$itemsKey]),
                'last_page' => $lastPage,
            ];
        }

        // Shape B: Laravel default `paginate()`.
        if (isset($payload['data']) && is_array($payload['data'])) {
            $lastPage = null;
            if (isset($payload['meta']['last_page'])) {
                $lastPage = (int) $payload['meta']['last_page'];
            } elseif (isset($payload['last_page'])) {
                $lastPage = (int) $payload['last_page'];
            }
            return [
                'items'     => array_values($payload['data']),
                'last_page' => $lastPage,
            ];
        }

        // Shape C: flat list (rare).
        if (array_is_list($payload)) {
            return ['items' => $payload, 'last_page' => 1];
        }

        // Nothing recognisable — treat as a single-item page so we
        // don't accidentally loop forever.
        return ['items' => [], 'last_page' => 1];
    }
}
