<?php

declare(strict_types=1);

namespace Zayono\Resources;

use Zayono\Client\HttpClient;

/**
 * `/v1/checkout/initialize` resource.
 *
 * Creates a hosted checkout session. The response includes a
 * `checkout_url` that the merchant redirects the customer to.
 *
 *   $session = $zayono->checkout->create([
 *       'amount'        => 5000,
 *       'currency'      => 'XOF',
 *       'description'   => 'Order #1234',
 *       'customer_email'=> 'customer@example.com',
 *       'return_url'    => 'https://example.com/success',
 *       'cancel_url'    => 'https://example.com/cancel',
 *   ]);
 *   header('Location: ' . $session['checkout_url']);
 */
final class CheckoutResource
{
    public function __construct(private readonly HttpClient $http)
    {
    }

    /**
     * Create a new checkout session.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        $idempotency = $params['idempotency_key'] ?? null;
        unset($params['idempotency_key']);

        $data = $this->http->post('checkout/initialize', $params, [
            'idempotency_key' => $idempotency,
        ]);

        return $data ?? [];
    }
}
