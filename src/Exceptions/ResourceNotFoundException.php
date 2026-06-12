<?php

declare(strict_types=1);

namespace Zayono\Exceptions;

/**
 * 404 Not Found — the requested resource (payment, payout, customer…)
 * does not exist or is not visible under the current API key.
 */
class ResourceNotFoundException extends ZayonoException
{
}
