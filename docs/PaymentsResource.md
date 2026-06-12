# `PaymentsResource`

Access via `$zayono->payments`.

## `create(array $params): array`

Initialize a new payment. Returns the unwrapped `data` payload, which includes `id`, `status`, `checkout_url`, etc.

```php
$payment = $zayono->payments->create([
    'amount'         => 5000,
    'currency'       => 'XOF',
    'description'    => 'Order #1234',
    'customer_email' => 'jean@example.com',
    'return_url'     => 'https://example.com/success',
    'cancel_url'     => 'https://example.com/cancel',
    'metadata'       => ['order_id' => 'ORD-1234'],
    // Optional — auto-generated UUIDv4 if omitted:
    // 'idempotency_key' => '019e5eaf-cb99-4351-a6d5-c219e28534db',
]);
```

Backend endpoint: `POST /v1/payments/initialize`

## `retrieve(string $id): array`

```php
$payment = $zayono->payments->retrieve('019e5eaf-cb99-7351-a6d5-c219e28534db');
```

Backend endpoint: `GET /v1/payments/{id}`

## `verify(string $id): array`

Forces a fresh status check against the upstream aggregator.

```php
$payment = $zayono->payments->verify('019e5eaf-cb99-7351-a6d5-c219e28534db');
```

Backend endpoint: `GET /v1/payments/{id}/verify`

## `list(array $filters = []): PaginatedIterator`

Returns an iterable that lazily walks every page.

```php
foreach ($zayono->payments->list(['status' => 'success']) as $payment) {
    echo $payment['id'], PHP_EOL;
}
```

Supported filters: `status`, `currency`, `operator`, `from`, `to`, `per_page`.

## `listPage(array $filters = []): array`

Single-page fetch (returns the raw response data including `pagination` block).
