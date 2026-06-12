<?php

declare(strict_types=1);

namespace Zayono\Resources;

use Zayono\Client\HttpClient;
use Zayono\Util\PaginatedIterator;

/**
 * `/v1/payouts` resource.
 *
 * Backend mapping:
 *   - create()   → POST /v1/payouts/initialize
 *   - retrieve() → GET  /v1/payouts/{id}
 *   - verify()   → GET  /v1/payouts/{id}/verify
 *   - list()     → GET  /v1/payouts (iterable)
 */
final class PayoutsResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        $idempotency = $params['idempotency_key'] ?? null;
        unset($params['idempotency_key']);

        $data = $this->http->post('payouts/initialize', $params, [
            'idempotency_key' => $idempotency,
        ]);

        return $data ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieve(string $id): array
    {
        $this->assertId($id);
        return $this->http->get('payouts/' . rawurlencode($id)) ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(string $id): array
    {
        $this->assertId($id);
        return $this->http->get('payouts/' . rawurlencode($id) . '/verify') ?? [];
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): PaginatedIterator
    {
        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;
        unset($filters['per_page']);

        $fetcher = function (int $page, int $size) use ($filters): array {
            $query = $filters + ['page' => $page, 'per_page' => $size];
            $data  = $this->http->get('payouts', $query) ?? [];
            return PaginationNormalizer::normalize($data, 'payouts');
        };

        return new PaginatedIterator($fetcher, $filters, $perPage);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listPage(array $filters = []): array
    {
        return $this->http->get('payouts', $filters) ?? [];
    }

    private function assertId(string $id): void
    {
        if ($id === '') {
            throw new \InvalidArgumentException('Payout id cannot be empty.');
        }
    }
}
