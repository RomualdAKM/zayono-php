# `PayoutsResource`

Access via `$zayono->payouts`.

## `create(array $params): array`

Initialize a payout (merchant-to-customer Mobile Money transfer).

```php
$payout = $zayono->payouts->create([
    'amount'      => 10000,
    'currency'    => 'XOF',
    'operator'    => 'mtn_bj',
    'phone'       => '+22961000000',
    'description' => 'Payout for order ORD-1234',
]);
```

Backend endpoint: `POST /v1/payouts/initialize`

## `retrieve(string $id): array`

```php
$payout = $zayono->payouts->retrieve('pay_019e...');
```

Backend endpoint: `GET /v1/payouts/{id}`

## `verify(string $id): array`

```php
$payout = $zayono->payouts->verify('pay_019e...');
```

Backend endpoint: `GET /v1/payouts/{id}/verify`

## `list(array $filters = []): PaginatedIterator`

```php
foreach ($zayono->payouts->list(['status' => 'success']) as $payout) {
    // …
}
```

## `listPage(array $filters = []): array`
