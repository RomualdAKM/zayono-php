# Exceptions

Every API error is mapped to a typed exception. They all extend `Zayono\Exceptions\ZayonoException`, so a single `catch (ZayonoException $e)` covers them all.

| Class                       | HTTP   | Trigger                                            |
| --------------------------- | ------ | -------------------------------------------------- |
| `AuthenticationException`   | 401    | Missing / invalid / revoked API key                |
| `ResourceNotFoundException` | 404    | Resource doesn't exist under this key              |
| `ValidationException`       | 422    | Server-side validation failed (`$e->errors`)       |
| `RateLimitException`        | 429    | Rate limit exceeded (`$e->retryAfter`)             |
| `ServerException`           | 5xx    | Upstream error after retries exhausted             |
| `NetworkException`          | —      | Connect failure / DNS / timeout after retries      |
| `ZayonoException`           | other  | Base class / catch-all                             |

## Common accessors

| Method                       | Returns        | Description                            |
| ---------------------------- | -------------- | -------------------------------------- |
| `getStatusCode()`            | `?int`         | HTTP status code (null for transport)  |
| `getErrors()`                | `?array`       | Raw `errors` field from the response   |
| `getRequestId()`             | `?string`      | `X-Request-Id` for support tickets     |
| `getMessage()` (inherited)   | `string`       | Server-supplied `message` field        |

## `ValidationException` specifics

```php
try {
    $zayono->payments->create([/* missing amount */]);
} catch (ValidationException $e) {
    foreach ($e->errors as $field => $messages) {
        echo "$field: ", implode(', ', $messages), PHP_EOL;
    }
}
```

`$e->errors` is `array<string, string[]>` (Laravel's standard validation shape).

## `RateLimitException` specifics

```php
try {
    /* ... */
} catch (RateLimitException $e) {
    sleep($e->retryAfter ?? 1);
}
```

`$e->retryAfter` is the number of seconds the server advised waiting (from the `Retry-After` header), or `null` if it wasn't sent.
