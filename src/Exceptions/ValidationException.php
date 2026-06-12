<?php

declare(strict_types=1);

namespace Zayono\Exceptions;

use Throwable;

/**
 * 422 Unprocessable Entity — the payload failed server-side validation.
 *
 * The Zayono backend returns a `errors` map of `field => string[]`
 * (Laravel's standard `ValidationException` shape). It's exposed
 * here as the public `$errors` property for ergonomic access.
 *
 * @property array<string, string[]> $errors
 */
class ValidationException extends ZayonoException
{
    /**
     * Public copy of the validation errors, accessible without a getter
     * (matches Stripe's `$e->errors` ergonomics).
     *
     * @var array<string, string[]>
     */
    public array $errors;

    /**
     * @param array<string, string[]>|null $errors
     */
    public function __construct(
        string $message,
        ?int $statusCode = 422,
        ?array $errors = null,
        ?string $requestId = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $errors, $requestId, $previous);
        $this->errors = $errors ?? [];
    }
}
