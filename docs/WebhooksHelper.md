# `Webhooks` helper

Two equivalent entry points:

- Static (no SDK instance required): `Zayono\Helpers\Webhooks::verify($payload, $signature, $secret)`
- Instance: `$zayono->webhooks->verify(...)`

## Signature format

Zayono sends every webhook with a `X-Zayono-Signature` header in the form:

```
sha256=<hex-digest>
```

where the digest is `HMAC-SHA256(rawBody, secret)`.

## `verify(string $payload, string $signatureHeader, string $secret): bool`

Returns `true` if and only if the signature is a valid HMAC-SHA256 of the raw payload under the secret. Uses `hash_equals` for timing-safe comparison.

```php
$payload   = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_ZAYONO_SIGNATURE'] ?? '';

if (!$zayono->webhooks->verify($payload, $signature, $secret)) {
    http_response_code(401);
    exit;
}

$event = json_decode($payload, true);
```

**Important**: always read the raw body via `file_get_contents('php://input')` rather than a framework-decoded array. JSON re-encoding will break the signature.

## `sign(string $payload, string $secret): string`

Returns the `sha256=<hex>` string Zayono would send for the given payload. Useful for tests and webhook replay.
