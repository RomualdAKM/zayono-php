<?php

declare(strict_types=1);

namespace Zayono\Exceptions;

/**
 * 5xx Server Error — raised after all configured retries are exhausted.
 *
 * 502/503/504 are retried transparently by the SDK; this exception
 * therefore means the upstream Zayono backend (or one of its
 * dependencies) is currently unavailable.
 */
class ServerException extends ZayonoException
{
}
