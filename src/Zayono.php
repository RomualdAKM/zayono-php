<?php

declare(strict_types=1);

namespace Zayono;

use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Zayono\Client\HttpClient;
use Zayono\Resources\CheckoutResource;
use Zayono\Resources\CustomersResource;
use Zayono\Resources\PaymentsResource;
use Zayono\Resources\PayoutsResource;
use Zayono\Resources\WebhooksResource;

/**
 * Main entry point for the Zayono PHP SDK.
 *
 *   use Zayono\Zayono;
 *
 *   $zayono = new Zayono('zyn_test_xxxxxxxx');
 *   $payment = $zayono->payments->create([...]);
 *
 * The constructor accepts a few optional knobs:
 *
 * @property-read PaymentsResource  $payments
 * @property-read PayoutsResource   $payouts
 * @property-read CheckoutResource  $checkout
 * @property-read CustomersResource $customers
 * @property-read WebhooksResource  $webhooks
 *
 * Note: refunds are not yet exposed on the v1 API-key surface. They are
 * currently only available through the merchant dashboard (Sanctum auth).
 * A `refunds` resource will be added when the public endpoint ships.
 */
final class Zayono
{
    public readonly PaymentsResource  $payments;
    public readonly PayoutsResource   $payouts;
    public readonly CheckoutResource  $checkout;
    public readonly CustomersResource $customers;
    public readonly WebhooksResource  $webhooks;

    private HttpClient $http;

    /**
     * @param string                $apiKey      Zayono API key (`zyn_test_*` or `zyn_live_*`).
     * @param string|null           $baseUrl     Override the API base (defaults to https://backend.zayono.com/api/v1).
     * @param int|null              $timeout     Per-request timeout in seconds (default 30).
     * @param int|null              $maxRetries  Max retry attempts for transient errors (default 3).
     * @param LoggerInterface|null  $logger      Optional PSR-3 logger.
     * @param ClientInterface|null  $httpClient  Optional PSR-18 client (default: Guzzle 7).
     */
    public function __construct(
        string $apiKey,
        ?string $baseUrl = null,
        ?int $timeout = null,
        ?int $maxRetries = null,
        ?LoggerInterface $logger = null,
        ?ClientInterface $httpClient = null
    ) {
        $this->http = new HttpClient(
            apiKey:     $apiKey,
            baseUrl:    $baseUrl,
            timeout:    $timeout,
            maxRetries: $maxRetries,
            logger:     $logger,
            httpClient: $httpClient,
        );

        $this->payments  = new PaymentsResource($this->http);
        $this->payouts   = new PayoutsResource($this->http);
        $this->checkout  = new CheckoutResource($this->http);
        $this->customers = new CustomersResource($this->http);
        $this->webhooks  = new WebhooksResource();
    }

    /**
     * Expose the underlying HTTP client for advanced use cases
     * (custom endpoints, manual telemetry…). Intentionally a
     * separate method rather than a public property so the
     * surface remains explicit.
     */
    public function http(): HttpClient
    {
        return $this->http;
    }

    public function version(): string
    {
        return Version::VERSION;
    }
}
