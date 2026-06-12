# `CustomersResource`

Access via `$zayono->customers`.

## `retrieve(string $id): array`

```php
$customer = $zayono->customers->retrieve('cus_019e...');
echo $customer['email'];
foreach ($customer['transactions'] as $tx) { /* … */ }
```

Backend endpoint: `GET /v1/customers/{id}`

## `list(array $filters = []): PaginatedIterator`

Supported filters: `email`, `phone`, `country`, `per_page`.

```php
foreach ($zayono->customers->list(['country' => 'BJ']) as $customer) {
    echo $customer['email'], PHP_EOL;
}
```

## `listPage(array $filters = []): array`
