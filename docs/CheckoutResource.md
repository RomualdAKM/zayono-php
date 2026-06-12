# `CheckoutResource`

Access via `$zayono->checkout`.

## `create(array $params): array`

Create a hosted checkout session and redirect the customer to the returned `checkout_url`.

```php
$session = $zayono->checkout->create([
    'amount'         => 5000,
    'currency'       => 'XOF',
    'description'    => 'Order #1234',
    'customer_email' => 'customer@example.com',
    'return_url'     => 'https://example.com/success',
    'cancel_url'     => 'https://example.com/cancel',
    // Optional — overrides per-application default ('default' | 'abidjan' | 'cotonou')
    // 'template' => 'abidjan',
]);

header('Location: ' . $session['checkout_url']);
```

Backend endpoint: `POST /v1/checkout/initialize`
