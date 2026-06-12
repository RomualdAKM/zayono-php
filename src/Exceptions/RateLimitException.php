<?php

declare(strict_types=1);

namespace Zayono\Exceptions;

use Throwable;

/**
 * 429 Too Many Requests — caller has exceeded the per-key rate limit.
 *
 * `$retryAfter` is the number of seconds the server advised the
 * caller to wait before retrying (`Retry-After` header). It is
 * `null` if the server did not send that header.
 *
 * @property int|null $retryAfter
 */
class RateLimitException extends ZayonoException
{
    public ?int $retryAfter;

    /**
     * @param array<string, mixed>|null $errors
     */
    public function __construct(
        string $message,
        ?int $retryAfter = null,
        ?int $statusCode = 429,
        ?array $errors = null,
        ?string $requestId = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $errors, $requestId, $previous);
        $this->retryAfter = $retryAfter;
    }
}
