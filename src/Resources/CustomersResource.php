<?php

declare(strict_types=1);

namespace Zayono\Resources;

use Zayono\Client\HttpClient;
use Zayono\Util\PaginatedIterator;

/**
 * `/v1/customers` resource.
 *
 * Backend mapping:
 *   - retrieve() → GET /v1/customers/{id}
 *   - list()     → GET /v1/customers (iterable, paginated)
 */
final class CustomersResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieve(string $id): array
    {
        if ($id === '') {
            throw new \InvalidArgumentException('Customer id cannot be empty.');
        }
        return $this->http->get('customers/' . rawurlencode($id)) ?? [];
    }

    /**
     * Iterate every customer matching `$filters`.
     *
     * Supported filters: `email`, `phone`, `country`.
     *
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): PaginatedIterator
    {
        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;
        unset($filters['per_page']);

        $fetcher = function (int $page, int $size) use ($filters): array {
            $query = $filters + ['page' => $page, 'per_page' => $size];
            $data  = $this->http->get('customers', $query) ?? [];
            return PaginationNormalizer::normalize($data, 'customers');
        };

        return new PaginatedIterator($fetcher, $filters, $perPage);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listPage(array $filters = []): array
    {
        return $this->http->get('customers', $filters) ?? [];
    }
}
