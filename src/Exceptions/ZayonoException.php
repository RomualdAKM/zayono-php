<?php

declare(strict_types=1);

namespace Zayono\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base class for every exception raised by the Zayono SDK.
 *
 * Carries optional API-side metadata: the HTTP status code, the
 * server-supplied error payload (the `errors` field of the
 * `{message, data, errors}` envelope), and the request id when
 * the backend returns one (`X-Request-Id` header).
 */
class ZayonoException extends RuntimeException
{
    /** @var array<string, mixed>|null */
    private ?array $errorsData;

    private ?int $statusCode;

    private ?string $requestId;

    /**
     * @param array<string, mixed>|null $errors
     */
    public function __construct(
        string $message,
        ?int $statusCode = null,
        ?array $errors = null,
        ?string $requestId = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);

        $this->statusCode = $statusCode;
        $this->errorsData = $errors;
        $this->requestId  = $requestId;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getErrors(): ?array
    {
        return $this->errorsData;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }
}
