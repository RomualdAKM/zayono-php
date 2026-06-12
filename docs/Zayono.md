# `Zayono` client

```php
use Zayono\Zayono;

$zayono = new Zayono('zyn_test_xxxxx');
```

## Constructor

```php
new Zayono(
    string $apiKey,
    ?string $baseUrl = null,            // default: https://backend.zayono.com/api/v1
    ?int $timeout = null,               // default: 30 seconds
    ?int $maxRetries = null,            // default: 3
    ?Psr\Log\LoggerInterface $logger = null,
    ?Psr\Http\Client\ClientInterface $httpClient = null, // default: Guzzle 7
);
```

## Resources

| Property            | Type                                            | Description                                              |
| ------------------- | ----------------------------------------------- | -------------------------------------------------------- |
| `->payments`        | `Zayono\Resources\PaymentsResource`             | Create / retrieve / verify / list payments               |
| `->payouts`         | `Zayono\Resources\PayoutsResource`              | Create / retrieve / verify / list payouts                |
| `->checkout`        | `Zayono\Resources\CheckoutResource`             | Create hosted checkout sessions                          |
| `->customers`       | `Zayono\Resources\CustomersResource`            | Retrieve / list customers                                |
| `->webhooks`        | `Zayono\Resources\WebhooksResource`             | Verify webhook signatures                                |

> Les remboursements ne sont pas encore exposés sur la surface v1 par clé API. Pour l'instant, déclenchez-les depuis le dashboard marchand. Une ressource `refunds` sera ajoutée au SDK quand l'endpoint `POST /v1/payments/{id}/refunds` sera disponible côté API publique.

## Methods

### `http(): HttpClient`

Returns the underlying `HttpClient` for advanced use (custom endpoints, telemetry).

### `version(): string`

Returns the SDK semver string.
