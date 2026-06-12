<?php

declare(strict_types=1);

namespace Zayono\Resources;

use Zayono\Client\HttpClient;
use Zayono\Util\PaginatedIterator;

/**
 * `/v1/payments` resource.
 *
 * Backend mapping:
 *   - create()        → POST /v1/payments/initialize
 *   - retrieve()      → GET  /v1/payments/{id}
 *   - verify()        → GET  /v1/payments/{id}/verify
 *   - list()          → iterable convenience over the customer dashboard
 *                       endpoint exposed through the same envelope.
 *
 * Note: the public v1 surface uses `payments/initialize` (Stripe-style
 * `payments.create()` semantically) and `payments/{id}` for retrieval,
 * mirroring the documented contract at /api-docs.
 */
final class PaymentsResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Initialize a new payment.
     *
     * @param array<string, mixed> $params  Body params (amount, currency, …)
     *   - May include `idempotency_key` (UUIDv4) to override SDK auto-gen.
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        $idempotency = $params['idempotency_key'] ?? null;
        unset($params['idempotency_key']);

        $data = $this->http->post('payments/initialize', $params, [
            'idempotency_key' => $idempotency,
        ]);

        return $data ?? [];
    }

    /**
     * Retrieve a payment by id.
     *
     * @return array<string, mixed>
     */
    public function retrieve(string $id): array
    {
        $this->assertId($id);
        return $this->http->get('payments/' . rawurlencode($id)) ?? [];
    }

    /**
     * Trigger an explicit aggregator-side verify of a payment.
     * Returns the refreshed transaction shape.
     *
     * @return array<string, mixed>
     */
    public function verify(string $id): array
    {
        $this->assertId($id);
        return $this->http->get('payments/' . rawurlencode($id) . '/verify') ?? [];
    }

    /**
     * Iterate over every payment matching `$filters`.
     *
     * Filters supported by the backend listing endpoint include
     * `status`, `currency`, `operator`, `from`, `to`. Pagination
     * is handled transparently — yields one payment at a time.
     *
     * @param array<string, mixed> $filters
     */
    public function list(array $filters = []): PaginatedIterator
    {
        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;
        unset($filters['per_page']);

        $fetcher = function (int $page, int $size) use ($filters): array {
            $query = $filters + ['page' => $page, 'per_page' => $size];
            $data  = $this->http->get('payments', $query) ?? [];
            return PaginationNormalizer::normalize($data, 'payments');
        };

        return new PaginatedIterator($fetcher, $filters, $perPage);
    }

    /**
     * Fetch a single page (no auto-iteration).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listPage(array $filters = []): array
    {
        return $this->http->get('payments', $filters) ?? [];
    }

    private function assertId(string $id): void
    {
        if ($id === '') {
            throw new \InvalidArgumentException('Payment id cannot be empty.');
        }
    }
}
