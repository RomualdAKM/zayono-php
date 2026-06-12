<?php

declare(strict_types=1);

namespace Zayono\Exceptions;

/**
 * 401 Unauthorized — the API key is missing, malformed, or revoked.
 */
class AuthenticationException extends ZayonoException
{
}
